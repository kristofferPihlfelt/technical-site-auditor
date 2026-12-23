<?php
/**
 * Fixer: Fix the HTML lang Attribute.
 *
 * Corrects the lang (and xml:lang) value that language_attributes() prints
 * on the <html> element when a plugin or the site's locale handling makes it
 * invalid: "sv_SE" (the PHP locale format) becomes "sv-SE", and a value that
 * is still not a language tag is replaced by the site language from
 * Settings → General. An empty lang is filled the same way.
 *
 * Only themes that print <html <?php language_attributes(); ?>> are reached;
 * a theme that hard-codes the attribute in header.php has to be edited (the
 * accessibility checker sends those issues as guided).
 *
 * Works with nothing but this file loaded: the runtime is one filter that
 * reads one option.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Fix_Html_Lang class.
 */
class WTSA_Fixer_Fix_Html_Lang extends WTSA_Fixer_Base {

	/**
	 * On/off option.
	 */
	const OPTION = 'wtsa_fix_html_lang';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'fix_html_lang';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Fix the HTML lang Attribute', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Corrects an invalid lang value on the html element as WordPress prints it: an underscore becomes a hyphen (sv_SE → sv-SE), and anything else that is not a language tag is replaced by the site language from Settings → General. Themes that hard-code the <html> tag are not reached and must be edited in header.php.', 'technical-site-auditor' );
	}

	/**
	 * Get category: 'content' - the lang attribute is an accessibility fix
	 * first (WCAG 3.1.1: screen readers pick the voice from it), grouped with
	 * the skip link. Not a Pro category (WTSA_Fixer_Manager::pro_categories()).
	 *
	 * @return string
	 */
	public function get_category() {
		return 'content';
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'html_lang_invalid' );
	}

	/**
	 * The option that stores this fix's state.
	 *
	 * @return string
	 */
	public function get_option_name() {
		return self::OPTION;
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return ! $this->is_active();
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array( 'option_was_set' => (bool) get_option( self::OPTION ) ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( self::OPTION, true );

		return array(
			'success'   => true,
			'message'   => __( 'The lang attribute WordPress prints on the html element is now corrected when it is not a valid language tag. If the theme hard-codes the html tag, the value has to be fixed in its header.php instead. Clear your page cache so visitors get the change.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		unset( $backup_data );

		delete_option( self::OPTION );

		return array(
			'success' => true,
			'message' => __( 'The lang attribute is printed unchanged again.', 'technical-site-auditor' ),
		);
	}
}

// Runtime: the last language_attributes filter. Not an init hook.
add_filter( 'language_attributes', 'wtsa_fix_html_lang_attributes', PHP_INT_MAX, 2 );

/**
 * Whether a value is a well-formed BCP 47 language tag (same rule as the
 * accessibility checker).
 *
 * @param string $lang Value.
 * @return bool
 */
function wtsa_fix_html_lang_is_valid( $lang ) {
	if ( '' === $lang ) {
		return false;
	}

	if ( preg_match( '/^(x|i)(-[A-Za-z0-9]{1,8})+$/', $lang ) ) {
		return true;
	}

	return (bool) preg_match( '/^[A-Za-z]{2,3}(-[A-Za-z]{3}){0,3}(-[A-Za-z]{4})?(-([A-Za-z]{2}|[0-9]{3}))?((-[A-Za-z0-9]{5,8})|(-[0-9][A-Za-z0-9]{3}))*(-x(-[A-Za-z0-9]{1,8})+)?$/', $lang );
}

/**
 * The site language as a language tag, or '' when that is not valid either.
 *
 * @return string
 */
function wtsa_fix_html_lang_site_language() {
	$lang = str_replace( '_', '-', (string) get_bloginfo( 'language' ) );

	return wtsa_fix_html_lang_is_valid( $lang ) ? $lang : '';
}

/**
 * Correct one lang value.
 *
 * @param string $value Raw attribute value.
 * @return string Corrected value (the input when nothing better is known).
 */
function wtsa_fix_html_lang_value( $value ) {
	$value = trim( html_entity_decode( (string) $value, ENT_QUOTES ) );

	if ( wtsa_fix_html_lang_is_valid( $value ) ) {
		return $value;
	}

	$hyphenated = str_replace( '_', '-', $value );

	if ( wtsa_fix_html_lang_is_valid( $hyphenated ) ) {
		return $hyphenated;
	}

	$site = wtsa_fix_html_lang_site_language();

	return '' !== $site ? $site : $value;
}

/**
 * Filter language_attributes() output.
 *
 * @param string $output  Attributes, e.g. lang="sv_SE" dir="ltr".
 * @param string $doctype html or xhtml.
 * @return string
 */
function wtsa_fix_html_lang_attributes( $output, $doctype = 'html' ) {
	unset( $doctype );

	if ( ! is_string( $output ) || ! get_option( 'wtsa_fix_html_lang' ) ) {
		return $output;
	}

	$found  = false;
	$result = preg_replace_callback(
		'/(^|\s)((?:xml:)?lang)\s*=\s*(["\'])(.*?)\3/i',
		function ( $matches ) use ( &$found ) {
			$found = true;

			return $matches[1] . $matches[2] . '="' . esc_attr( wtsa_fix_html_lang_value( $matches[4] ) ) . '"';
		},
		$output
	);

	if ( ! is_string( $result ) ) {
		return $output;
	}

	// No lang at all (a plugin removed it): add the site language.
	if ( ! $found ) {
		$site = wtsa_fix_html_lang_site_language();

		if ( '' !== $site ) {
			$result = trim( 'lang="' . esc_attr( $site ) . '" ' . $result );
		}
	}

	return $result;
}
