<?php
/**
 * Mail monitor: remembers whether WordPress e-mail last failed or succeeded,
 * and sends the "Send test e-mail" message from Settings - Advanced.
 *
 * Both builds. Registered on full-load requests only (admin, AJAX, cron,
 * WP-CLI - see WTSA_Core::needs_full_load()), which covers the test e-mail,
 * scheduled e-mail (cron) and everything sent from wp-admin. A message sent
 * from a visitor request is not seen.
 *
 * Stored state (all autoload = false, all wtsa_last_* so WTSA_Runtime and the
 * uninstall sweep already treat them as bookkeeping):
 *
 *   wtsa_last_mail_error ..... array( message, time, source ) of the last
 *                              wp_mail_failed (source 'test' or 'mail')
 *   wtsa_last_mail_success ... Unix time of the last successful wp_mail()
 *   wtsa_last_mail_test ...... summary of the last test e-mail (time, sent,
 *                              mailer, from) - lets the system_health
 *                              checker see that mail really goes via SMTP
 *
 * The email_send_failed check reports the error only while it is newer than
 * the last success.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Mail_Monitor class.
 */
class WTSA_Mail_Monitor {

	/**
	 * Option holding the last wp_mail_failed error.
	 *
	 * @var string
	 */
	const ERROR_OPTION = 'wtsa_last_mail_error';

	/**
	 * Option holding the time of the last successful wp_mail().
	 *
	 * @var string
	 */
	const SUCCESS_OPTION = 'wtsa_last_mail_success';

	/**
	 * Option holding a summary of the last test e-mail.
	 *
	 * @var string
	 */
	const TEST_OPTION = 'wtsa_last_mail_test';

	/**
	 * Transient that rate-limits the test e-mail (per site).
	 *
	 * @var string
	 */
	const TEST_LOCK = 'wtsa_mail_test_lock';

	/**
	 * Seconds between two test e-mails.
	 *
	 * @var int
	 */
	const TEST_INTERVAL = 30;

	/**
	 * A success is written at most this often (seconds), unless it clears an
	 * error - a busy site must not write an option for every message.
	 *
	 * @var int
	 */
	const SUCCESS_WRITE_INTERVAL = 60;

	/**
	 * Whether the hooks are registered.
	 *
	 * @var bool
	 */
	private static $registered = false;

	/**
	 * Capture of the test e-mail in progress, or null.
	 *
	 * @var array|null
	 */
	private static $capture = null;

	/**
	 * Register the wp_mail hooks.
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$registered ) {
			return;
		}

		self::$registered = true;

		add_action( 'wp_mail_failed', array( __CLASS__, 'on_failed' ), 10, 1 );
		// WordPress 5.9+; on 5.8 only the test e-mail records a success.
		add_action( 'wp_mail_succeeded', array( __CLASS__, 'on_succeeded' ), 10, 1 );
	}

	/**
	 * Record a failed wp_mail().
	 *
	 * @param WP_Error|mixed $error Error passed by wp_mail().
	 * @return void
	 */
	public static function on_failed( $error ) {
		$message = ( is_object( $error ) && is_callable( array( $error, 'get_error_message' ) ) )
			? (string) $error->get_error_message()
			: '';

		$message = self::clean_message( $message );

		if ( '' === $message ) {
			$message = __( 'wp_mail() reported a failure without an error message.', 'technical-site-auditor' );
		}

		if ( is_array( self::$capture ) ) {
			self::$capture['errors'][] = $message;
		}

		self::record_failure( $message, is_array( self::$capture ) ? 'test' : 'mail' );
	}

	/**
	 * Record a successful wp_mail() (throttled).
	 *
	 * @param array $mail_data Mail data passed by wp_mail() (unused: no
	 *                         recipient or content is stored).
	 * @return void
	 */
	public static function on_succeeded( $mail_data = array() ) {
		unset( $mail_data );

		$last  = (int) get_option( self::SUCCESS_OPTION, 0 );
		$error = self::get_last_error();
		$now   = time();

		if ( ( $error && $error['time'] >= $last ) || ( $now - $last ) >= self::SUCCESS_WRITE_INTERVAL ) {
			update_option( self::SUCCESS_OPTION, $now, false );
		}
	}

