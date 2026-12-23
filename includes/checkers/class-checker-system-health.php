<?php
/**
 * System Health Checker.
 *
 * Checks system connectivity, email, REST API, core integrity and theme
 * hygiene. Inspired by WordPress Site Health and Health Check plugin.
 *
 * External service: api.wordpress.org (core checksums, version check and the
 * themes information endpoint for the active theme and its parent). Results
 * are cached in transients.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_System_Health class.
 *
 * Checks system health issues (site-wide).
 */
class WTSA_Checker_System_Health extends WTSA_Checker_Base {

	/**
	 * Wall-clock budget for the SPF/DMARC DNS lookups, in seconds.
	 *
	 * PHP's dns_get_record() has no timeout parameter, so the budget is
	 * enforced between lookups: once it is spent the remaining ones are
	 * skipped and the check reports nothing rather than guessing.
	 *
	 * @var float
	 */
	const DNS_BUDGET_SECONDS = 5.0;

	/**
	 * Wall-clock budget for the MX and DKIM lookups of check_site_wide(), in
	 * seconds (enforced between lookups, like DNS_BUDGET_SECONDS).
	 *
	 * @var float
	 */
	const DELIVERABILITY_BUDGET_SECONDS = 8.0;

	/**
	 * Transient prefix for the cached MX/DKIM result (keyed by md5 of the
	 * From domain; 12 h when conclusive, 1 h when the resolver failed).
	 *
	 * @var string
	 */
	const DELIVERABILITY_TRANSIENT_PREFIX = 'wtsa_email_deliv1_';

	/**
	 * Transient prefix for the cached SPF lookup count (keyed by md5 of the
	 * From domain and its SPF record; 12 h, only complete counts are cached).
	 *
	 * @var string
	 */
	const SPF_COUNT_TRANSIENT_PREFIX = 'wtsa_spf_count1_';

	/**
	 * Wall-clock budget for resolving the SPF include tree, in seconds
	 * (enforced between lookups, like DNS_BUDGET_SECONDS).
	 *
	 * @var float
	 */
	const SPF_BUDGET_SECONDS = 8.0;

	/**
	 * DNS lookups a receiving server may make while evaluating SPF
	 * (RFC 7208, section 4.6.4).
	 *
	 * @var int
	 */
	const SPF_LOOKUP_LIMIT = 10;

	/**
	 * Deepest include/redirect nesting that is followed.
	 *
	 * @var int
	 */
	const SPF_MAX_DEPTH = 10;

	/**
	 * Most TXT queries one count may send.
	 *
	 * @var int
	 */
	const SPF_MAX_QUERIES = 25;

	/**
	 * Fallback scan budget (seconds) when the scanner passes no deadline.
	 *
	 * @var int
	 */
	const FALLBACK_BUDGET = 45;

	/**
	 * Transient prefix for cached wp.org theme lookups.
	 *
	 * @var string
	 */
	const THEME_TRANSIENT_PREFIX = 'wtsa_theme_hygiene_';

	/**
	 * Option recording themes WordPress.org has confirmed on this install
	 * (stylesheet => first-confirmed timestamp). A theme that later vanishes
	 * from the directory is only called "closed" when it is in this list.
	 *
	 * @var string
	 */
	const THEME_SEEN_OPTION = 'wtsa_theme_hygiene_seen';

	/**
	 * Maximum uncached theme lookups per scan (active theme + parent).
	 *
	 * @var int
	 */
	const THEME_MAX_REQUESTS = 2;

	/**
	 * Timeout for one themes API request, in seconds.
	 *
	 * @var int
	 */
	const THEME_REQUEST_TIMEOUT = 8;

	/**
	 * Days without a directory release after which a theme counts as abandoned.
	 *
	 * @var int
	 */
	const THEME_ABANDONED_DAYS = 730;