	/**
	 * Store a failure.
	 *
	 * @param string $message Error message.
	 * @param string $source  'test' or 'mail'.
	 * @return void
	 */
	private static function record_failure( $message, $source ) {
		update_option(
			self::ERROR_OPTION,
			array(
				'message' => $message,
				'time'    => time(),
				'source'  => 'test' === $source ? 'test' : 'mail',
			),
			false
		);
	}

	/**
	 * The stored last error, normalised.
	 *
	 * @return array|null array( message, time, source ) or null.
	 */
	public static function get_last_error() {
		$error = get_option( self::ERROR_OPTION, null );

		if ( ! is_array( $error ) || empty( $error['time'] ) ) {
			return null;
		}

		return array(
			'message' => isset( $error['message'] ) ? (string) $error['message'] : '',
			'time'    => (int) $error['time'],
			'source'  => ( isset( $error['source'] ) && 'test' === $error['source'] ) ? 'test' : 'mail',
		);
	}

	/**
	 * The last failure, but only while no later message succeeded.
	 *
	 * @return array|null array( message, time, source, last_success ) or null.
	 */
	public static function get_unresolved_failure() {
		$error = self::get_last_error();

		if ( ! $error ) {
			return null;
		}

		$success = (int) get_option( self::SUCCESS_OPTION, 0 );

		if ( $success >= $error['time'] ) {
			return null;
		}

		$error['last_success'] = $success;

		return $error;
	}

	/**
	 * Summary of the last test e-mail.
	 *
	 * @return array|null array( time, sent, mailer, from ) or null.
	 */
	public static function get_last_test() {
		$test = get_option( self::TEST_OPTION, null );

		return ( is_array( $test ) && ! empty( $test['time'] ) ) ? $test : null;
	}

	/**
	 * Seconds until the next test e-mail is allowed (0 = now).
	 *
	 * @return int
	 */
	public static function seconds_until_next_test() {
		$locked_at = (int) get_transient( self::TEST_LOCK );

		if ( $locked_at <= 0 ) {
			return 0;
		}

		return max( 0, self::TEST_INTERVAL - ( time() - $locked_at ) );
	}

	/**
	 * Send the test e-mail and report what WordPress did.
	 *
	 * @param string $to Recipient (validated here).
	 * @return array|WP_Error Result, or an error when nothing was sent
	 *                        (invalid address, rate limit).
	 */
	public static function send_test( $to ) {
		$to = sanitize_email( (string) $to );

		if ( '' === $to || ! is_email( $to ) ) {
			return new WP_Error( 'wtsa_invalid_email', __( 'Enter a valid e-mail address.', 'technical-site-auditor' ) );
		}

		$wait = self::seconds_until_next_test();

		if ( $wait > 0 ) {
			return new WP_Error(
				'wtsa_mail_test_rate_limited',
				sprintf(
					/* translators: %d: seconds */
					_n( 'A test e-mail was just sent. Try again in %d second.', 'A test e-mail was just sent. Try again in %d seconds.', $wait, 'technical-site-auditor' ),
					$wait
				)
			);
		}

		set_transient( self::TEST_LOCK, time(), self::TEST_INTERVAL );

		self::init();

		self::$capture = array(
			'errors'      => array(),
			'filter_from' => '',
			'filter_name' => '',
			'mailer'      => '',
			'from'        => '',
			'from_name'   => '',
			'smtp_host'   => '',
			'smtp_port'   => 0,
			'transport'   => '',
		);

		add_filter( 'wp_mail_from', array( __CLASS__, 'capture_from' ), PHP_INT_MAX );
		add_filter( 'wp_mail_from_name', array( __CLASS__, 'capture_from_name' ), PHP_INT_MAX );
		add_action( 'phpmailer_init', array( __CLASS__, 'capture_phpmailer' ), PHP_INT_MAX );

		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject = sprintf(
			/* translators: %s: site name */
			__( '[%s] Test e-mail from Technical Site Auditor', 'technical-site-auditor' ),
			'' !== $site ? $site : wp_parse_url( home_url(), PHP_URL_HOST )
		);
		$body = sprintf(
			/* translators: 1: site URL, 2: date and time */
			__( "This is a test e-mail sent from %1\$s at %2\$s by Technical Site Auditor (Settings - Advanced - Send test e-mail).\n\nIf you can read this, WordPress was able to hand the message to the mail server and it reached your inbox. If it arrived in your spam folder, check the SPF, DKIM and DMARC records for the sending domain.", 'technical-site-auditor' ),
			home_url( '/' ),
			wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) )
		);

		$sent = false;

		try {
			$sent = (bool) wp_mail( $to, $subject, $body );
		} catch ( Throwable $e ) {
			self::$capture['errors'][] = self::clean_message( $e->getMessage() );
		}

		remove_filter( 'wp_mail_from', array( __CLASS__, 'capture_from' ), PHP_INT_MAX );
		remove_filter( 'wp_mail_from_name', array( __CLASS__, 'capture_from_name' ), PHP_INT_MAX );
		remove_action( 'phpmailer_init', array( __CLASS__, 'capture_phpmailer' ), PHP_INT_MAX );

		$capture       = self::$capture;
		self::$capture = null;

		$errors = array_values( array_unique( array_filter( $capture['errors'] ) ) );
		$now    = time();

		if ( $sent && empty( $errors ) ) {
			update_option( self::SUCCESS_OPTION, $now, false );
		} elseif ( empty( $errors ) ) {
			// wp_mail() returned false without firing wp_mail_failed (a
			// replaced wp_mail() can do that): record it ourselves.
			$errors[] = __( 'wp_mail() returned false without an error message. A plugin that replaces wp_mail() may log the reason itself.', 'technical-site-auditor' );
			self::record_failure( $errors[0], 'test' );
		}

		$from      = '' !== $capture['from'] ? $capture['from'] : $capture['filter_from'];
		$from_name = '' !== $capture['from'] ? $capture['from_name'] : $capture['filter_name'];
		$mailer    = $capture['mailer'];

		update_option(
			self::TEST_OPTION,
			array(
				'time'   => $now,
				'sent'   => $sent && empty( $capture['errors'] ),
				'mailer' => $mailer,
				'from'   => $from,
			),
			false
		);

		$ok = $sent && empty( $capture['errors'] );

		return array(
			'sent'         => $ok,
			'wp_mail'      => $sent,
			'to'           => $to,
			'from'         => $from,
			'from_name'    => $from_name,
			'mailer'       => $mailer,
			'mailer_label' => self::mailer_label( $mailer, $capture['transport'] ),
			'smtp_host'    => $capture['smtp_host'],
			'smtp_port'    => (int) $capture['smtp_port'],
			'errors'       => $errors,
			'message'      => $ok
				? __( 'WordPress handed the test e-mail to the mail server. Check the inbox and the spam folder of the address you entered.', 'technical-site-auditor' )
				: __( 'The test e-mail could not be sent.', 'technical-site-auditor' ),
		);
	}

	/**
	 * Record the final wp_mail_from value of the test e-mail.
	 *
	 * @param string $from From address.
	 * @return string Unchanged.
	 */
	public static function capture_from( $from ) {
		if ( is_array( self::$capture ) && is_string( $from ) ) {
			self::$capture['filter_from'] = $from;
		}

		return $from;
	}

	/**
	 * Record the final wp_mail_from_name value of the test e-mail.
	 *
	 * @param string $name From name.
	 * @return string Unchanged.
	 */
	public static function capture_from_name( $name ) {
		if ( is_array( self::$capture ) && is_string( $name ) ) {
			self::$capture['filter_name'] = $name;
		}

		return $name;
	}

	/**
	 * Record what PHPMailer will actually use, after every other
	 * phpmailer_init callback (SMTP plugins configure it there).
	 *
	 * @param object $phpmailer PHPMailer instance.
	 * @return void
	 */
	public static function capture_phpmailer( $phpmailer ) {
		if ( ! is_array( self::$capture ) || ! is_object( $phpmailer ) ) {
			return;
		}

		self::$capture['mailer']    = isset( $phpmailer->Mailer ) ? (string) $phpmailer->Mailer : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		self::$capture['from']      = isset( $phpmailer->From ) ? (string) $phpmailer->From : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		self::$capture['from_name'] = isset( $phpmailer->FromName ) ? (string) $phpmailer->FromName : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

		if ( 'smtp' === self::$capture['mailer'] ) {
			self::$capture['smtp_host'] = isset( $phpmailer->Host ) ? (string) $phpmailer->Host : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			self::$capture['smtp_port'] = isset( $phpmailer->Port ) ? (int) $phpmailer->Port : 0; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		}

		$class = get_class( $phpmailer );

		if ( 'PHPMailer\PHPMailer\PHPMailer' !== $class && 'WP_PHPMailer' !== $class && 'PHPMailer' !== $class ) {
			// An SMTP/API plugin swapped in its own mailer class.
			self::$capture['transport'] = $class;
		}
	}

	/**
	 * Whether a mailer value means the message leaves through a service
	 * (SMTP or a plugin's own transport) rather than the local server.
	 *
	 * @param string $mailer PHPMailer::$Mailer value.
	 * @return bool
	 */
	public static function is_external_mailer( $mailer ) {
		$mailer = strtolower( (string) $mailer );

		return '' !== $mailer && ! in_array( $mailer, array( 'mail', 'sendmail', 'qmail' ), true );
	}

	/**
	 * Human label for the mailer.
	 *
	 * @param string $mailer    PHPMailer::$Mailer value.
	 * @param string $transport Replacement PHPMailer class, if any.
	 * @return string
	 */
	public static function mailer_label( $mailer, $transport = '' ) {
		switch ( strtolower( (string) $mailer ) ) {
			case 'mail':
				$label = __( 'PHP mail() (the web server\'s own mail function)', 'technical-site-auditor' );
				break;
			case 'sendmail':
				$label = __( 'Sendmail on the web server', 'technical-site-auditor' );
				break;
			case 'qmail':
				$label = __( 'Qmail on the web server', 'technical-site-auditor' );
				break;
			case 'smtp':
				$label = __( 'SMTP', 'technical-site-auditor' );
				break;
			case '':
				$label = __( 'Unknown: wp_mail() did not reach PHPMailer (it may be replaced by a plugin)', 'technical-site-auditor' );
				break;
			default:
				/* translators: %s: mailer name set by a plugin */
				$label = sprintf( __( 'Plugin transport "%s"', 'technical-site-auditor' ), (string) $mailer );
		}

		if ( '' !== $transport ) {
			/* translators: 1: mailer label, 2: PHP class name */
			$label = sprintf( __( '%1$s, through %2$s', 'technical-site-auditor' ), $label, $transport );
		}

		return $label;
	}

	/**
	 * Make an error message safe and short for storage and display.
	 *
	 * @param string $message Raw message.
	 * @return string
	 */
	private static function clean_message( $message ) {
		$message = trim( wp_strip_all_tags( (string) $message ) );

		// PHPMailer quotes the recipient in some errors ("Invalid address:
		// (to): name@host"); the stored text should carry no addresses.
		$message = (string) preg_replace( '/[^\s<>()]+@[^\s<>()]+/', '[e-mail]', $message );

		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $message, 0, 500 );
		}

		return substr( $message, 0, 500 );
	}
}