	/**
	 * Unix timestamp after which no further network probes are started.
	 *
	 * @var int
	 */
	private $deadline = 0;

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'system_health';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'System Health', 'technical-site-auditor' );
	}

	/**
	 * This checker runs once per scan.
	 *
	 * @return bool
	 */
	public function is_per_url() {
		return false;
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'no_smtp_configured'         => array(
				'title'       => __( 'No SMTP or email service detected', 'technical-site-auditor' ),
				'description' => __( 'Heuristic: no known SMTP plugin or email-service integration was detected, and no test e-mail has shown SMTP in use, so the site probably sends email with the web server\'s own mail() function. SMTP configured in custom code or at server level cannot always be detected, so treat this as a hint, not a finding.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1. Send a test first: Settings - Advanced - Send test e-mail shows which mailer WordPress used (PHP mail() or SMTP) and whether the message was accepted; check that it arrives and is not in spam. A test that shows SMTP also clears this hint at the next scan. 2. For reliable delivery install an SMTP plugin such as WP Mail SMTP, FluentSMTP or Post SMTP (Plugins - Add New) and connect it to your mailbox provider or a transactional email service (for example Brevo, Mailgun, Postmark, Amazon SES or SendGrid; most have a free tier). 3. Use a From address on your own domain and add the SPF and DKIM records the provider gives you (see "Email authentication DNS records"). 4. Send another test. If your host or a developer already routes mail through SMTP in code, you can ignore this check.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'loopback_failed'            => array(
				'title'       => __( 'Loopback request failed', 'technical-site-auditor' ),
				'description' => __( 'A request from the server to the site\'s own homepage failed. WP-Cron, scheduled posts, background updates and Site Health tests depend on these requests.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1. Open Tools - Site Health and check the "loopback request" and "scheduled events" tests for the exact error. 2. HTTP 401: the site is password-protected (HTTP Basic Auth). Let the server reach itself, for example by excluding the server\'s own IP in the protection settings, or run WP-Cron from a real cron job. 3. Timeout or connection error: ask your host whether the server can resolve and connect to its own domain (firewall, DNS that points to another server, or a CDN blocking the server IP). 4. HTTP 403 or a challenge page: a firewall or security plugin is blocking the server; allow the server\'s IP. 5. SSL errors: fix the certificate (see the server checks). Temporarily deactivating security and caching plugins helps to find the cause.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'rest_api_disabled'          => array(
				'title'       => __( 'REST API not available', 'technical-site-auditor' ),
				'description' => __( 'The WordPress REST API did not answer correctly. The block editor, the Site Editor and many plugins use it.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1. Visit yoursite.com/wp-json/ (or yoursite.com/?rest_route=/ with plain permalinks) while logged out: it should show JSON. 2. A 404 or an HTML page usually means broken rewrite rules: go to Settings - Permalinks and click Save Changes, and check that .htaccess (Apache) or the Nginx try_files rule passes requests to index.php. 3. A 403 or error page usually comes from a security plugin, firewall or .htaccess rule that blocks /wp-json/; allow it (restricting it to logged-in users is fine, blocking it completely breaks the editor). 4. A 500 error: check the PHP error log for the plugin causing it. Tools - Site Health also tests the REST API.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'php_modules_missing'        => array(
				'title'       => __( 'PHP extensions missing', 'technical-site-auditor' ),
				'description' => __( 'Some PHP extensions that WordPress requires or recommends are not loaded.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Ask your host to enable the extensions listed in the details for the PHP version the site uses; most panels let you switch them on yourself (cPanel: "Select PHP Version" - Extensions; Plesk: PHP settings). On a server you manage, install the packages for your PHP version (for example php8.4-curl, php8.4-mbstring, php8.4-intl, php8.4-imagick or php8.4-gd, php8.4-zip) and restart PHP-FPM or the web server. Tools - Site Health - Info - Server lists what is loaded. Only json and mysqli are strictly required; the others are recommended and their absence makes some features slower or unavailable.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'server',
			),
			'no_default_theme'           => array(
				'title'       => __( 'No default theme installed', 'technical-site-auditor' ),
				'description' => __( 'No WordPress default theme is installed. WordPress falls back to its default theme when the active theme breaks.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Go to Appearance - Themes - Add New Theme, search for the theme named in the details (the current WordPress default theme) and click Install. Do not activate it; having it installed and updated is enough. Keep exactly one such fallback: the cleanup checks report additional unused themes.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'wporg_not_reachable'        => array(
				'title'       => __( 'Cannot reach WordPress.org', 'technical-site-auditor' ),
				'description' => __( 'The server could not connect to api.wordpress.org, which WordPress uses for update checks and downloads.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1. If wp-config.php defines WP_HTTP_BLOCK_EXTERNAL, add api.wordpress.org and downloads.wordpress.org to WP_ACCESSIBLE_HOSTS (or remove the block). 2. Ask your host whether outgoing HTTPS (port 443) is blocked by a firewall, and whether the server can resolve DNS names. 3. Check that a security plugin is not blocking outgoing requests. 4. If the error mentions SSL, the server\'s CA certificates or OpenSSL are outdated; ask the host to update them. Dashboard - Updates shows whether update checks work again.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'core_files_modified'        => array(
				'title'       => __( 'Critical WordPress core files modified', 'technical-site-auditor' ),
				'description' => __( 'Some critical WordPress core files differ from the official release. Only a small set of key core files is checked, not the full installation.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1. Take a backup, then scan the site with a malware scanner (for example Wordfence or Sucuri), or run "wp core verify-checksums" with WP-CLI to list every changed file. 2. Go to Dashboard - Updates and click "Re-install version x.y.z". This replaces the core files and does not touch content, plugins, themes or wp-config.php. 3. If malware was found: change all administrator passwords, update every plugin and theme, remove unknown administrator accounts and check wp-content for unfamiliar PHP files. 4. If someone edited core on purpose, move that change into a plugin; core edits are overwritten by every update.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'cron_overdue'               => array(
				'title'       => __( 'Scheduled tasks overdue', 'technical-site-auditor' ),
				'description' => __( 'WP-Cron tasks with a working callback are well behind schedule.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'WP-Cron runs only when someone visits the site and the loopback request works. 1. Check Tools - Site Health for loopback or scheduled-event errors and fix those first. 2. If wp-config.php contains define( \'DISABLE_WP_CRON\', true ); a server cron job must call wp-cron.php: check that it exists and runs (for example */5 * * * * wget -q -O - https://yoursite.com/wp-cron.php?doing_wp_cron > /dev/null 2>&1, or "wp cron event run --due-now" via WP-CLI). 3. On a low-traffic site, set up such a cron job and then add DISABLE_WP_CRON. 4. A plugin like WP Crontrol shows which events are late.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'auto_updates_disabled'      => array(
				'title'       => __( 'Automatic security updates disabled', 'technical-site-auditor' ),
				'description' => __( 'WordPress will not install minor (maintenance and security) core releases automatically.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'The details name what disables the updates. Dashboard - Updates setting: choose "Switch to automatic updates for maintenance and security releases only" (or enable all). WP_AUTO_UPDATE_CORE set to false in wp-config.php: change it to define( \'WP_AUTO_UPDATE_CORE\', \'minor\' );. AUTOMATIC_UPDATER_DISABLED or DISALLOW_FILE_MODS set to true in wp-config.php: remove the line or set it to false (DISALLOW_FILE_MODS also blocks plugin and theme updates from the dashboard). A plugin or code using the automatic_updater_disabled or allow_minor_auto_core_updates filter: find and remove it. On managed hosting the host may apply updates itself; confirm with them before changing anything.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'enable_auto_updates',
			),
			'abilities_secret_settings'   => array(
				'title'       => __( 'Settings that look like secrets are readable by AI agents', 'technical-site-auditor' ),
				'description' => __( 'A plugin or theme registers the settings in the details with show_in_abilities, which lets the WordPress Abilities API (new in 7.2) hand their values to an AI agent or connected client acting for an administrator. Their names suggest they hold an API key, a token or a password.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'A value read through an ability leaves the site: it is sent to the AI provider or client that asked for it. 1) Find which plugin or theme registers each setting (search its files for the setting name next to register_setting). 2) Update it - exposing a secret this way is a bug its author should fix - or report it to the author. 3) Until then, a developer can switch the exposure off: filter register_setting_args and set show_in_abilities to false for that option. 4) If the setting only looks like a secret (for example a yes/no switch whose name contains "key"), ignore this check for the site.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'dev',
			),
			'auto_updates_blocked_by_vcs' => array(
				'title'       => __( 'A version-control folder stops all automatic updates', 'technical-site-auditor' ),
				'description' => __( 'WordPress found a version-control marker (.git, .svn, .hg or .bzr) in the site folder or a folder above it. It then assumes updates are deployed from a repository and installs nothing in the background: no security releases, no plugin or theme auto-updates. Since WordPress 7.2 a .git file (Git worktrees and submodules) counts too.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'The details show where the marker is. 1) If the site really is deployed from that repository, nothing is wrong: keep updating through your deployments and ignore this check. 2) If the folder is a leftover (a .git copied up with the files, a repository in the hosting account\'s home folder such as dotfiles), remove or move it and automatic updates resume at the next check. 3) To keep the repository and still get background updates, return false from the automatic_updates_is_vcs_checkout filter in a small must-use plugin. Tools - Site Health - "Background updates" shows the same test.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'email_dns_records'          => array(
				'title'       => __( 'Email authentication DNS records missing', 'technical-site-auditor' ),
				'description' => __( 'No SPF and/or DMARC record was found for the domain your site sends email from. These records let receiving mail servers confirm that email from your domain is legitimate.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add TXT records at your DNS host (often your domain registrar or CDN). SPF: one TXT record on the sending domain that starts with "v=spf1" and lists every service that sends mail for you; your email or SMTP provider gives you the exact value. Common includes: Google Workspace include:_spf.google.com, Microsoft 365 include:spf.protection.outlook.com, Mailgun include:mailgun.org, SendGrid include:sendgrid.net, Mailjet include:spf.mailjet.com, Brevo include:spf.brevo.com; mail sent by your web host usually needs its own include or the "a" / "mx" mechanism. Combine several providers in that single record, for example "v=spf1 include:_spf.google.com include:mailgun.org ~all". DMARC: a TXT record at _dmarc.yourdomain, for example "v=DMARC1; p=none; rua=mailto:dmarc@yourdomain", which starts in monitoring mode; tighten p= to quarantine or reject once reports show all legitimate mail passes. Also enable DKIM with your email provider: it uses a provider-specific selector this check cannot see. DNS changes can take a few hours to appear.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'email_dns_syntax'           => array(
				'title'       => __( 'SPF or DMARC record is invalid', 'technical-site-auditor' ),
				'description' => __( 'The SPF or DMARC record for your sending domain has an error that makes receiving servers ignore it, or a policy that offers no protection.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Edit the TXT records at your DNS host; the details list each problem. Several "v=spf1" records: merge them into ONE record that includes every sender (for example "v=spf1 include:a.example include:b.example ~all"); with two records, receivers treat SPF as failed. "+all" or a bare "all": replace it with "~all" (soft fail) or "-all" (fail), because +all allows any server in the world to send as you. "?all": it means "no opinion" and protects nothing; use ~all or -all. DMARC without a p= tag, with an unknown p= value, or more than one DMARC record at the same name: keep a single record such as "v=DMARC1; p=none; rua=mailto:dmarc@yourdomain". Verify the result with your email provider\'s checker or an online SPF/DMARC validator.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'spf_too_many_lookups'       => array(
				'title'       => __( 'SPF record needs more than 10 DNS lookups', 'technical-site-auditor' ),
				'description' => __( 'Checking the SPF record of your sending domain takes more than the 10 DNS lookups a receiving mail server is allowed to make (RFC 7208). Every include, a, mx, exists and ptr mechanism and a redirect counts, including those inside the records your record includes. Over the limit the result is a permanent error: SPF fails for all your mail, also for the servers the record lists.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1. Look at the lookup list in the details to see which include costs how much. 2. Remove includes for services that no longer send mail for you (an old newsletter tool, a previous host or mailbox provider). 3. Replace "a" and "mx" with the server\'s address as ip4:/ip6: when that address is fixed; ip4 and ip6 cost no lookup. Remove "ptr" altogether (it is deprecated). 4. Move services that support it to their own subdomain with its own SPF record: send newsletters from news.yourdomain, for example, so their include no longer counts against the main domain. 5. Do not paste the contents of an include into your record ("flattening") unless you have a tool that keeps it up to date: providers change their addresses. 6. Keep one single v=spf1 record, save the TXT record at your DNS host and check the count with an online SPF checker. DNS changes can take a few hours to appear.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'email_mx_missing'           => array(
				'title'       => __( 'Sending domain cannot receive email', 'technical-site-auditor' ),
				'description' => __( 'The domain in your site\'s From address has no MX record and no A/AAAA record to fall back on (or it publishes a "null MX" that says it accepts no mail). Bounces and replies to mail from this domain cannot be delivered, and many receiving servers reject mail from a domain that cannot receive mail.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1. Decide which mailbox should receive replies and bounces for the From address shown in the details. 2. At your DNS host add MX records for that domain with exactly the values your mailbox provider gives you, for example Google Workspace: MX smtp.google.com priority 1; Microsoft 365: MX yourdomain-com.mail.protection.outlook.com priority 0 (shown in the admin center under Domains); a cPanel or Plesk host: MX mail.yourdomain priority 0. 3. If the domain deliberately receives no mail (a sending-only subdomain or a "0 ." null MX), send from an address on a domain that does: change the From address in your SMTP plugin, or with the wp_mail_from filter. 4. DNS changes can take a few hours; then send a test e-mail (Settings - Advanced) and scan again.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'email_dkim_not_found'       => array(
				'title'       => __( 'No DKIM record found at common selectors (heuristic)', 'technical-site-auditor' ),
				'description' => __( 'Heuristic: no DKIM key was found for your sending domain at any of the selectors commonly used by mail providers (default, google, selector1, k1, s1, mail and others). DKIM keys live at a provider-chosen name that cannot be listed from DNS, so a key under a custom selector is invisible to this check.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'DKIM is switched on at the service that sends your mail, which then gives you a DNS record to publish at your DNS host. Google Workspace: Admin console - Apps - Google Workspace - Gmail - Authenticate email - Generate new record, publish the TXT record at google._domainkey, then click Start authentication. Microsoft 365: Microsoft Defender - Email authentication settings - DKIM, publish the two CNAME records selector1._domainkey and selector2._domainkey, then enable signing. Transactional services (Brevo, Mailgun, Postmark, SendGrid, Amazon SES, Mailjet): add your domain under Senders/Domains (domain authentication) and publish the TXT or CNAME records shown there. Mail sent by your web host: cPanel - Email Deliverability, or Plesk - Mail Settings - "Use DKIM spam protection", and copy the default._domainkey record if your DNS is hosted elsewhere. Then send a test e-mail (Settings - Advanced) to a Gmail address and choose "Show original": DKIM should say PASS for your domain. If that already shows PASS with a custom selector, ignore this check.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'email_send_failed'          => array(
				'title'       => __( 'WordPress could not send email', 'technical-site-auditor' ),
				'description' => __( 'The last e-mail WordPress tried to send (the test e-mail, or a message sent from the admin area or a scheduled task) failed, and no message has been sent successfully since. Password resets, order emails and form notifications are probably not being sent either.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Read the error in the details. "Could not instantiate mail function": the server has no working mail() (common on local and some managed hosts); install an SMTP plugin such as WP Mail SMTP, FluentSMTP or Post SMTP and connect it to your mailbox or a transactional service. "SMTP connect() failed" or "Could not authenticate": check the SMTP host, port (587 with TLS or 465 with SSL), username and password (often an app password) in the SMTP plugin, and ask your host whether outgoing SMTP ports are blocked. "Invalid address": correct the From address in the SMTP plugin or the address the e-mail was sent to. Then send a test e-mail from Settings - Advanced; a successful test clears this issue at the next scan.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'theme_closed_on_wporg'      => array(
				'title'       => __( 'Theme removed from WordPress.org', 'technical-site-auditor' ),
				'description' => __( 'The active theme (or its parent theme) was listed in the WordPress.org theme directory on this site before and is no longer available there. Themes are removed or suspended for security problems, guideline violations or at the author\'s request; the reason is not published.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Open the theme\'s page on wordpress.org/themes/ and search the theme author\'s site and support channels for an announcement. Until the theme is available again it will not receive updates through WordPress. Plan a move to a maintained theme: try it on a staging copy, rebuild menus, widgets or templates as needed, then switch with Appearance - Themes. If you must keep the theme for now, have a developer review it and keep a recent backup.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'theme_abandoned'            => array(
				'title'       => __( 'Theme appears abandoned', 'technical-site-auditor' ),
				'description' => __( 'The active theme (or its parent theme) has had no release on WordPress.org for more than two years.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check the theme\'s support forum on wordpress.org for recent replies from the author. If it is no longer maintained, choose an actively developed theme, test it on a staging copy (menus, widgets, page layouts, WooCommerce templates if you run a shop), and switch with Appearance - Themes. Put your custom code in a child theme or a small plugin so it survives the move.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'theme_update_overdue'       => array(
				'title'       => __( 'Theme update available', 'technical-site-auditor' ),
				'description' => __( 'An update is available for the active theme or its parent theme and has not been installed.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Take a backup, then go to Dashboard - Updates (or Appearance - Themes) and update the theme. If you edited the theme\'s files directly, those edits are lost on update: move them to a child theme first. To install future updates automatically, open Appearance - Themes, click the theme and choose "Enable auto-updates".', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			// One issue per theme (dedupe_key = slug); severity per issue, see
			// WTSA_Vulnerability_Source::issue_severity().
			'theme_vulnerable'           => array(
				'title'       => __( 'Theme with a known vulnerability', 'technical-site-auditor' ),
				'description' => __( 'The installed version of the active theme (or its parent theme) is inside the affected range of one or more publicly known security vulnerabilities.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Take a backup, then update the theme to the fixed version named in the details (or newer) under Dashboard → Updates. If you edited the theme\'s files directly, move those edits to a child theme first: an update overwrites them. If the details say that no fixed version exists, switch to a maintained theme: test it on a staging copy, then activate it under Appearance → Themes and delete the vulnerable one. Follow the links in the details to read what each vulnerability allows.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'child_theme_parent_missing' => array(
				'title'       => __( 'Active child theme has no parent theme', 'technical-site-auditor' ),
				'description' => __( 'The active theme is a child theme, but the parent theme it names in its Template header is not installed.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Install the parent theme named in the details: Appearance - Themes - Add New Theme, or upload its ZIP if it is a premium theme. The folder name must match the Template line in the child theme\'s style.css exactly. If the parent was renamed or replaced, correct the Template header in the child theme\'s style.css. Then reload Appearance - Themes and check that WordPress no longer reports the theme as broken.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run system health checks.
	 *
	 * Local checks come first; network probes follow and stop starting new
	 * requests once the scan deadline has passed.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();

		$this->deadline = ( is_array( $context ) && ! empty( $context['deadline'] ) )
			? (int) $context['deadline']
			: time() + self::FALLBACK_BUDGET;

		// Check 1: Email functionality (local detection only).
		$email_check = $this->check_email();
		if ( $email_check['issue'] ) {
			$issues[] = $this->create_issue(
				$email_check['issue'],
				home_url(),
				$email_check['data']
			);
		}

		// Check 2: PHP modules. Skipped in WP-CLI / system cron: the CLI often
		// loads a different extension set than the PHP that serves visitors.
		if ( 'cli' !== PHP_SAPI ) {
			$modules = $this->check_php_modules();
			if ( ! empty( $modules['required'] ) || ! empty( $modules['recommended'] ) ) {
				$details = array(
					'missing_required'    => $modules['required'],
					'missing_recommended' => $modules['recommended'],
				);

				if ( ! empty( $modules['required'] ) ) {
					$details['severity'] = 'critical';
				}

				$issues[] = $this->create_issue( 'php_modules_missing', home_url(), $details );
			}
		}

		// Check 3: Default theme.
		$default_theme = $this->check_default_theme();
		if ( ! $default_theme['exists'] ) {
			$issues[] = $this->create_issue(
				'no_default_theme',
				home_url(),
				array(
					'suggested'      => $default_theme['suggested'],
					'suggested_slug' => $default_theme['suggested_slug'],
				)
			);
		}

		// Check 4: Cron health.
		$cron_health = $this->check_cron_health();
		if ( $cron_health['overdue'] ) {
			$details = array(
				'overdue_count'  => $cron_health['overdue_count'],
				'oldest_overdue' => $cron_health['oldest_overdue'],
			);

			if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
				$details['note'] = __( 'DISABLE_WP_CRON is set, so only a server cron job can run these events.', 'technical-site-auditor' );
			}

			$issues[] = $this->create_issue( 'cron_overdue', home_url(), $details );
		}

		// Check 5: Automatic core updates.
		$auto_updates = $this->check_auto_updates();
		if ( ! $auto_updates['enabled'] ) {
			$details = array(
				'cause'       => $auto_updates['cause'],
				'cause_label' => $auto_updates['label'],
			);

			// The enable_auto_updates fixer can only switch minor updates on.
			// When the whole updater is disabled (constant, DISALLOW_FILE_MODS
			// or the automatic_updater_disabled filter) it cannot help.
			if ( ! $auto_updates['fixable'] ) {
				$details['fix_type'] = 'guided';
			}

			$issues[] = $this->create_issue( 'auto_updates_disabled', home_url(), $details );
		}

		// Check 5b: a version-control marker silently switches every
		// background update off (check_auto_updates() treats such a site as
		// fine, because for a deployed site it is; this says where the marker
		// is, so a leftover one gets noticed).
		$vcs = $this->find_vcs_marker();

		if ( '' !== $vcs ) {
			$issues[] = $this->create_issue(
				'auto_updates_blocked_by_vcs',
				home_url(),
				array(
					'path' => $vcs,
					'note' => 0 === strpos( $vcs, untrailingslashit( ABSPATH ) )
						? __( 'The marker is inside the WordPress folder.', 'technical-site-auditor' )
						: __( 'The marker is above the WordPress folder - often a repository in the hosting account that has nothing to do with this site.', 'technical-site-auditor' ),
				)
			);
		}

		// Check 5c: secrets exposed through the Abilities API (WordPress 7.2).
		$exposed = self::secret_like_ability_settings();

		if ( ! empty( $exposed ) ) {
			$items = array();

			foreach ( $exposed as $name ) {
				$items[] = array(
					'label' => $name,
					'url'   => '',
				);
			}

			$issues[] = $this->create_issue(
				'abilities_secret_settings',
				home_url(),
				array(
					'count' => count( $items ),
					'items' => array_slice( $items, 0, 30 ),
				)
			);
		}

		// Check 6: Theme hygiene (local data + cached wp.org lookups).
		$issues = array_merge( $issues, $this->check_theme_hygiene() );

		// Check 7: Loopback request.
		if ( ! $this->past_deadline() ) {
			$loopback = $this->check_loopback();
			if ( ! $loopback['success'] ) {
				$details = array(
					'url'   => home_url( '/' ),
					'error' => $loopback['error'],
				);

				if ( ! empty( $loopback['hint'] ) ) {
					$details['hint'] = $loopback['hint'];
				}

				$issues[] = $this->create_issue( 'loopback_failed', home_url(), $details );
			}
		}

		// Check 8: REST API.
		if ( ! $this->past_deadline() ) {
			$rest_api = $this->check_rest_api();
			if ( ! $rest_api['available'] ) {
				$details = array(
					'error' => $rest_api['error'],
				);

				if ( ! empty( $rest_api['severity'] ) ) {
					$details['severity'] = $rest_api['severity'];
				}

				$issues[] = $this->create_issue( 'rest_api_disabled', home_url(), $details );
			}
		}

		// Check 9: WordPress.org connectivity.
		$wporg = $this->past_deadline() ? null : $this->check_wporg_connectivity();
		if ( is_array( $wporg ) && ! $wporg['reachable'] ) {
			$issues[] = $this->create_issue( 'wporg_not_reachable', home_url(), array( 'error' => $wporg['error'] ) );
		}

		// Check 10: Core file integrity (needs wp.org).
		if ( ! $this->past_deadline() && ( ! is_array( $wporg ) || $wporg['reachable'] ) ) {
			$integrity = $this->check_core_integrity();
			if ( ! empty( $integrity['modified'] ) ) {
				$issues[] = $this->create_issue(
					'core_files_modified',
					home_url(),
					array(
						'modified' => array_slice( $integrity['modified'], 0, 10 ),
						'count'    => count( $integrity['modified'] ),
					)
				);
			}
		}

		// Check 11: Email authentication DNS records (SPF/DMARC).
		$email_dns = $this->past_deadline() ? null : $this->check_email_dns();
		if ( is_array( $email_dns ) && ! empty( $email_dns['missing'] ) ) {
			$details = array(
				'domain'      => $email_dns['domain'],
				'missing'     => $email_dns['missing'],
				'spf_found'   => $email_dns['spf'],
				'dmarc_found' => $email_dns['dmarc'],
			);

			if ( ! empty( $email_dns['dmarc_domain'] ) && $email_dns['dmarc_domain'] !== $email_dns['domain'] ) {
				// DMARC was inherited from a parent domain - say which one.
				$details['dmarc_domain'] = $email_dns['dmarc_domain'];
			}

			// Only DMARC missing (SPF present) is less urgent: DMARC is
			// required by Gmail/Yahoo for bulk senders only.
			if ( array( 'DMARC' ) === $email_dns['missing'] ) {
				$details['severity'] = 'notice';
			}

			$issues[] = $this->create_issue( 'email_dns_records', home_url(), $details );
		}

		// Check 12: SPF/DMARC syntax (same lookups, no extra DNS queries).
		if ( is_array( $email_dns ) && ! empty( $email_dns['syntax_problems'] ) ) {
			$issues[] = $this->create_issue(
				'email_dns_syntax',
				home_url(),
				array(
					'domain'        => $email_dns['domain'],
					'problems'      => $email_dns['syntax_problems'],
					'spf_records'   => $email_dns['spf_records'],
					'dmarc_records' => $email_dns['dmarc_records'],
				)
			);
		}

		return array_values( array_filter( $issues ) );
	}

	/**
	 * Site facts about e-mail deliverability, once per scan.
	 *
	 * - email_send_failed: the last wp_mail() failure recorded by
	 *   WTSA_Mail_Monitor, while no later message succeeded (local, no DNS);
	 * - email_mx_missing: the From domain has no MX and no A/AAAA fallback,
	 *   or a null MX;
	 * - email_dkim_not_found: no DKIM key at any common selector (heuristic,
	 *   always a notice).
	 *
	 * The DNS part uses the same From domain as the SPF/DMARC check
	 * (get_mail_from_domain()), skips local hosts and development TLDs, and
	 * treats a domain that answers nothing at all (NXDOMAIN, or a resolver
	 * that cannot see it) as inconclusive rather than "missing". It runs in
	 * its own site-wide task so a slow check() cannot starve it.
	 *
	 * @param array $context Site-wide context (deadline).
	 * @return array Issues.
	 */
	public function check_site_wide( $context ) {
		$issues = array();

		$this->deadline = ( is_array( $context ) && ! empty( $context['deadline'] ) )
			? (int) $context['deadline']
			: time() + self::FALLBACK_BUDGET;

		$failure = class_exists( 'WTSA_Mail_Monitor' ) ? WTSA_Mail_Monitor::get_unresolved_failure() : null;

		if ( is_array( $failure ) ) {
			$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

			$issues[] = $this->create_issue(
				'email_send_failed',
				home_url(),
				array(
					'error'        => $failure['message'],
					'failed_at'    => wp_date( $format, $failure['time'] ),
					'failed_in'    => 'test' === $failure['source']
						? __( 'Test e-mail (Settings - Advanced)', 'technical-site-auditor' )
						: __( 'E-mail sent by WordPress (admin area, AJAX or a scheduled task)', 'technical-site-auditor' ),
					'last_success' => $failure['last_success'] > 0
						? wp_date( $format, $failure['last_success'] )
						: __( 'None recorded', 'technical-site-auditor' ),
				)
			);
		}

		// SPF lookup count (own cache; reuses the cached SPF record of check()).
		$issues = array_merge( $issues, $this->check_spf_lookups() );

		$dns = $this->past_deadline() ? null : $this->check_email_deliverability_dns();

		if ( is_array( $dns ) ) {
			if ( 'missing' === $dns['mx'] || 'null' === $dns['mx'] ) {
				$issues[] = $this->create_issue(
					'email_mx_missing',
					home_url(),
					array(
						'domain' => $dns['domain'],
						'mx'     => 'null' === $dns['mx']
							? __( 'Null MX ("0 .") - the domain declares that it accepts no mail', 'technical-site-auditor' )
							: __( 'No MX record, and no A/AAAA record to fall back on', 'technical-site-auditor' ),
					)
				);
			}

			if ( 'missing' === $dns['dkim'] ) {
				$issues[] = $this->create_issue(
					'email_dkim_not_found',
					home_url(),
					array(
						'domain'            => $dns['domain'],
						'selectors_checked' => implode( ', ', $dns['selectors_checked'] ),
						'note'              => __( 'Heuristic: a DKIM key under a custom selector cannot be seen by this check. The DKIM-Signature header of a received test e-mail (s= and d=) shows the selector actually used.', 'technical-site-auditor' ),
						// Never above notice: absence at guessed names is not proof.
						'severity'          => 'notice',
					)
				);
			}
		}

		return array_values( array_filter( $issues ) );
	}

	/**
	 * SPF record of the From domain that needs more than 10 DNS lookups.
	 *
	 * Uses the SPF record check_email_dns() already looked up (and cached),
	 * so a domain without exactly one SPF record is left to email_dns_records
	 * / email_dns_syntax. The include tree is then resolved with a budget of
	 * SPF_BUDGET_SECONDS, SPF_MAX_QUERIES TXT queries and SPF_MAX_DEPTH
	 * levels, inside the scan deadline. Only a count that was resolved
	 * completely (or an include loop) is reported and cached (12 h): a lookup
	 * that failed or timed out, or a spent budget, reports nothing.
	 *
	 * @return array Issues found (at most one).
	 */
	private function check_spf_lookups() {
		if ( $this->past_deadline() || ! function_exists( 'dns_get_record' ) ) {
			return array();
		}

		$email_dns = $this->check_email_dns();

		if ( ! is_array( $email_dns ) || empty( $email_dns['domain'] ) || empty( $email_dns['spf_records'] ) || 1 !== count( $email_dns['spf_records'] ) ) {
			return array();
		}

		$domain = (string) $email_dns['domain'];
		$record = (string) $email_dns['spf_records'][0];

		$cache_key = self::SPF_COUNT_TRANSIENT_PREFIX . md5( $domain . '|' . $record );
		$result    = get_transient( $cache_key );

		if ( ! is_array( $result ) || ! isset( $result['count'], $result['complete'] ) ) {
			if ( $this->past_deadline() ) {
				return array();
			}

			$budget_end = microtime( true ) + self::SPF_BUDGET_SECONDS;
			$checker    = $this;

			$resolver = static function ( $name ) use ( $checker, $domain, $record, $budget_end ) {
				// The top record is already in hand.
				if ( $name === $domain ) {
					return $record;
				}

				if ( microtime( true ) >= $budget_end || $checker->spf_out_of_time() ) {
					return null;
				}

				return $checker->spf_record_for( $name );
			};

			$result = self::count_spf_lookups( $domain, $resolver, self::SPF_MAX_DEPTH, self::SPF_MAX_QUERIES );

			if ( ! empty( $result['complete'] ) || ! empty( $result['loop'] ) ) {
				set_transient( $cache_key, $result, 12 * HOUR_IN_SECONDS );
			}
		}

		// A loop never ends, whatever else could not be resolved; any other
		// count is only reported when it is complete.
		$over = ! empty( $result['loop'] )
			|| ( ! empty( $result['complete'] ) && (int) $result['count'] > self::SPF_LOOKUP_LIMIT );

		if ( ! $over ) {
			return array();
		}

		$items = array();

		foreach ( (array) $result['terms'] as $term ) {
			$items[] = array(
				'label' => sprintf(
					/* translators: 1: SPF mechanism, e.g. include:_spf.google.com, 2: number of DNS lookups. */
					_n( '%1$s: %2$d lookup', '%1$s: %2$d lookups', (int) $term['lookups'], 'technical-site-auditor' ),
					$term['term'],
					(int) $term['lookups']
				),
				'url'   => '',
			);
		}

		$details = array(
			'domain'     => $domain,
			'lookups'    => ! empty( $result['loop'] )
				? __( 'more than 10 (include loop)', 'technical-site-auditor' )
				: (int) $result['count'],
			'limit'      => self::SPF_LOOKUP_LIMIT,
			'spf_record' => $record,
			'items'      => $items,
		);

		if ( ! empty( $result['loop'] ) ) {
			$details['note'] = __( 'The record includes itself through one of its includes (an include loop), so its evaluation can never finish within the limit.', 'technical-site-auditor' );
		}

		return array( $this->create_issue( 'spf_too_many_lookups', home_url(), $details ) );
	}

	/**
	 * Whether the scan deadline has passed (for the SPF resolver closure).
	 *
	 * @return bool
	 */
	public function spf_out_of_time() {
		return $this->past_deadline();
	}

	/**
	 * The SPF record published at a name (for the SPF resolver closure).
	 *
	 * @param string $name DNS name.
	 * @return string|null The record, '' when the name has none (or more
	 *                     than one, which receivers treat as an error), null
	 *                     when the lookup failed.
	 */
	public function spf_record_for( $name ) {
		$records = $this->dns_txt( $name );

		if ( null === $records ) {
			return null;
		}

		$found = array();

		foreach ( $records as $record ) {
			$txt = $this->get_txt_value( $record );

			if ( preg_match( '/^v=spf1(\s|$)/i', $txt ) ) {
				$found[] = $txt;
			}
		}

		return 1 === count( $found ) ? $found[0] : '';
	}

	/**
	 * Count the DNS lookups an SPF evaluation of a domain needs.
	 *
	 * Pure: every DNS answer comes from $resolver, so the function can be
	 * tested without DNS.
	 *
	 * Counted (RFC 7208, 4.6.4): the mechanisms include, a, mx, ptr and
	 * exists and the redirect modifier, one lookup each, plus everything the
	 * included or redirected-to record needs in turn. Not counted: all, ip4,
	 * ip6, exp and unknown modifiers. Terms after an "all" mechanism are never
	 * evaluated and a redirect is ignored when the record has an "all", so
	 * neither is counted: the result is what a receiver spends when no
	 * earlier mechanism matches, which is the case for all mail from a
	 * server the record does not list - and for every server once the limit
	 * is passed.
	 *
	 * The count is 'complete' only when every include and redirect was
	 * resolved: a failed lookup (resolver returned null), a target containing
	 * a macro, the depth limit or the query limit all leave it incomplete,
	 * and an incomplete count must not be reported. An include loop is
	 * complete by definition (it never ends) and sets 'loop'.
	 *
	 * @param string   $domain      Domain whose record is evaluated.
	 * @param callable $resolver    function ( string $name ): string|null.
	 *                              The v=spf1 record of $name, '' when it has
	 *                              none, null when the lookup failed.
	 * @param int      $max_depth   Deepest include/redirect nesting followed.
	 * @param int      $max_queries Most resolver calls made.
	 * @return array array( 'count' => int, 'complete' => bool, 'loop' => bool,
	 *               'queries' => int, 'terms' => array( array( 'term' =>
	 *               string, 'lookups' => int ) ) for the top-level record ).
	 */
	public static function count_spf_lookups( $domain, $resolver, $max_depth = 10, $max_queries = 25 ) {
		$state = array(
			'complete'    => true,
			'loop'        => false,
			'queries'     => 0,
			'max_depth'   => max( 1, (int) $max_depth ),
			'max_queries' => max( 1, (int) $max_queries ),
			'cache'       => array(),
			'terms'       => array(),
		);

		$domain = strtolower( rtrim( trim( (string) $domain ), '.' ) );

		if ( '' === $domain || ! is_callable( $resolver ) ) {
			return array(
				'count'    => 0,
				'complete' => false,
				'loop'     => false,
				'queries'  => 0,
				'terms'    => array(),
			);
		}

		$count = self::spf_count_domain( $domain, $resolver, array(), $state );

		return array(
			'count'    => (int) $count,
			'complete' => (bool) $state['complete'],
			'loop'     => (bool) $state['loop'],
			'queries'  => (int) $state['queries'],
			'terms'    => $state['terms'],
		);
	}

	/**
	 * Lookups needed by one domain's SPF record (recursive part of
	 * count_spf_lookups()).
	 *
	 * @param string   $domain   Lower-case domain.
	 * @param callable $resolver Resolver.
	 * @param string[] $stack    Domains being evaluated above this one.
	 * @param array    $state    Shared state (by reference).
	 * @return int Lookups.
	 */
	private static function spf_count_domain( $domain, $resolver, $stack, &$state ) {
		if ( in_array( $domain, $stack, true ) ) {
			// include:a -> include:b -> include:a: a receiver keeps going
			// until the limit stops it.
			$state['loop'] = true;

			return 0;
		}

		if ( count( $stack ) >= $state['max_depth'] ) {
			$state['complete'] = false;

			return 0;
		}

		if ( array_key_exists( $domain, $state['cache'] ) ) {
			$record = $state['cache'][ $domain ];
		} else {
			if ( $state['queries'] >= $state['max_queries'] ) {
				$state['complete'] = false;

				return 0;
			}

			++$state['queries'];

			$record = call_user_func( $resolver, $domain );
			$record = is_string( $record ) ? $record : null;

			$state['cache'][ $domain ] = $record;
		}

		if ( null === $record ) {
			$state['complete'] = false;

			return 0;
		}

		$terms = preg_split( '/\s+/', trim( $record ), -1, PREG_SPLIT_NO_EMPTY );

		if ( empty( $terms ) || 'v=spf1' !== strtolower( $terms[0] ) ) {
			// No SPF record at an included name: the include still cost its
			// lookup (counted by the caller) and yields nothing further.
			return 0;
		}

		array_shift( $terms );

		$stack[]  = $domain;
		$top      = 1 === count( $stack );
		$count    = 0;
		$has_all  = false;
		$redirect = '';

		foreach ( $terms as $term ) {
			$lower = strtolower( $term );

			// Modifiers: name=value.
			if ( preg_match( '/^([a-z][a-z0-9_.-]*)=(.*)$/', $lower, $m ) ) {
				if ( 'redirect' === $m[1] && '' === $redirect ) {
					$redirect = $m[2];
				}
				continue;
			}

			$mechanism = ltrim( $lower, '+-~?' );

			if ( 'all' === $mechanism ) {
				$has_all = true;
				// Nothing after "all" is ever evaluated.
				break;
			}

			$name = $mechanism;
			$arg  = '';

			if ( preg_match( '/^([a-z0-9]+)[:\/](.*)$/', $mechanism, $m ) ) {
				$name = $m[1];
				$arg  = ':' === $mechanism[ strlen( $m[1] ) ] ? $m[2] : '';
			}

			if ( 'include' === $name ) {
				$lookups = 1;
				$target  = rtrim( $arg, '.' );

				if ( '' === $target || false !== strpos( $target, '%' ) ) {
					// A macro (or nothing) as the target: cannot be followed.
					$state['complete'] = false;
				} else {
					$lookups += self::spf_count_domain( $target, $resolver, $stack, $state );
				}
			} elseif ( in_array( $name, array( 'a', 'mx', 'ptr', 'exists' ), true ) ) {
				$lookups = 1;
			} else {
				// ip4, ip6 and anything unknown: no lookup.
				continue;
			}

			$count += $lookups;

			if ( $top ) {
				$state['terms'][] = array(
					'term'    => $term,
					'lookups' => $lookups,
				);
			}
		}

		if ( ! $has_all && '' !== $redirect ) {
			$lookups = 1;
			$target  = rtrim( $redirect, '.' );

			if ( false !== strpos( $target, '%' ) ) {
				$state['complete'] = false;
			} else {
				$lookups += self::spf_count_domain( $target, $resolver, $stack, $state );
			}

			$count += $lookups;

			if ( $top ) {
				$state['terms'][] = array(
					'term'    => 'redirect=' . $redirect,
					'lookups' => $lookups,
				);
			}
		}

		return $count;
	}

	/**
	 * Whether a From domain is worth a public DNS lookup.
	 *
	 * Same rules as check_email_dns(): no localhost, no local hosts, no IP
	 * addresses and no development TLDs.
	 *
	 * @param string $domain Domain.
	 * @return bool
	 */
	private function is_public_mail_domain( $domain ) {
		if ( '' === $domain || 'localhost' === $domain || $this->is_local_host( $domain ) ) {
			return false;
		}

		if ( filter_var( trim( $domain, '[]' ), FILTER_VALIDATE_IP ) || preg_match( '/\.(test|local|localhost|invalid|example|internal)$/', $domain ) ) {
			return false;
		}

		return false !== strpos( $domain, '.' );
	}

	/**
	 * MX and DKIM facts for the From domain (cached per domain).
	 *
	 * @return array|null array( domain, mx, mx_hosts, dkim, dkim_selector,
	 *                    selectors_checked ), or null when not checked.
	 *                    mx: found|implicit|missing|null|inconclusive;
	 *                    dkim: found|missing|inconclusive.
	 */
	private function check_email_deliverability_dns() {
		if ( ! function_exists( 'dns_get_record' ) ) {
			return null;
		}

		$domain = $this->get_mail_from_domain();

		if ( ! $this->is_public_mail_domain( $domain ) ) {
			return null;
		}

		$cache_key = self::DELIVERABILITY_TRANSIENT_PREFIX . md5( $domain );
		$result    = get_transient( $cache_key );

		if ( ! is_array( $result ) || ! isset( $result['mx'], $result['dkim'], $result['selectors_checked'] ) ) {
			$result = $this->lookup_email_deliverability( $domain );

			if ( ! empty( $result['cache'] ) ) {
				set_transient( $cache_key, $result, 'resolver' === $result['cache'] ? HOUR_IN_SECONDS : 12 * HOUR_IN_SECONDS );
			}
		}

		$result['domain'] = $domain;

		return $result;
	}

	/**
	 * Perform the MX and DKIM lookups.
	 *
	 * MX: an MX answer counts; without one, an A or AAAA record is the RFC
	 * 5321 implicit MX. A domain without either is only "missing" when it
	 * demonstrably exists (TXT, NS or SOA records); a domain that answers
	 * nothing at all is inconclusive. A single MX with an empty target is a
	 * null MX (RFC 7505).
	 *
	 * DKIM: TXT at <selector>._domainkey.<domain> for the common selectors,
	 * stopping at the first key. "missing" only when every selector got an
	 * answer; a failed lookup, the budget or the scan deadline leaves it
	 * inconclusive.
	 *
	 * @param string $domain Domain.
	 * @return array Result, with 'cache' = full|resolver|'' (how long it may
	 *               be cached: 12 h, 1 h, not at all).
	 */
	private function lookup_email_deliverability( $domain ) {
		$budget_end = microtime( true ) + self::DELIVERABILITY_BUDGET_SECONDS;
		$result     = array(
			'mx'                => 'inconclusive',
			'mx_hosts'          => array(),
			'dkim'              => 'inconclusive',
			'dkim_selector'     => '',
			'selectors_checked' => array(),
			'cache'             => 'resolver',
		);

		$mx = $this->dns_records( $domain, DNS_MX );

		if ( null === $mx ) {
			// The resolver does not answer MX queries: trust nothing else.
			return $result;
		}

		$null_mx = false;

		foreach ( $mx as $record ) {
			$target = isset( $record['target'] ) ? strtolower( rtrim( (string) $record['target'], '.' ) ) : '';

			if ( '' === $target ) {
				$null_mx = true;
			} else {
				$result['mx_hosts'][] = $target;
			}
		}

		if ( ! empty( $result['mx_hosts'] ) ) {
			$result['mx'] = 'found';
		} elseif ( $null_mx ) {
			$result['mx'] = 'null';
		} else {
			$a    = $this->dns_records( $domain, DNS_A );
			$aaaa = ( is_array( $a ) && ! empty( $a ) ) ? $a : $this->dns_records( $domain, DNS_AAAA );

			if ( ( is_array( $a ) && ! empty( $a ) ) || ( is_array( $aaaa ) && ! empty( $aaaa ) ) ) {
				$result['mx'] = 'implicit';
			} elseif ( null === $a || null === $aaaa ) {
				return $result;
			} elseif ( $this->domain_has_any_record( $domain ) ) {
				$result['mx'] = 'missing';
			} else {
				// NXDOMAIN or invisible to this resolver: no conclusion, and
				// no DKIM lookups for a name that does not answer.
				return $result;
			}
		}

		$failed = false;

		foreach ( $this->dkim_selectors() as $selector ) {
			if ( microtime( true ) >= $budget_end || $this->past_deadline() ) {
				// Out of time, not a resolver problem: do not cache, the next
				// scan tries again.
				$result['cache'] = '';
				return $result;
			}

			$records                       = $this->dns_txt( $selector . '._domainkey.' . $domain );
			$result['selectors_checked'][] = $selector;

			if ( null === $records ) {
				$failed = true;
				continue;
			}

			foreach ( $records as $record ) {
				if ( preg_match( '/(^|;)\s*(v\s*=\s*DKIM1|p\s*=)/i', $this->get_txt_value( $record ) ) ) {
					$result['dkim']          = 'found';
					$result['dkim_selector'] = $selector;
					$result['cache']         = 'full';
					return $result;
				}
			}
		}

		if ( $failed ) {
			return $result;
		}

		$result['dkim']  = 'missing';
		$result['cache'] = 'full';

		return $result;
	}

	/**
	 * Selectors that mail providers commonly use for DKIM keys.
	 *
	 * @return string[]
	 */
	private function dkim_selectors() {
		return array(
			'default',
			'google',
			'k1',
			'k2',
			'k3',
			's1',
			's2',
			'selector1',
			'selector2',
			'mail',
			'dkim',
			'smtp',
			'mandrill',
			'mailgun',
			'sendgrid',
			'zoho',
			'protonmail',
			'amazonses',
			'everlytic',
			'mailjet',
			'mg',
			'pm',
			'sib',
			'brevo',
			'postmark',
			'mta',
			'mx',
			'krs',
			'cm',
		);
	}

	/**
	 * Query records of one type.
	 *
	 * @param string $name DNS name.
	 * @param int    $type DNS_* constant.
	 * @return array|null Records (possibly empty), or null when the lookup failed.
	 */
	private function dns_records( $name, $type ) {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- dns_get_record emits warnings on lookup failure.
		$records = @dns_get_record( $name, $type );

		return is_array( $records ) ? $records : null;
	}

	/**
	 * Whether a name demonstrably exists in DNS (TXT, NS or SOA records).
	 *
	 * @param string $domain Domain.
	 * @return bool
	 */
	private function domain_has_any_record( $domain ) {
		foreach ( array( DNS_TXT, DNS_NS, DNS_SOA ) as $type ) {
			$records = $this->dns_records( $domain, $type );

			if ( is_array( $records ) && ! empty( $records ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the scan's time budget is spent.
	 *
	 * @return bool True when no further network probe should be started.
	 */
	private function past_deadline() {
		return $this->deadline > 0 && time() > $this->deadline;
	}

	/**
	 * Active plugin basenames, including network-activated ones on multisite.
	 *
	 * @return array Plugin basenames.
	 */
	private function get_active_plugin_files() {
		$plugins = get_option( 'active_plugins', array() );
		$plugins = is_array( $plugins ) ? $plugins : array();

		if ( is_multisite() ) {
			$network = get_site_option( 'active_sitewide_plugins', array() );

			if ( is_array( $network ) ) {
				$plugins = array_merge( $plugins, array_keys( $network ) );
			}
		}

		return array_values( array_unique( array_map( 'strval', $plugins ) ) );
	}

	/**
	 * Domain the site's email is sent from.
	 *
	 * WordPress sends as wordpress@<site host without www.> unless a plugin
	 * changes it through the wp_mail_from filter (SMTP plugins do). SPF and
	 * DMARC are evaluated for the From domain, so that is the domain to check.
	 *
	 * @return string Domain (lowercase), or '' when it cannot be determined.
	 */
	private function get_mail_from_domain() {
		$host = strtolower( (string) wp_parse_url( network_home_url(), PHP_URL_HOST ) );
		$host = preg_replace( '/^www\./', '', $host );

		$from = 'wordpress@' . $host;

		try {
			$filtered = apply_filters( 'wp_mail_from', $from );

			if ( is_string( $filtered ) && is_email( $filtered ) ) {
				$from = $filtered;
			}
		} catch ( Throwable $e ) {
			// A filter that cannot run outside wp_mail(): keep the default.
			unset( $e );
		}

		$at = strrpos( $from, '@' );

		return false === $at ? $host : strtolower( substr( $from, $at + 1 ) );
	}

	/**
	 * Check email authentication DNS records (SPF and DMARC).
	 *
	 * The domain is the From domain of the site's email (see
	 * get_mail_from_domain()). Looks for TXT records starting with v=spf1 on
	 * that domain, and a TXT record starting with v=DMARC1 at _dmarc.<domain>
	 * walking up the label chain to the registrable domain - a DMARC record on
	 * example.com is inherited by shop.example.com (its sp= policy applies to
	 * subdomains), so checking the exact host only would report a false
	 * "DMARC missing".
	 *
	 * DKIM cannot be checked without knowing the sender-specific selector, so
	 * it is only mentioned in the guidance text.
	 *
	 * Inconclusive results emit nothing: a failed lookup, a spent DNS budget,
	 * or an empty TXT answer for a domain that does not resolve at all (wrong
	 * host or a resolver that cannot see it). An empty TXT answer for a domain
	 * that DOES resolve is taken at face value: the domain has no SPF record.
	 * Conclusive results are cached for 12 hours, inconclusive ones for 1 hour.
	 *
	 * Skipped entirely for localhost, dev TLDs (.test/.local/etc.) and
	 * IP-address hosts.
	 *
	 * @return array Result with 'missing' (array), 'domain', 'spf', 'dmarc',
	 *               'syntax_problems', 'spf_records', 'dmarc_records'.
	 */
	private function check_email_dns() {
		$no_result = array(
			'missing'         => array(),
			'domain'          => '',
			'spf'             => true,
			'dmarc'           => true,
			'syntax_problems' => array(),
			'spf_records'     => array(),
			'dmarc_records'   => array(),
		);

		if ( ! function_exists( 'dns_get_record' ) ) {
			return $no_result;
		}

		$domain = $this->get_mail_from_domain();

		if ( '' === $domain || 'localhost' === $domain || $this->is_local_host( $domain ) ) {
			return $no_result;
		}

		// Skip IP-address hosts (including IPv6) and local/development TLDs.
		if ( filter_var( trim( $domain, '[]' ), FILTER_VALIDATE_IP ) || preg_match( '/\.(test|local|localhost|invalid|example|internal)$/', $domain ) ) {
			return $no_result;
		}

		$cache_key = 'wtsa_email_dns3_' . md5( $domain );
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) && isset( $cached['spf'], $cached['dmarc'] ) ) {
			$result = $cached;
		} else {
			$result = $this->lookup_email_dns( $domain );

			set_transient(
				$cache_key,
				$result,
				! empty( $result['inconclusive'] ) ? HOUR_IN_SECONDS : 12 * HOUR_IN_SECONDS
			);
		}

		if ( ! empty( $result['inconclusive'] ) ) {
			// The resolver could not answer - say nothing rather than guess.
			return $no_result;
		}

		$missing = array();

		if ( empty( $result['spf'] ) ) {
			$missing[] = 'SPF';
		}

		if ( empty( $result['dmarc'] ) ) {
			$missing[] = 'DMARC';
		}

		$spf_records   = isset( $result['spf_records'] ) && is_array( $result['spf_records'] ) ? $result['spf_records'] : array();
		$dmarc_records = isset( $result['dmarc_records'] ) && is_array( $result['dmarc_records'] ) ? $result['dmarc_records'] : array();

		return array(
			'missing'         => $missing,
			'domain'          => $domain,
			'spf'             => ! empty( $result['spf'] ),
			'dmarc'           => ! empty( $result['dmarc'] ),
			'dmarc_domain'    => isset( $result['dmarc_domain'] ) ? $result['dmarc_domain'] : '',
			'spf_records'     => $spf_records,
			'dmarc_records'   => $dmarc_records,
			'syntax_problems' => $this->analyse_email_dns_syntax( $spf_records, $dmarc_records ),
		);
	}

	/**
	 * Find errors in SPF and DMARC records that make them useless.
	 *
	 * Only unambiguous problems are reported:
	 * - more than one v=spf1 record (RFC 7208 4.5: permerror, SPF fails);
	 * - an SPF "all" mechanism with the + qualifier (or none, which means +)
	 *   or the ? qualifier (neutral, no protection);
	 * - more than one DMARC record at the same name (RFC 7489 6.6.3: no
	 *   policy is applied);
	 * - a DMARC record without a p= tag, or with a p= value other than
	 *   none / quarantine / reject.
	 *
	 * @param array $spf_records   SPF record strings found on the domain.
	 * @param array $dmarc_records DMARC record strings found at the DMARC name.
	 * @return array List of human-readable problems.
	 */
	private function analyse_email_dns_syntax( $spf_records, $dmarc_records ) {
		$problems = array();

		if ( count( $spf_records ) > 1 ) {
			$problems[] = sprintf(
				/* translators: %d: number of SPF records. */
				__( 'The domain has %d SPF records. Only one is allowed; with more, receiving servers treat SPF as failed.', 'technical-site-auditor' ),
				count( $spf_records )
			);
		}

		foreach ( $spf_records as $spf ) {
			$terms = preg_split( '/\s+/', strtolower( trim( (string) $spf ) ), -1, PREG_SPLIT_NO_EMPTY );

			foreach ( (array) $terms as $term ) {
				if ( 'all' === $term || '+all' === $term ) {
					$problems[] = __( 'The SPF record ends in "+all" (or a bare "all"), which authorises every server on the internet to send email as your domain.', 'technical-site-auditor' );
				} elseif ( '?all' === $term ) {
					$problems[] = __( 'The SPF record ends in "?all" (neutral), which gives receiving servers no instruction and offers no protection against spoofing.', 'technical-site-auditor' );
				}
			}
		}

		if ( count( $dmarc_records ) > 1 ) {
			$problems[] = sprintf(
				/* translators: %d: number of DMARC records. */
				__( 'There are %d DMARC records at the same name. Receiving servers ignore DMARC completely when more than one is published.', 'technical-site-auditor' ),
				count( $dmarc_records )
			);
		}

		foreach ( $dmarc_records as $dmarc ) {
			$policy = null;

			foreach ( explode( ';', (string) $dmarc ) as $tag ) {
				$pair = explode( '=', $tag, 2 );

				if ( 2 === count( $pair ) && 'p' === strtolower( trim( $pair[0] ) ) ) {
					$policy = strtolower( trim( $pair[1] ) );
					break;
				}
			}

			if ( null === $policy ) {
				$problems[] = __( 'The DMARC record has no p= tag. Without a policy tag the record is invalid and ignored.', 'technical-site-auditor' );
			} elseif ( ! in_array( $policy, array( 'none', 'quarantine', 'reject' ), true ) ) {
				$problems[] = sprintf(
					/* translators: %s: DMARC policy value. */
					__( 'The DMARC policy "p=%s" is not valid. Use none, quarantine or reject.', 'technical-site-auditor' ),
					$policy
				);
			}
		}

		return array_values( array_unique( $problems ) );
	}

	/**
	 * Perform the SPF and DMARC lookups for a domain.
	 *
	 * @param string $domain Domain to inspect.
	 * @return array {
	 *     @type bool   $spf           Whether an SPF record was found.
	 *     @type bool   $dmarc         Whether a DMARC record was found (inherited included).
	 *     @type string $dmarc_domain  Domain the DMARC record was found on.
	 *     @type array  $spf_records   Every v=spf1 TXT value on the domain.
	 *     @type array  $dmarc_records Every v=DMARC1 TXT value at the DMARC name used.
	 *     @type bool   $inconclusive  Whether the resolver failed to answer.
	 * }
	 */
	private function lookup_email_dns( $domain ) {
		$inconclusive = array(
			'spf'           => true,
			'dmarc'         => true,
			'dmarc_domain'  => '',
			'spf_records'   => array(),
			'dmarc_records' => array(),
			'inconclusive'  => true,
		);

		// PHP's resolver functions take no timeout argument, so the budget is
		// enforced between lookups: once it is spent, remaining lookups are
		// skipped and the result stays inconclusive.
		$deadline = microtime( true ) + self::DNS_BUDGET_SECONDS;

		$txt_records = $this->dns_txt( $domain );

		if ( null === $txt_records ) {
			return $inconclusive;
		}

		// No TXT records at all AND the domain does not resolve: the resolver
		// cannot see this domain (or it is the wrong name), which proves
		// nothing about SPF. No TXT records on a domain that resolves is taken
		// as "no SPF record".
		if ( array() === $txt_records && ! $this->domain_resolves( $domain ) ) {
			return $inconclusive;
		}

		$spf_records = array();

		foreach ( $txt_records as $record ) {
			$txt = $this->get_txt_value( $record );

			if ( preg_match( '/^v=spf1(\s|$)/i', $txt ) ) {
				$spf_records[] = $txt;
			}
		}

		$dmarc_records = array();
		$dmarc_domain  = '';
		$dmarc_failed  = false;

		// Walk up the label chain: a DMARC record on the organizational domain
		// (example.com) also covers its subdomains (shop.example.com).
		foreach ( $this->get_dmarc_lookup_domains( $domain ) as $candidate ) {
			if ( microtime( true ) >= $deadline ) {
				$dmarc_failed = true;
				break;
			}

			$records = $this->dns_txt( '_dmarc.' . $candidate );

			if ( null === $records ) {
				$dmarc_failed = true;
				break;
			}

			foreach ( $records as $record ) {
				$txt = $this->get_txt_value( $record );

				if ( 0 === stripos( $txt, 'v=dmarc1' ) ) {
					$dmarc_records[] = $txt;
				}
			}

			if ( ! empty( $dmarc_records ) ) {
				$dmarc_domain = $candidate;
				break;
			}
		}

		if ( empty( $dmarc_records ) && $dmarc_failed ) {
			// The DMARC side never got a complete answer.
			return $inconclusive;
		}

		return array(
			'spf'           => ! empty( $spf_records ),
			'dmarc'         => ! empty( $dmarc_records ),
			'dmarc_domain'  => $dmarc_domain,
			'spf_records'   => $spf_records,
			'dmarc_records' => $dmarc_records,
			'inconclusive'  => false,
		);
	}

	/**
	 * Query TXT records for a name.
	 *
	 * @param string $name DNS name.
	 * @return array|null Records (possibly empty), or null when the lookup failed.
	 */
	private function dns_txt( $name ) {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- dns_get_record emits warnings on lookup failure.
		$records = @dns_get_record( $name, DNS_TXT );

		if ( false === $records || ! is_array( $records ) ) {
			return null;
		}

		return $records;
	}

	/**
	 * Whether a domain resolves at all (A, AAAA or NS records exist).
	 *
	 * Used to tell "this domain has no TXT records" apart from "this resolver
	 * does not answer TXT queries".
	 *
	 * @param string $domain Domain name.
	 * @return bool True if the domain resolves.
	 */
	private function domain_resolves( $domain ) {
		foreach ( array( DNS_A, DNS_AAAA, DNS_NS ) as $type ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- dns_get_record emits warnings on lookup failure.
			$records = @dns_get_record( $domain, $type );

			if ( is_array( $records ) && ! empty( $records ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Build the list of domains to try for DMARC, most specific first.
	 *
	 * shop.eu.example.co.uk -> shop.eu.example.co.uk, eu.example.co.uk,
	 * example.co.uk. The walk stops at the registrable domain; the bare public
	 * suffix (co.uk) is never queried.
	 *
	 * @param string $domain Domain name.
	 * @return array List of domains.
	 */
	private function get_dmarc_lookup_domains( $domain ) {
		$labels = array_values( array_filter( explode( '.', strtolower( $domain ) ) ) );
		$count  = count( $labels );

		if ( $count < 2 ) {
			return array( $domain );
		}

		// Public suffixes with two labels that are commonly used for sites.
		$two_label_suffixes = array(
			'co.uk',
			'org.uk',
			'me.uk',
			'ac.uk',
			'gov.uk',
			'net.uk',
			'co.jp',
			'or.jp',
			'ne.jp',
			'co.nz',
			'net.nz',
			'org.nz',
			'com.au',
			'net.au',
			'org.au',
			'edu.au',
			'co.za',
			'org.za',
			'com.br',
			'com.mx',
			'com.ar',
			'com.tr',
			'com.cn',
			'com.hk',
			'com.sg',
			'com.my',
			'co.in',
			'co.id',
			'co.kr',
			'co.il',
			'com.pl',
			'com.ua',
			'com.tw',
			'com.ph',
			'com.vn',
		);

		$suffix_labels = 1;

		if ( $count >= 3 ) {
			$last_two = $labels[ $count - 2 ] . '.' . $labels[ $count - 1 ];

			if ( in_array( $last_two, $two_label_suffixes, true ) ) {
				$suffix_labels = 2;
			}
		}

		// Smallest domain we are willing to query: one label + the suffix.
		$min_labels = $suffix_labels + 1;
		$domains    = array();

		for ( $i = 0; $i <= $count - $min_labels; $i++ ) {
			$domains[] = implode( '.', array_slice( $labels, $i ) );
		}

		return $domains;
	}

	/**
	 * Extract the TXT value from a dns_get_record() result row.
	 *
	 * Long TXT records may arrive split across 'entries'.
	 *
	 * @param array $record DNS record row.
	 * @return string TXT value (trimmed).
	 */
	private function get_txt_value( $record ) {
		if ( ! is_array( $record ) ) {
			return '';
		}

		if ( isset( $record['txt'] ) && is_string( $record['txt'] ) ) {
			return trim( $record['txt'] );
		}

		if ( isset( $record['entries'] ) && is_array( $record['entries'] ) ) {
			return trim( implode( '', $record['entries'] ) );
		}

		return '';
	}

	/**
	 * Check email functionality.
	 *
	 * Signals, any of which counts as "email is routed through a service":
	 * - a known SMTP / email-service plugin is active (site or network);
	 * - a known plugin class or constant is present;
	 * - wp_mail() itself has been replaced (it is pluggable): its definition
	 *   lives outside wp-includes. That is how SES, Postmark, Mailgun and
	 *   similar integrations work.
	 * has_filter( 'phpmailer_init' ) is deliberately NOT a signal - many
	 * plugins hook it for other purposes.
	 *
	 * @return array Result with 'issue' and 'data'.
	 */
	private function check_email() {
		// Plugin folder names, so renamed main files still match.
		$smtp_plugin_dirs = array(
			'wp-mail-smtp',
			'wp-mail-smtp-pro',
			'easy-wp-smtp',
			'post-smtp',
			'fluent-smtp',
			'smtp-mailer',
			'mailgun',
			'sparkpost',
			'sendgrid-email-delivery-simplified',
			'gmail-smtp',
			'brevo-email-marketing',
			'suremails',
			'site-mailer',
			'gosmtp',
			'gosmtp-pro',
			'solid-mail',
			'wp-ses',
			'wp-offload-ses',
			'postmark-approved-wordpress-plugin',
			'mailersend-official-smtp-integration',
			'smtp2go',
			'wp-smtp',
			'mailjet-for-wordpress',
			'wp-mail-bank',
			'mailster-smtp',
			'sendinblue-wordpress-plugin',
		);

		$smtp_plugin_name = '';

		foreach ( $this->get_active_plugin_files() as $plugin ) {
			$dir = false !== strpos( $plugin, '/' ) ? dirname( $plugin ) : basename( $plugin, '.php' );

			if ( in_array( strtolower( $dir ), $smtp_plugin_dirs, true ) ) {
				$smtp_plugin_name = $plugin;
				break;
			}
		}

		if ( '' === $smtp_plugin_name ) {
			if ( defined( 'SMTP_HOST' ) || defined( 'WPMS_ON' ) || defined( 'WPMS_PLUGIN_VER' ) || class_exists( 'WPMailSMTP\WPMailSMTP' ) || class_exists( 'WPMailSMTP\Core' ) ) {
				$smtp_plugin_name = 'WP Mail SMTP';
			} elseif ( class_exists( 'PostmanWpMail' ) ) {
				$smtp_plugin_name = 'Post SMTP';
			} elseif ( defined( 'FLUENTMAIL_PLUGIN_VERSION' ) ) {
				$smtp_plugin_name = 'FluentSMTP';
			}
		}

		if ( '' === $smtp_plugin_name && function_exists( 'wp_mail' ) && class_exists( 'ReflectionFunction' ) ) {
			try {
				$reflection = new ReflectionFunction( 'wp_mail' );
				$file       = wp_normalize_path( (string) $reflection->getFileName() );
				$core       = wp_normalize_path( ABSPATH . WPINC . '/' );

				if ( '' !== $file && 0 !== strpos( $file, $core ) ) {
					$smtp_plugin_name = __( 'wp_mail() replaced by a plugin', 'technical-site-auditor' );
				}
			} catch ( Throwable $e ) {
				unset( $e );
			}
		}

		// The last test e-mail (Settings - Advanced) saw the mailer PHPMailer
		// really used: SMTP or a plugin transport there settles the question,
		// whatever configured it. Only a recent test counts.
		$last_test = class_exists( 'WTSA_Mail_Monitor' ) ? WTSA_Mail_Monitor::get_last_test() : null;
		$test_mail = '';

		if ( is_array( $last_test ) && ! empty( $last_test['sent'] ) && ( time() - (int) $last_test['time'] ) < 30 * DAY_IN_SECONDS ) {
			$test_mail = isset( $last_test['mailer'] ) ? (string) $last_test['mailer'] : '';

			if ( '' === $smtp_plugin_name && WTSA_Mail_Monitor::is_external_mailer( $test_mail ) ) {
				$smtp_plugin_name = WTSA_Mail_Monitor::mailer_label( $test_mail );
			}
		}

		if ( '' === $smtp_plugin_name ) {
			$transport = '' !== $test_mail
				/* translators: %s: mailer, e.g. PHP mail() */
				? sprintf( __( '%s (seen in the last test e-mail)', 'technical-site-auditor' ), WTSA_Mail_Monitor::mailer_label( $test_mail ) )
				: __( 'PHP mail() (assumed; SMTP set up in custom code cannot be detected)', 'technical-site-auditor' );

			return array(
				'issue' => 'no_smtp_configured',
				'data'  => array(
					'likely_transport' => $transport,
				),
			);
		}

		return array(
			'issue' => null,
			'data'  => array(
				'smtp_plugin' => $smtp_plugin_name,
			),
		);
	}

	/**
	 * Check loopback request.
	 *
	 * Requests the homepage, which is what WP-Cron spawning, Site Health and
	 * this scanner need. The REST API is tested separately.
	 *
	 * @return array Result with 'success', 'error' and optional 'hint'.
	 */
	private function check_loopback() {
		$response = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'             => 10,
				'sslverify'           => false,
				'limit_response_size' => 64 * KB_IN_BYTES,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'error'   => $response->get_error_message(),
				'hint'    => '',
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		// 200-399: the server reached itself (redirects are fine).
		if ( $code >= 200 && $code < 400 ) {
			return array(
				'success' => true,
				'error'   => null,
				'hint'    => '',
			);
		}

		$hint = '';

		if ( 401 === $code ) {
			$hint = __( 'The site asks for a password (HTTP authentication). WP-Cron and other loopback requests cannot log in.', 'technical-site-auditor' );
		} elseif ( 403 === $code || 429 === $code ) {
			$hint = __( 'A firewall, CDN or security plugin is blocking requests from the server itself.', 'technical-site-auditor' );
		} elseif ( 503 === $code ) {
			$hint = __( 'The site answered "Service Unavailable" - a maintenance or coming-soon mode may be active.', 'technical-site-auditor' );
		}

		return array(
			'success' => false,
			/* translators: %d: HTTP status code. */
			'error'   => sprintf( __( 'HTTP %d response', 'technical-site-auditor' ), $code ),
			'hint'    => $hint,
		);
	}

	/**
	 * Check REST API availability.
	 *
	 * An anonymous request answered 401/403 WITH a WordPress REST error body
	 * (rest_forbidden, rest_not_logged_in, ...) means the API works and is
	 * restricted to logged-in users - which the block editor handles fine. That
	 * is not reported. A 401/403 without a REST body comes from something in
	 * front of WordPress and is reported as a notice.
	 *
	 * @return array Result with 'available', 'error' and optional 'severity'.
	 */
	private function check_rest_api() {
		$response = wp_remote_get(
			rest_url( 'wp/v2/types' ),
			array(
				'timeout'   => 10,
				'sslverify' => false,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'available' => false,
				'error'     => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 401 === $code || 403 === $code ) {
			if ( is_array( $body ) && isset( $body['code'] ) && is_string( $body['code'] ) && 0 === strpos( $body['code'], 'rest_' ) ) {
				// Restricted to authenticated users - working as intended.
				return array(
					'available' => true,
					'error'     => null,
				);
			}

			return array(
				'available' => false,
				/* translators: %d: HTTP status code. */
				'error'     => sprintf( __( 'HTTP %d response that did not come from WordPress (a firewall or server rule is blocking the REST API)', 'technical-site-auditor' ), $code ),
				'severity'  => 'notice',
			);
		}

		if ( 200 !== $code ) {
			return array(
				'available' => false,
				/* translators: %d: HTTP status code. */
				'error'     => sprintf( __( 'HTTP %d response', 'technical-site-auditor' ), $code ),
			);
		}

		if ( ! is_array( $body ) ) {
			return array(
				'available' => false,
				'error'     => __( 'The response was not valid JSON (an HTML page or a PHP warning was returned instead).', 'technical-site-auditor' ),
			);
		}

		return array(
			'available' => true,
			'error'     => null,
		);
	}

	/**
	 * Check required and recommended PHP extensions.
	 *
	 * WordPress requires only json and mysqli (json is always built into PHP
	 * 8; mysqli is not needed when a database drop-in such as the SQLite
	 * integration replaces wpdb). Everything else is recommended by the
	 * hosting handbook.
	 *
	 * @return array 'required' and 'recommended' lists of missing extensions.
	 */
	private function check_php_modules() {
		$required = array(
			'json' => 'JSON',
		);

		if ( ! file_exists( WP_CONTENT_DIR . '/db.php' ) ) {
			$required['mysqli'] = 'MySQLi';
		}

		$recommended = array(
			'curl'     => 'cURL',
			'dom'      => 'DOM',
			'exif'     => 'Exif',
			'fileinfo' => 'Fileinfo',
			'intl'     => 'Intl',
			'mbstring' => 'Multibyte String',
			'openssl'  => 'OpenSSL',
			'xml'      => 'XML',
			'zip'      => 'Zip',
		);

		$missing_required = array();

		foreach ( $required as $ext => $name ) {
			if ( ! extension_loaded( $ext ) ) {
				$missing_required[] = $name;
			}
		}

		$missing_recommended = array();

		foreach ( $recommended as $ext => $name ) {
			if ( ! extension_loaded( $ext ) ) {
				$missing_recommended[] = $name;
			}
		}

		// GD and Imagick are alternatives - only flag when both are missing.
		if ( ! extension_loaded( 'gd' ) && ! extension_loaded( 'imagick' ) ) {
			$missing_recommended[] = __( 'Imagick or GD (image processing)', 'technical-site-auditor' );
		}

		return array(
			'required'    => $missing_required,
			'recommended' => $missing_recommended,
		);
	}

	/**
	 * Check if a default theme is installed.
	 *
	 * WordPress falls back to WP_DEFAULT_THEME when the active theme is
	 * broken, so that theme is suggested by name.
	 *
	 * @return array Result with 'exists', 'suggested' and 'suggested_slug'.
	 */
	private function check_default_theme() {
		$default_slug = defined( 'WP_DEFAULT_THEME' ) ? (string) WP_DEFAULT_THEME : 'twentytwentyfive';

		$ok = array(
			'exists'         => true,
			'suggested'      => null,
			'suggested_slug' => null,
		);

		if ( wp_get_theme( $default_slug )->exists() ) {
			return $ok;
		}

		// Any installed Twenty* default theme also serves as a fallback
		// (child themes excluded).
		foreach ( wp_get_themes() as $theme_slug => $theme ) {
			$theme_slug = (string) $theme_slug;

			if ( 0 === strpos( $theme_slug, 'twenty' ) && false === strpos( $theme_slug, '-child' ) && ! $theme->parent() ) {
				return $ok;
			}
		}

		return array(
			'exists'         => false,
			'suggested'      => $this->default_theme_name( $default_slug ),
			'suggested_slug' => $default_slug,
		);
	}

	/**
	 * Human-readable name for a default theme slug.
	 *
	 * twentytwentyfive -> Twenty Twenty-Five, twentyseventeen -> Twenty Seventeen.
	 *
	 * @param string $slug Theme slug.
	 * @return string Theme name.
	 */
	private function default_theme_name( $slug ) {
		$slug = strtolower( (string) $slug );

		if ( 0 !== strpos( $slug, 'twenty' ) ) {
			return ucwords( str_replace( array( '-', '_' ), ' ', $slug ) );
		}

		$rest = substr( $slug, 6 );

		if ( 'twenty' === $rest ) {
			return 'Twenty Twenty';
		}

		if ( 0 === strpos( $rest, 'twenty' ) ) {
			return 'Twenty Twenty-' . ucfirst( substr( $rest, 6 ) );
		}

		return 'Twenty ' . ucfirst( $rest );
	}

	/**
	 * Check WordPress.org connectivity.
	 *
	 * @return array 'reachable' (bool) and 'error' (string).
	 */
	private function check_wporg_connectivity() {
		$response = wp_remote_get(
			'https://api.wordpress.org/core/version-check/1.7/',
			array(
				'timeout'   => 10,
				'sslverify' => true,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'reachable' => false,
				'error'     => $response->get_error_message(),
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		return array(
			'reachable' => 200 === $code,
			/* translators: %d: HTTP status code. */
			'error'     => 200 === $code ? '' : sprintf( __( 'HTTP %d response', 'technical-site-auditor' ), $code ),
		);
	}

	/**
	 * Check WordPress core file integrity.
	 *
	 * @return array Result with 'modified' files.
	 */
	private function check_core_integrity() {
		global $wp_version;

		// Get checksums from WordPress.org.
		$checksums = $this->get_core_checksums( $wp_version );

		if ( ! $checksums ) {
			return array( 'modified' => array() );
		}

		$modified = array();

		// Check critical files only (for performance).
		// Note: version.php is excluded because it often differs due to locale
		// settings ($wp_local_package variable) which is a false positive.
		// wp-config-sample.php is excluded because hosts commonly modify it.
		$critical_files = array(
			'wp-load.php',
			'wp-login.php',
			'wp-settings.php',
			'wp-includes/functions.php',
			'wp-includes/pluggable.php',
			'wp-includes/user.php',
			'wp-admin/admin.php',
			'wp-admin/admin-ajax.php',
		);

		foreach ( $critical_files as $file ) {
			if ( ! isset( $checksums[ $file ] ) ) {
				continue;
			}

			$file_path = ABSPATH . $file;

			if ( ! file_exists( $file_path ) ) {
				$modified[] = $file . ' (' . __( 'missing', 'technical-site-auditor' ) . ')';
				continue;
			}

			$file_hash = md5_file( $file_path );

			if ( $file_hash !== $checksums[ $file ] ) {
				$modified[] = $file;
			}
		}

		return array( 'modified' => $modified );
	}

	/**
	 * Get core file checksums from WordPress.org.
	 *
	 * @param string $version WordPress version.
	 * @return array|null Checksums or null.
	 */
	private function get_core_checksums( $version ) {
		$locale  = get_locale();
		$locales = 'en_US' === $locale ? array( 'en_US' ) : array( $locale, 'en_US' );

		foreach ( $locales as $try_locale ) {
			if ( $this->past_deadline() ) {
				return null;
			}

			$url = sprintf(
				'https://api.wordpress.org/core/checksums/1.0/?version=%s&locale=%s',
				rawurlencode( (string) $version ),
				rawurlencode( $try_locale )
			);

			$response = wp_remote_get( $url, array( 'timeout' => 10 ) );

			if ( is_wp_error( $response ) ) {
				return null;
			}

			$body = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( isset( $body['checksums'] ) && is_array( $body['checksums'] ) ) {
				return $body['checksums'];
			}
		}

		return null;
	}

	/**
	 * Check WP-Cron health.
	 *
	 * Events whose hook has no callback are ignored: running them would do
	 * nothing, so their lateness says nothing about cron health (the cleanup
	 * checks report them as orphaned events).
	 *
	 * @return array Result with 'overdue', 'overdue_count', 'oldest_overdue'.
	 */
	private function check_cron_health() {
		$crons = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();

		if ( empty( $crons ) || ! is_array( $crons ) ) {
			return array(
				'overdue'        => false,
				'overdue_count'  => 0,
				'oldest_overdue' => null,
			);
		}

		$now               = time();
		$overdue_threshold = 10 * MINUTE_IN_SECONDS; // 10 minutes grace period.
		$overdue_count     = 0;
		$oldest_overdue    = null;

		foreach ( $crons as $timestamp => $cron_hooks ) {
			if ( (int) $timestamp > $now - $overdue_threshold || ! is_array( $cron_hooks ) ) {
				continue;
			}

			foreach ( $cron_hooks as $hook => $events ) {
				if ( ! has_action( (string) $hook ) ) {
					continue;
				}

				$overdue_count += is_array( $events ) ? count( $events ) : 1;

				if ( null === $oldest_overdue || (int) $timestamp < $oldest_overdue ) {
					$oldest_overdue = (int) $timestamp;
				}
			}
		}

		$overdue_minutes = $oldest_overdue ? (int) round( ( $now - $oldest_overdue ) / 60 ) : 0;

		return array(
			'overdue'        => $overdue_count > 0 && $overdue_minutes > 30,
			'overdue_count'  => $overdue_count,
			'oldest_overdue' => $overdue_minutes > 0 ? sprintf(
				/* translators: %d: number of minutes. */
				__( '%d minutes ago', 'technical-site-auditor' ),
				$overdue_minutes
			) : null,
		);
	}

	/**
	 * Registered settings exposed to the Abilities API whose name reads like
	 * a credential.
	 *
	 * Only settings registered in this request are seen (most plugins register
	 * on admin_init or rest_api_init), so a scheduled scan can miss some; it
	 * never invents one. Core's own exposed settings (blogname, timezone ...)
	 * do not match the pattern.
	 *
	 * @return string[] Option names.
	 */
	public static function secret_like_ability_settings() {
		if ( ! function_exists( 'get_registered_settings' ) || ! function_exists( 'wp_get_ability' ) ) {
			return array();
		}

		$names = array();

		foreach ( (array) get_registered_settings() as $name => $args ) {
			if ( ! is_array( $args ) || empty( $args['show_in_abilities'] ) ) {
				continue;
			}

			if ( self::looks_like_secret_name( (string) $name ) ) {
				$names[] = (string) $name;
			}
		}

		sort( $names );

		return $names;
	}

	/**
	 * Whether an option name reads like it holds a credential.
	 *
	 * @param string $name Option name.
	 * @return bool
	 */
	public static function looks_like_secret_name( $name ) {
		// Switches and labels around a secret are not the secret.
		if ( preg_match( '/(enabled?|disabled?|_mode|_type|_label|_status|_expir\w*|_length|_hint|_url)$/i', $name ) ) {
			return false;
		}

		return (bool) preg_match( '/(secret|passw(or)?d|passphrase|token|api[_-]?key|private[_-]?key|licen[cs]e[_-]?key|access[_-]?key|auth[_-]?key|credential|smtp[_-]?pass|webhook[_-]?key|signing[_-]?key)/i', $name );
	}

	/**
	 * The version-control marker that makes WordPress skip background updates.
	 *
	 * Walks the same directories as WP_Automatic_Updater::is_vcs_checkout()
	 * (ABSPATH and everything above it that open_basedir lets PHP see) and
	 * honours its filter, so the answer is '' exactly when core would update.
	 *
	 * @return string Path of the first marker found, '' when there is none or
	 *                the automatic_updates_is_vcs_checkout filter overrides it.
	 */
	private function find_vcs_marker() {
		$found = '';
		$dir   = untrailingslashit( ABSPATH );
		$guard = 0;

		while ( '' === $found && $guard < 40 ) {
			foreach ( array( '.svn', '.git', '.hg', '.bzr' ) as $marker ) {
				// A .git file (worktree, submodule) counts since WordPress 7.2.
				if ( @file_exists( $dir . '/' . $marker ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir.
					$found = $dir . '/' . $marker;
					break;
				}
			}

			$parent = dirname( $dir );

			if ( $parent === $dir ) {
				break;
			}

			$dir = $parent;
			++$guard;
		}

		/** This filter is documented in wp-admin/includes/class-wp-automatic-updater.php */
		if ( ! apply_filters( 'automatic_updates_is_vcs_checkout', '' !== $found, ABSPATH ) ) {
			return '';
		}

		return $found;
	}

	/**
	 * Check whether minor (maintenance/security) core updates install automatically.
	 *
	 * Mirrors WordPress's own decision (WP_Automatic_Updater::is_disabled()
	 * and Core_Upgrader::should_update_to_version()):
	 * 1. The whole updater is off when file modifications are disallowed
	 *    (DISALLOW_FILE_MODS / file_mod_allowed filter), AUTOMATIC_UPDATER_DISABLED
	 *    is true, or the automatic_updater_disabled filter returns true.
	 * 2. Minor updates follow the auto_update_core_minor site option (set on
	 *    Dashboard - Updates), overridden by WP_AUTO_UPDATE_CORE, and finally by
	 *    the allow_minor_auto_core_updates filter.
	 * A version-control checkout is skipped (updates are deployed, not installed).
	 *
	 * @return array 'enabled' (bool), 'cause' (string), 'label' (string), 'fixable' (bool).
	 */
	private function check_auto_updates() {
		$ok = array(
			'enabled' => true,
			'cause'   => '',
			'label'   => '',
			'fixable' => true,
		);

		if ( ! class_exists( 'WP_Automatic_Updater' ) && file_exists( ABSPATH . 'wp-admin/includes/class-wp-automatic-updater.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-automatic-updater.php';
		}

		if ( class_exists( 'WP_Automatic_Updater' ) ) {
			$updater = new WP_Automatic_Updater();

			if ( method_exists( $updater, 'is_vcs_checkout' ) && $updater->is_vcs_checkout( ABSPATH ) ) {
				return $ok;
			}
		}

		$file_mods_allowed = function_exists( 'wp_is_file_mod_allowed' )
			? wp_is_file_mod_allowed( 'automatic_updater' )
			: ! ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS );

		if ( ! $file_mods_allowed ) {
			return array(
				'enabled' => false,
				'cause'   => 'disallow_file_mods',
				'label'   => __( 'File modifications are disallowed (DISALLOW_FILE_MODS or the file_mod_allowed filter), which also turns off all automatic updates.', 'technical-site-auditor' ),
				'fixable' => false,
			);
		}

		if ( defined( 'AUTOMATIC_UPDATER_DISABLED' ) && AUTOMATIC_UPDATER_DISABLED ) {
			return array(
				'enabled' => false,
				'cause'   => 'automatic_updater_disabled_constant',
				'label'   => __( 'AUTOMATIC_UPDATER_DISABLED is set to true in wp-config.php.', 'technical-site-auditor' ),
				'fixable' => false,
			);
		}

		if ( apply_filters( 'automatic_updater_disabled', false ) ) {
			return array(
				'enabled' => false,
				'cause'   => 'automatic_updater_disabled_filter',
				'label'   => __( 'A plugin or custom code disables the automatic updater (automatic_updater_disabled filter).', 'technical-site-auditor' ),
				'fixable' => false,
			);
		}

		$minor = 'enabled' === get_site_option( 'auto_update_core_minor', 'enabled' );
		$cause = $minor ? '' : 'option';

		if ( defined( 'WP_AUTO_UPDATE_CORE' ) ) {
			if ( false === WP_AUTO_UPDATE_CORE ) {
				$minor = false;
				$cause = 'wp_auto_update_core_false';
			} elseif ( true === WP_AUTO_UPDATE_CORE || in_array( WP_AUTO_UPDATE_CORE, array( 'minor', 'beta', 'rc', 'development', 'branch-development' ), true ) ) {
				$minor = true;
				$cause = '';
			}
		}

		$filtered = (bool) apply_filters( 'allow_minor_auto_core_updates', $minor );

		if ( $filtered ) {
			return $ok;
		}

		if ( $minor ) {
			$cause = 'allow_minor_filter';
		}

		$labels = array(
			'option'                    => __( 'Automatic updates for maintenance and security releases are switched off on Dashboard - Updates.', 'technical-site-auditor' ),
			'wp_auto_update_core_false' => __( 'WP_AUTO_UPDATE_CORE is set to false in wp-config.php.', 'technical-site-auditor' ),
			'allow_minor_filter'        => __( 'A plugin or custom code returns false from the allow_minor_auto_core_updates filter.', 'technical-site-auditor' ),
		);

		return array(
			'enabled' => false,
			'cause'   => $cause,
			'label'   => isset( $labels[ $cause ] ) ? $labels[ $cause ] : '',
			// The enable_auto_updates fix allows minor updates; it cannot win
			// against another plugin's filter with certainty, but it does
			// override the option and the WP_AUTO_UPDATE_CORE constant.
			'fixable' => 'allow_minor_filter' !== $cause,
		);
	}

	/**
	 * Theme hygiene: the active theme and, for a child theme, its parent.
	 *
	 * Mirrors the plugin hygiene checker:
	 * - "update available" comes from the update_themes site transient only;
	 * - a directory lookup is made only for themes WordPress.org itself serves
	 *   on this install (they appear in update_themes with a wordpress.org
	 *   identity), so a premium theme whose folder name collides with a
	 *   directory slug is never judged by the wrong theme;
	 * - "removed from the directory" needs an earlier confirmation that the
	 *   theme was served by WordPress.org (THEME_SEEN_OPTION) - the themes
	 *   API answers a suspended theme exactly like one that never existed;
	 * - at most THEME_MAX_REQUESTS uncached requests, cached 24 hours, and
	 *   none after the scan deadline.
	 *
	 * @return array Issues.
	 */
	private function check_theme_hygiene() {
		$issues = array();

		if ( ! function_exists( 'wp_get_theme' ) || ! function_exists( 'get_stylesheet' ) ) {
			return $issues;
		}

		$stylesheet = (string) get_stylesheet();
		$template   = (string) get_template();
		$active     = wp_get_theme( $stylesheet );

		$themes = array( $stylesheet => 'active' );

		if ( '' !== $template && $template !== $stylesheet ) {
			if ( ! wp_get_theme( $template )->exists() ) {
				$issues[] = $this->create_issue(
					'child_theme_parent_missing',
					home_url(),
					array(
						'theme'          => $active->get( 'Name' ),
						'stylesheet'     => $stylesheet,
						'missing_parent' => $template,
					)
				);
			} else {
				$themes[ $template ] = 'parent';
			}
		}

		$update_data = get_site_transient( 'update_themes' );
		$wporg_map   = $this->get_wporg_theme_map( $update_data );
		$seen        = get_option( self::THEME_SEEN_OPTION, array() );
		$seen        = is_array( $seen ) ? $seen : array();
		$seen_dirty  = false;
		$requests    = 0;

		$findings = array(
			'theme_closed_on_wporg' => array(),
			'theme_abandoned'       => array(),
			'theme_update_overdue'  => array(),
		);

		$all_auto_update = true;

		foreach ( $themes as $slug => $role ) {
			$theme = wp_get_theme( $slug );

			$row = array(
				'theme'      => $slug,
				'name'       => (string) $theme->get( 'Name' ),
				'version'    => (string) $theme->get( 'Version' ),
				'role'       => $role,
				'role_label' => 'parent' === $role
					? __( 'parent theme', 'technical-site-auditor' )
					: __( 'active theme', 'technical-site-auditor' ),
			);

			// Update pending - local data only.
			if ( is_object( $update_data ) && isset( $update_data->response ) && is_array( $update_data->response ) && ! empty( $update_data->response[ $slug ] ) ) {
				$entry       = (array) $update_data->response[ $slug ];
				$update_row  = $row;
				$auto_update = $this->theme_auto_update_enabled( $slug, $entry );

				$update_row['new_version'] = isset( $entry['new_version'] ) ? (string) $entry['new_version'] : '';
				$update_row['auto_update'] = $auto_update;

				if ( ! $auto_update ) {
					$all_auto_update = false;
				}

				$findings['theme_update_overdue'][] = $update_row;
			}

			if ( null === $wporg_map ) {
				// No usable update data: make no directory claims at all.
				continue;
			}

			$in_map = isset( $wporg_map[ $slug ] );

			if ( $in_map && ! isset( $seen[ $slug ] ) ) {
				$seen[ $slug ] = time();
				$seen_dirty    = true;
			}

			if ( ! $in_map && ! isset( $seen[ $slug ] ) ) {
				// Premium, custom or never on WordPress.org.
				continue;
			}

			// Known vulnerabilities (3.4): only for a theme WordPress.org
			// serves on this install right now, under the slug it reported.
			if ( $in_map ) {
				$vulnerable = $this->check_theme_vulnerability( $row, (string) $wporg_map[ $slug ] );

				if ( ! empty( $vulnerable ) ) {
					$issues[] = $vulnerable;
				}
			}

			$lookup_slug = $in_map ? $wporg_map[ $slug ] : $slug;
			$api         = $this->get_theme_info( $lookup_slug, $requests );

			if ( 'not_found' === $api['result'] && ! $in_map ) {
				$closed_row         = $row;
				$closed_row['slug'] = $lookup_slug;
				$closed_row['note'] = __( 'The theme was served by WordPress.org on this site before and is no longer in the directory. The reason is not published.', 'technical-site-auditor' );

				$findings['theme_closed_on_wporg'][] = $closed_row;
				continue;
			}

			if ( 'ok' !== $api['result'] || empty( $api['data']['last_updated'] ) ) {
				continue;
			}

			$updated_ts = strtotime( (string) $api['data']['last_updated'] );

			if ( $updated_ts && ( time() - $updated_ts ) > self::THEME_ABANDONED_DAYS * DAY_IN_SECONDS ) {
				$abandoned_row                 = $row;
				$abandoned_row['last_updated'] = gmdate( 'Y-m-d', $updated_ts );
				$abandoned_row['days_since']   = (int) floor( ( time() - $updated_ts ) / DAY_IN_SECONDS );

				$findings['theme_abandoned'][] = $abandoned_row;
			}
		}

		if ( $seen_dirty ) {
			update_option( self::THEME_SEEN_OPTION, $seen, false );
		}

		foreach ( $findings as $issue_type => $rows ) {
			if ( empty( $rows ) ) {
				continue;
			}

			$details = array(
				'count'  => count( $rows ),
				'themes' => $rows,
			);

			// Updates that WordPress will install on its own within hours.
			if ( 'theme_update_overdue' === $issue_type && $all_auto_update ) {
				$details['severity'] = 'notice';
				$details['note']     = __( 'Auto-updates are enabled for this theme, so WordPress should install the update on its own shortly.', 'technical-site-auditor' );
			}

			$issues[] = $this->create_issue( $issue_type, home_url(), $details );
		}

		return $issues;
	}

	/**
	 * Known vulnerabilities in one theme's installed version.
	 *
	 * The caller has established that WordPress.org serves this theme on this
	 * install, so a premium theme whose folder name collides with a directory
	 * slug is never looked up. No finding when the patched version is
	 * installed, when the version is not a version number, or when the
	 * vulnerability source did not answer (an unanswered lookup is never
	 * read as "safe" - it is simply retried on a later scan).
	 *
	 * @param array  $row  Theme row (theme, name, version, role, role_label).
	 * @param string $slug WordPress.org slug of the theme.
	 * @return array Issue, or an empty array.
	 */
	private function check_theme_vulnerability( $row, $slug ) {
		if ( '' === $slug || ! class_exists( 'WTSA_Vulnerability_Source' ) || $this->past_deadline() ) {
			return array();
		}

		$result = WTSA_Vulnerability_Source::lookup( 'theme', $slug, $this->deadline );
		$match  = WTSA_Vulnerability_Source::match( $result, $row['version'] );

		if ( null === $match ) {
			return array();
		}

		$details = array(
			'dedupe_key'        => $slug,
			'theme'             => $row['name'],
			'installed_version' => $row['version'],
			'theme_role'        => $row['role_label'],
		) + WTSA_Vulnerability_Source::issue_details( $match );

		// The active theme and its parent both run on every request.
		$details['severity'] = WTSA_Vulnerability_Source::issue_severity( $match, true );

		return $this->create_issue( 'theme_vulnerable', home_url(), $details );
	}

	/**
	 * Map of stylesheet => wp.org slug for themes WordPress.org serves here.
	 *
	 * @param object|false $update_data The update_themes site transient.
	 * @return array|null Map, or null when the update data is unusable.
	 */
	private function get_wporg_theme_map( $update_data ) {
		if ( ! is_object( $update_data ) || empty( $update_data->checked ) ) {
			return null;
		}

		$map = array();

		foreach ( array( 'response', 'no_update' ) as $bucket ) {
			if ( empty( $update_data->$bucket ) || ! is_array( $update_data->$bucket ) ) {
				continue;
			}

			foreach ( $update_data->$bucket as $stylesheet => $entry ) {
				$entry = (array) $entry;

				if ( ! $this->is_wporg_theme_entry( $entry ) ) {
					continue;
				}

				$map[ (string) $stylesheet ] = ! empty( $entry['theme'] ) && is_string( $entry['theme'] )
					? $entry['theme']
					: (string) $stylesheet;
			}
		}

		return $map;
	}

	/**
	 * Whether an update_themes entry was served by WordPress.org.
	 *
	 * Entries added for an Update URI header carry 'id' = that URI and their
	 * own package host; WordPress.org entries link to wordpress.org /
	 * downloads.wordpress.org.
	 *
	 * @param array $entry Update entry.
	 * @return bool True for WordPress.org entries.
	 */
	private function is_wporg_theme_entry( $entry ) {
		if ( ! empty( $entry['id'] ) && is_string( $entry['id'] ) ) {
			$id_host = wp_parse_url( $entry['id'], PHP_URL_HOST );

			if ( $id_host && ! $this->is_wporg_host( $id_host ) ) {
				return false;
			}
		}

		foreach ( array( 'url', 'package' ) as $field ) {
			if ( ! empty( $entry[ $field ] ) && is_string( $entry[ $field ] ) && $this->is_wporg_host( wp_parse_url( $entry[ $field ], PHP_URL_HOST ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a hostname belongs to WordPress.org.
	 *
	 * @param mixed $host Hostname.
	 * @return bool True for wordpress.org / w.org and their subdomains.
	 */
	private function is_wporg_host( $host ) {
		if ( empty( $host ) || ! is_string( $host ) ) {
			return false;
		}

		$host = strtolower( ltrim( $host, '.' ) );

		foreach ( array( 'wordpress.org', 'w.org' ) as $wporg ) {
			if ( $host === $wporg || substr( $host, -( strlen( $wporg ) + 1 ) ) === '.' . $wporg ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether WordPress will auto-update a theme.
	 *
	 * @param string $stylesheet Theme stylesheet.
	 * @param array  $entry      update_themes response entry.
	 * @return bool True when auto-updates are on for this theme.
	 */
	private function theme_auto_update_enabled( $stylesheet, $entry ) {
		$enabled = false;

		if ( function_exists( 'wp_is_auto_update_enabled_for_type' ) && wp_is_auto_update_enabled_for_type( 'theme' ) ) {
			$list    = get_site_option( 'auto_update_themes', array() );
			$enabled = is_array( $list ) && in_array( $stylesheet, $list, true );
		}

		return (bool) apply_filters( 'auto_update_theme', $enabled, (object) $entry );
	}

	/**
	 * Look up a theme in the WordPress.org themes API (cached).
	 *
	 * The themes API answers both a missing and a suspended theme with
	 * HTTP 404 {"error":"Theme not found"} (verified 2026-11-05).
	 *
	 * @param string $slug     Directory slug.
	 * @param int    $requests Uncached request counter (by reference).
	 * @return array 'result' => ok|not_found|error|deferred, 'data' for ok.
	 */
	private function get_theme_info( $slug, &$requests ) {
		$key    = self::THEME_TRANSIENT_PREFIX . md5( $slug );
		$cached = get_transient( $key );

		if ( is_array( $cached ) && isset( $cached['result'] ) ) {
			return $cached;
		}

		if ( $requests >= self::THEME_MAX_REQUESTS || $this->past_deadline() ) {
			return array( 'result' => 'deferred' );
		}

		$requests++;

		$url = 'https://api.wordpress.org/themes/info/1.2/?action=theme_information&request%5Bslug%5D=' . rawurlencode( $slug )
			. '&request%5Bfields%5D%5Bsections%5D=0&request%5Bfields%5D%5Bdescription%5D=0&request%5Bfields%5D%5Blast_updated%5D=1';

		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => self::THEME_REQUEST_TIMEOUT,
				'limit_response_size' => 256 * KB_IN_BYTES,
			)
		);

		if ( is_wp_error( $response ) ) {
			$result = array( 'result' => 'error' );
			set_transient( $key, $result, 8 * HOUR_IN_SECONDS );

			return $result;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		$not_found = 404 === $code
			|| ( is_array( $body ) && isset( $body['error'] ) && is_string( $body['error'] ) && ( false !== stripos( $body['error'], 'not found' ) || 'closed' === $body['error'] ) );

		if ( $not_found ) {
			$result = array( 'result' => 'not_found' );
			set_transient( $key, $result, 12 * HOUR_IN_SECONDS );

			return $result;
		}

		if ( 200 !== $code || ! is_array( $body ) || isset( $body['error'] ) || empty( $body['slug'] ) ) {
			$result = array( 'result' => 'error' );
			set_transient( $key, $result, HOUR_IN_SECONDS );

			return $result;
		}

		$result = array(
			'result' => 'ok',
			'data'   => array(
				'name'         => isset( $body['name'] ) ? sanitize_text_field( (string) $body['name'] ) : '',
				'version'      => isset( $body['version'] ) ? sanitize_text_field( (string) $body['version'] ) : '',
				'last_updated' => isset( $body['last_updated'] ) ? sanitize_text_field( (string) $body['last_updated'] ) : '',
			),
		);

		set_transient( $key, $result, DAY_IN_SECONDS );

		return $result;
	}
}
