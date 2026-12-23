<?php
/**
 * Security Checker.
 *
 * Checks for security issues like exposed versions, XML-RPC, debug logs,
 * exposed sensitive files, HTTP headers, HTTPS redirects, salts, etc.
 *
 * Site-wide checker: check() runs once per scan. Every remote probe is
 * bounded by a small per-request timeout and by the scan's shared deadline
 * ($context['deadline']), and nothing is reported on an HTTP status alone
 * where a content signature is available.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Security class.
 *
 * Checks security issues (site-wide).
 */
class WTSA_Checker_Security extends WTSA_Checker_Base {

	/**
	 * HSTS max-age below which a policy counts as weak (180 days).
	 *
	 * @var int
	 */
	const HSTS_MIN_MAX_AGE = 15552000;

	/**
	 * Maximum number of sensitive-file probes per scan.
	 *
	 * @var int
	 */
	const MAX_SENSITIVE_PROBES = 12;

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'security';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Security', 'technical-site-auditor' );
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
			'ssl_error'                   => array(
				'title'       => __( 'Site does not use HTTPS', 'technical-site-auditor' ),
				'description' => __( 'The site address is not served over a working HTTPS connection.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1. Get a TLS certificate from your host - almost every host offers free Let\'s Encrypt certificates in its control panel - and confirm that https://your-domain/ loads without a browser warning. 2. In Settings → General, change both "WordPress Address (URL)" and "Site Address (URL)" to https://. If they are greyed out, change WP_HOME and WP_SITEURL in wp-config.php instead. 3. Redirect all http:// requests to https:// with a 301, in your host\'s panel or the server configuration. 4. Replace http:// links stored in posts with a search-and-replace tool (for example WP-CLI: wp search-replace \'http://your-domain\' \'https://your-domain\' --skip-columns=guid), then rescan for mixed content.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'wordpress_version_exposed'   => array(
				'title'       => __( 'WordPress version exposed', 'technical-site-auditor' ),
				'description' => __( 'The exact WordPress version is visible in the homepage source: in the generator meta tag and/or as ?ver= on core scripts and styles.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Both places have to be cleaned, otherwise the version stays visible. 1. Generator tag: add remove_action( \'wp_head\', \'wp_generator\' ); and add_filter( \'the_generator\', \'__return_empty_string\' ); to a small must-use plugin or your child theme\'s functions.php. 2. Asset URLs: filter style_loader_src and script_loader_src and remove the ver query argument when it equals the WordPress version (get_bloginfo( \'version\' )), leaving plugin and theme versions alone so browser caches still refresh after their updates. The "Hide WordPress Version" fix (hide_versions) does exactly both. Hiding the version is minor hardening only - keeping WordPress updated is what protects the site.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'hide_versions',
			),
			'php_version_exposed'         => array(
				'title'       => __( 'PHP version exposed', 'technical-site-auditor' ),
				'description' => __( 'The X-Powered-By response header reveals the PHP version.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Set expose_php = Off in php.ini (or in your host\'s PHP settings panel / a .user.ini file on PHP-FPM hosts) and restart PHP if your host requires it. If a caching or hosting layer adds its own X-Powered-By, remove it there as well: on Apache add Header always unset X-Powered-By (mod_headers), on nginx use fastcgi_hide_header X-Powered-By;. As a last resort, header_remove( \'X-Powered-By\' ) on the send_headers action removes it from WordPress responses only.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'hide_php_version_header',
			),
			'file_editing_enabled'        => array(
				'title'       => __( 'File editing enabled', 'technical-site-auditor' ),
				'description' => __( 'The built-in theme and plugin file editors are available in the admin.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add define( \'DISALLOW_FILE_EDIT\', true ); to wp-config.php, above the line "That\'s all, stop editing!". This removes Appearance → Theme File Editor and Plugins → Plugin File Editor for every user. Updates and installs keep working; to also block those (for example on a deployment-managed site) use DISALLOW_FILE_MODS instead, which implies DISALLOW_FILE_EDIT. Edit files over SFTP or through your deployment workflow from then on.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_file_editing',
			),
			'xmlrpc_enabled'              => array(
				'title'       => __( 'XML-RPC login methods enabled', 'technical-site-auditor' ),
				'description' => __( 'xmlrpc.php answers and accepts authenticated methods, so passwords can be tried through it (many per request with system.multicall).', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'First check whether anything still needs XML-RPC: Jetpack (older versions), the WordPress mobile apps on self-hosted sites without Application Passwords, and some desktop blogging tools do. If nothing does, block the endpoint completely: on Apache add <Files xmlrpc.php> Require all denied </Files> to .htaccess; on nginx add location = /xmlrpc.php { deny all; }. If you need to keep it, at least disable the authenticated methods with add_filter( \'xmlrpc_enabled\', \'__return_false\' ); in a must-use plugin and make sure login rate limiting also covers xmlrpc.php.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_xmlrpc',
			),
			'rest_api_user_enum'          => array(
				'title'       => __( 'User enumeration via REST API', 'technical-site-auditor' ),
				'description' => __( 'The public /wp-json/wp/v2/users endpoint lists the user slugs (usually the login names) of everyone who has published posts.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Restrict the users endpoints to logged-in users: add a rest_endpoints filter in a must-use plugin that unsets \'/wp/v2/users\' and \'/wp/v2/users/(?P<id>[\d]+)\' when ! is_user_logged_in(), or enable the equivalent option in your security plugin. Do not disable the REST API as a whole - the block editor, the site editor and many plugins depend on it. To stop the slug from matching the login name, give each author a different "Nickname" and "Display name publicly as" (the slug itself, user_nicename, can only be changed with WP-CLI or a plugin).', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'block_user_enumeration',
			),
			'debug_log_public'            => array(
				'title'       => __( 'Debug log publicly accessible', 'technical-site-auditor' ),
				'description' => __( 'The PHP debug log can be downloaded by anyone over HTTP.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1. Move the log out of the web root: in wp-config.php set define( \'WP_DEBUG_LOG\', \'/absolute/path/outside/public_html/wp-debug.log\' ); (or set WP_DEBUG_LOG to false on a production site). 2. Delete the old, publicly reachable log file over SFTP - it may already contain file paths, queries and e-mail addresses. 3. Block the file name at server level as a safety net: on Apache add <Files "debug.log"> Require all denied </Files> to the .htaccess in wp-content; on nginx add location ~* /debug\.log$ { deny all; }. 4. Open the log URL in a private window and confirm it now returns 403 or 404.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'auto',
				'fixer'       => 'protect_debug_log',
			),
			'readme_exists'               => array(
				'title'       => __( 'readme.html accessible', 'technical-site-auditor' ),
				'description' => __( 'The WordPress readme.html file is publicly reachable. It does not contain the version number in current WordPress releases, but it confirms the site runs WordPress.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Delete readme.html from the WordPress root directory over SFTP or your host\'s file manager. Core updates put the file back, so either delete it again after each update or block it permanently at server level: on Apache add <Files "readme.html"> Require all denied </Files> to .htaccess; on nginx add location = /readme.html { deny all; }. This is low-priority hardening: WordPress can be identified in many other ways.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'delete_readme',
			),
			'hsts_missing'                => array(
				'title'       => __( 'HSTS header missing', 'technical-site-auditor' ),
				'description' => __( 'The HTTPS homepage response does not send a Strict-Transport-Security header.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Only do this once every page loads correctly over HTTPS - browsers that have seen the header refuse plain HTTP for the whole max-age period. 1. Start short: send Strict-Transport-Security: max-age=86400 (one day). On Apache: Header always set Strict-Transport-Security "max-age=86400" in .htaccess (mod_headers); on nginx: add_header Strict-Transport-Security "max-age=86400" always; in the HTTPS server block; or ask your host/CDN (Cloudflare: SSL/TLS → Edge Certificates → HSTS). 2. After a week without problems, raise it to max-age=31536000 (one year). 3. Add includeSubDomains only after confirming that every subdomain (mail, webmail, cpanel, staging, old hosts) has a valid certificate, and add preload only if you intend to submit the domain to hstspreload.org.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_hsts_header',
			),
			'hsts_weak'                   => array(
				'title'       => __( 'HSTS policy is weak or misconfigured', 'technical-site-auditor' ),
				'description' => __( 'A Strict-Transport-Security header is sent, but with a max-age below 180 days, with preload but without includeSubDomains, or over plain HTTP where browsers ignore it.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Change the header where it is set (your .htaccess or nginx server block, a security plugin, or your CDN\'s HSTS setting). 1. Raise max-age to at least 15552000 (180 days); 31536000 (one year) is the common value. 2. The preload token only has an effect together with includeSubDomains and a max-age of at least one year - either add both or drop preload. Only add includeSubDomains after confirming every subdomain has a valid certificate. 3. Send the header only on HTTPS responses: browsers ignore it over http://, and the http:// version should answer with a 301 to https:// instead. 4. Remove duplicate HSTS headers so exactly one is sent.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_hsts_header',
			),
			'missing_x_content_type'      => array(
				'title'       => __( 'Missing X-Content-Type-Options header', 'technical-site-auditor' ),
				'description' => __( 'Responses do not send X-Content-Type-Options: nosniff.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Send X-Content-Type-Options: nosniff on every response. Apache (.htaccess, mod_headers): Header always set X-Content-Type-Options "nosniff". nginx: add_header X-Content-Type-Options "nosniff" always; in the server block. Many hosts and CDNs also offer it as a "security headers" toggle. The header is safe for all sites; check afterwards that the response carries it exactly once.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_security_headers',
			),
			'missing_x_frame_options'     => array(
				'title'       => __( 'Missing X-Frame-Options header', 'technical-site-auditor' ),
				'description' => __( 'Neither X-Frame-Options nor a Content-Security-Policy frame-ancestors directive restricts who may embed the site in a frame.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Send X-Frame-Options: SAMEORIGIN, or the modern equivalent Content-Security-Policy: frame-ancestors \'self\'. Apache (.htaccess, mod_headers): Header always set X-Frame-Options "SAMEORIGIN". nginx: add_header X-Frame-Options "SAMEORIGIN" always;. If other sites legitimately embed yours (booking widgets, a parent portal), use frame-ancestors \'self\' https://partner.example instead, because X-Frame-Options cannot list other domains. WordPress already sends the header on wp-admin and the login page by itself.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_security_headers',
			),
			'missing_referrer_policy'     => array(
				'title'       => __( 'Missing Referrer-Policy header', 'technical-site-auditor' ),
				'description' => __( 'No Referrer-Policy header is sent. Current browsers default to strict-origin-when-cross-origin, so setting it mainly makes the policy explicit.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Send Referrer-Policy: strict-origin-when-cross-origin (or a stricter value such as same-origin if you do not need referral data in other sites\' analytics). Apache (.htaccess, mod_headers): Header always set Referrer-Policy "strict-origin-when-cross-origin". nginx: add_header Referrer-Policy "strict-origin-when-cross-origin" always;. Avoid no-referrer-when-downgrade and unsafe-url, which leak full URLs including query strings to other sites.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_security_headers',
			),
			'csp_missing'                 => array(
				'title'       => __( 'No Content-Security-Policy header', 'technical-site-auditor' ),
				'description' => __( 'No enforcing Content-Security-Policy header was found on the homepage response.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Treat this as a project, not a switch: inline scripts from the theme, page builders, analytics and consent tools all have to be allowed, and a careless policy breaks the site for visitors while looking fine to you. 1. Send the policy as Content-Security-Policy-Report-Only first, for example default-src \'self\'; script-src \'self\' plus the domains you load scripts from; object-src \'none\'; base-uri \'self\'; frame-ancestors \'self\'; with a report-uri/report-to endpoint. 2. Browse the whole site (front end, checkout, logged-in editor) and read the browser console and reports for what would be blocked; add those sources. 3. Only when the reports are clean, rename the header to Content-Security-Policy. Note: upgrade-insecure-requests on its own only fixes mixed content - it gives no protection against injected scripts.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'deprecated_security_headers' => array(
				'title'       => __( 'Deprecated security headers in use', 'technical-site-auditor' ),
				'description' => __( 'The response sends X-XSS-Protection with the legacy auditor switched on, or Expect-CT. Both headers are deprecated and no longer do anything useful.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Remove the headers where they are set - typically an .htaccess or nginx block, a security plugin\'s "add security headers" option, a CDN rule, or a functions.php snippet. On Apache you can also strip them centrally with Header always unset X-XSS-Protection and Header always unset Expect-CT (mod_headers); on nginx remove the add_header lines. Nothing replaces them one to one: XSS protection comes from escaping output and a Content-Security-Policy, and browsers enforce Certificate Transparency on their own. X-XSS-Protection: 0 (auditor explicitly off) is harmless and is not reported.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'remove_deprecated_headers',
			),
			'missing_permissions_policy'  => array(
				'title'       => __( 'Missing Permissions-Policy header', 'technical-site-auditor' ),
				'description' => __( 'No Permissions-Policy header restricts powerful browser features such as camera, microphone and geolocation.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Send a Permissions-Policy that switches off only the features the site never uses, for example camera=(), microphone=(), payment=(), usb=(). Be careful with geolocation: store locators, maps and delivery-area widgets need it, so use geolocation=(self) or leave it out if anything on the site asks for the visitor\'s location. Apache (.htaccess, mod_headers): Header always set Permissions-Policy "camera=(), microphone=(), payment=(), usb=()". nginx: add_header Permissions-Policy "camera=(), microphone=(), payment=(), usb=()" always;. Test embedded videos, maps and payment forms afterwards.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_security_headers',
			),
			'pingback_enabled'            => array(
				'title'       => __( 'Pingbacks accepted', 'technical-site-auditor' ),
				'description' => __( 'The site accepts incoming pingbacks through XML-RPC, which are mostly spam and can be abused to make the site send requests to third parties.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1. Settings → Discussion: uncheck "Allow link notifications from other blogs (pingbacks and trackbacks) on new posts". This only affects new posts. 2. Close pings on existing posts: Posts → All Posts, select all, Bulk actions → Edit, set "Pings" to "Do not allow" (repeat for pages and other post types), or run wp post list --format=ids | xargs wp post update --ping_status=closed with WP-CLI. 3. Optionally remove the pingback.ping XML-RPC method with an xmlrpc_methods filter, or block xmlrpc.php entirely if nothing uses it.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_pingbacks',
			),
			'author_enumeration'          => array(
				'title'       => __( 'Author enumeration possible', 'technical-site-auditor' ),
				'description' => __( 'Requesting /?author=N reveals the author\'s user slug (usually the login name), either through a redirect to the author archive or in the archive page itself.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Answer ?author=N requests from logged-out visitors with 403 or 404 instead of a redirect: in a must-use plugin, hook template_redirect (before redirect_canonical, priority 0) and call status_header( 403 ) and exit when isset( $_GET[\'author\'] ) and ! is_user_logged_in(), or enable "block user enumeration" in your security plugin. Author archives at /author/slug/ keep working. Also restrict the REST users endpoint (see the REST API enumeration check), otherwise the same slugs remain available there, and use display names that differ from login names.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'block_user_enumeration',
			),
			'login_no_rate_limit'         => array(
				'title'       => __( 'No login rate limiting detected', 'technical-site-auditor' ),
				'description' => __( 'No known login-protection plugin or host-level protection was detected. Protection configured in a firewall, CDN or fail2ban outside WordPress cannot be seen by this check.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'First ask your host whether wp-login.php and xmlrpc.php are already rate-limited at server level (many managed hosts do this); if so, this notice can be ignored. Otherwise install one login-protection plugin, for example Limit Login Attempts Reloaded, Loginizer, Wordfence or Solid Security, and make sure it also covers XML-RPC. Cloudflare users can add a rate-limiting rule for /wp-login.php. Combine it with strong passwords and two-factor authentication for administrators.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'directory_listing'           => array(
				'title'       => __( 'Directory listing enabled', 'technical-site-auditor' ),
				'description' => __( 'The web server lists the contents of a directory under wp-content/uploads that has no index file.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Disable automatic directory indexes for the whole site. Apache: add Options -Indexes to the .htaccess file in the WordPress root (outside the # BEGIN WordPress block). nginx: make sure autoindex is off (the default) in every server and location block - remove any autoindex on; line - and reload nginx. On LiteSpeed the Apache rule works. Then open the listed directory URL in a private window and confirm it returns 403 Forbidden instead of a file list.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_directory_listing',
			),
			'install_php_accessible'      => array(
				'title'       => __( 'install.php responds 200', 'technical-site-auditor' ),
				'description' => __( 'wp-admin/install.php is publicly reachable. On an installed site it only shows "Already Installed", but it is a needless public entry point and would become the installer if the database tables were ever lost.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Deny public access to the installer scripts. Apache: create (or edit) wp-admin/.htaccess with <FilesMatch "^(install|setup-config)\.php$"> Require all denied </FilesMatch>. nginx: add location ~* ^/wp-admin/(install|setup-config)\.php$ { deny all; } to the server block and reload. Do not delete the files - core updates restore them. Confirm afterwards that /wp-admin/install.php returns 403.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'block_install_php',
			),
			'admin_user_exists'           => array(
				'title'       => __( '"admin" username exists', 'technical-site-auditor' ),
				'description' => __( 'A user with the login name "admin" has a role on this site. It is the first username every brute-force attack tries.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'WordPress cannot rename a login, so replace the account: 1. Users → Add New: create an account with a unique login name, a strong password and the same role as "admin". 2. Log out and log in with the new account. 3. Users → All Users → "admin" → Delete, and choose "Attribute all content to" the new account. 4. Update any integration that logged in as "admin" (apps, application passwords, deployment scripts). If "admin" only has the Subscriber role and is not yours, deleting it is enough.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'blog_public_discouraged'     => array(
				'title'       => __( 'Search engine indexing is discouraged', 'technical-site-auditor' ),
				'description' => __( 'The "Discourage search engines from indexing this site" setting is enabled under Settings → Reading. Every page is sent with a noindex robots directive.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1. Go to Settings → Reading and uncheck "Discourage search engines from indexing this site", then Save Changes. 2. If the box is already unchecked but this is still reported, look for WP_ENVIRONMENT_TYPE or a hosting/staging plugin that forces the setting. 3. In Google Search Console, submit your sitemap and use URL Inspection → "Request indexing" on the homepage and key pages to speed up recovery. On a staging or development copy, leave the setting on - that is what it is for.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'auto',
				'fixer'       => 'enable_search_indexing',
			),
			'registration_default_role'   => array(
				'title'       => __( 'Open registration with elevated default role', 'technical-site-auditor' ),
				'description' => __( 'Anyone can register an account, and new users receive a role that can publish, upload files or manage the site.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1. Go to Settings → General (on multisite: Network Admin → Settings for registration, and each site\'s Settings → General for the role). 2. Set "New User Default Role" to Subscriber (or Customer on a WooCommerce shop), or uncheck "Anyone can register" if the site does not need public sign-ups. 3. Review Users → All Users, filter by the elevated role, and delete or downgrade accounts you do not recognise; check their posts and uploads for spam or malicious files.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'auto',
				'fixer'       => 'set_default_role',
			),
			'wp_config_permissions'       => array(
				'title'       => __( 'wp-config.php is world-writable', 'technical-site-auditor' ),
				'description' => __( 'wp-config.php has permissions that let every user account on the server change it (for example 0666 or 0777).', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Set the file to 0640 (owner read/write, group read) or 0600 over SSH with chmod 640 wp-config.php, or in your SFTP client\'s / file manager\'s "Permissions" dialog. Then load the site: if it shows a database connection error, PHP runs as a user outside the file\'s group - use 0644 and ask your host which setting they recommend. Never leave it at 0666 or 0777.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'fix_wp_config_permissions',
			),
			'uploads_php_execution'       => array(
				'title'       => __( 'PHP execution not blocked in uploads directory', 'technical-site-auditor' ),
				'description' => __( 'No protective rules were found that block PHP files from executing in wp-content/uploads. This is a static check of protective rules, not a live exploit test.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Apache/LiteSpeed: create wp-content/uploads/.htaccess containing <FilesMatch "\.(?i:php[0-9]?|phtml|phar)$"> Require all denied </FilesMatch>. nginx: .htaccess has no effect - add location ~* ^/wp-content/uploads/.*\.(php[0-9]?|phtml|phar)$ { deny all; } to the server block (before the generic PHP location) and reload nginx, or ask your host to do it. Test by uploading a harmless test.php over SFTP into uploads, requesting it (expect 403) and deleting it again.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'block_php_uploads',
			),
			'sensitive_files_exposed'     => array(
				'title'       => __( 'Sensitive file publicly downloadable', 'technical-site-auditor' ),
				'description' => __( 'A file that should never be public (environment file, Git metadata, wp-config.php backup, database dump, phpinfo page or database admin tool) is served over HTTP. Reported only when the response content matches the file type, never on status code alone.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1. Delete the file from the web root over SFTP (or move it outside public_html) - backups, dumps, phpinfo and Adminer files have no business on a live site. 2. If secrets were exposed (.env values, a wp-config.php backup, a database dump), treat them as leaked: change the database password and update wp-config.php, regenerate the authentication keys and salts, and rotate any API keys in the file. 3. Block these patterns at server level so new copies are never served. Apache (.htaccess): <FilesMatch "(^\.env|^\.git|\.(sql|bak|old|orig|save|swp)$|~$)"> Require all denied </FilesMatch> plus RedirectMatch 404 /\.git. nginx: location ~ /\.(env|git) { deny all; } and location ~* \.(sql|bak|old|orig|save|swp)$ { deny all; }. 4. Request the URL again and confirm 403 or 404.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'auto',
				'fixer'       => 'block_sensitive_files',
			),
			'default_salts'               => array(
				'title'       => __( 'Authentication keys and salts are missing, default or weak', 'technical-site-auditor' ),
				'description' => __( 'One or more of the eight secret keys in wp-config.php is missing, still set to "put your unique phrase here", shorter than 32 characters, or identical to another key.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1. Open https://api.wordpress.org/secret-key/1.1/salt/ - it returns eight fresh define() lines. 2. In wp-config.php, replace the existing AUTH_KEY … NONCE_SALT lines (or add them above "That\'s all, stop editing!") with the generated block. With WP-CLI you can run wp config shuffle-salts instead. 3. Save the file. Every user, including you, is logged out once and has to log in again - that is expected. Keep the keys secret and out of version control.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'php_errors_displayed'        => array(
				'title'       => __( 'PHP errors shown to visitors', 'technical-site-auditor' ),
				'description' => __( 'PHP warnings or errors are printed into the page output (seen in the homepage HTML, or display_errors / WP_DEBUG_DISPLAY is on in production).', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1. In wp-config.php set define( \'WP_DEBUG_DISPLAY\', false ); and, if you want to keep a log, define( \'WP_DEBUG_LOG\', \'/path/outside/the/web/root/debug.log\' );. On a production site WP_DEBUG itself should normally be false. 2. Set display_errors = Off in php.ini or your host\'s PHP settings, so errors that happen before WordPress loads stay hidden too. 3. Fix the underlying warnings: the message names the plugin or theme file - update or replace it. 4. Reload the page in a private window and confirm no "Warning:" or "Deprecated:" text appears.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'hide_php_errors',
			),
			'https_redirect_missing'      => array(
				'title'       => __( 'HTTP or alternate host not redirected', 'technical-site-auditor' ),
				'description' => __( 'The site also answers with content on http:// or on the www / non-www variant of the domain instead of redirecting to the canonical address, so two copies of the site are live.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Redirect every non-canonical variant with a single 301 to the address in Settings → General. Easiest: enable "Force HTTPS" / "Always use HTTPS" and the www or non-www redirect in your host\'s panel or CDN (Cloudflare: SSL/TLS → Edge Certificates → Always Use HTTPS, plus a redirect rule for the host). Apache (.htaccess, above # BEGIN WordPress): RewriteEngine On, RewriteCond %{HTTPS} off [OR], RewriteCond %{HTTP_HOST} !^example\.com$ [NC], RewriteRule ^ https://example.com%{REQUEST_URI} [L,R=301] (behind a proxy, test %{HTTP:X-Forwarded-Proto} instead of %{HTTPS}). nginx: a separate server block for port 80 and the other host with return 301 https://example.com$request_uri;. Check afterwards that each variant answers with exactly one 301.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'force_https_redirect',
			),
			'security_txt_missing'        => array(
				'title'       => __( 'No security.txt file', 'technical-site-auditor' ),
				'description' => __( 'The site does not serve a security.txt file (RFC 9116) at /.well-known/security.txt or /security.txt: a plain-text file with a Contact line that tells security researchers where to report a vulnerability they found. Local, development and staging sites are not checked.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1. Decide which address should receive security reports (a monitored mailbox such as security@yourdomain, or the URL of a contact form). 2. Create a plain-text file with at least these two lines: "Contact: mailto:security@yourdomain" and "Expires: 2027-01-01T00:00:00Z" (a date at most a year ahead, in this exact format; the file is invalid without it). Optional: "Preferred-Languages: en". 3. Upload it over SFTP as .well-known/security.txt in the root of the domain (create the .well-known folder if it is missing), so that https://yourdomain/.well-known/security.txt opens it. 4. If the address answers 403 or 404 although the file is there, the server blocks paths that begin with a dot: on nginx add "location ^~ /.well-known/ { allow all; }" before the rule that denies dot files, or ask your host. 5. Put a reminder in your calendar to renew the Expires date.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_security_txt',
			),
			'security_txt_expired'        => array(
				'title'       => __( 'security.txt has expired', 'technical-site-auditor' ),
				'description' => __( 'The site serves a security.txt file whose Expires date has passed. RFC 9116 tells researchers not to trust an expired file, so the contact in it may be ignored.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check that the Contact line still names a monitored address, then set the Expires line to a new date at most a year ahead, in the format 2027-01-01T00:00:00Z, and upload the file again (.well-known/security.txt in the root of the domain). If the file is signed with OpenPGP, sign the new version again. If this plugin created the file, undo "Add security.txt" under Fixes → Applied & history and apply it again: that writes a new file valid for one year.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run security checks.
	 *
	 * @param array $context Site-wide context. Uses is_https, deadline and the
	 *                       home_* keys when the scanner provides them.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$context = is_array( $context ) ? $context : array();
		$issues  = array();
		$url     = home_url();

		// The site's own environment decides a few severities below.
		$environment = function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production';
		$is_local    = $this->is_local_environment();
		$is_https    = $this->context_is_https( $context );

		// ------------------------------------------------------------------
		// In-process checks first: they cost nothing and never time out.
		// ------------------------------------------------------------------

		// SSL/HTTPS - decided from the home URL scheme and a real request
		// (scanner context), never from is_ssl(), which is false in WP-CLI,
		// system cron and behind TLS-terminating proxies.
		$scheme = strtolower( (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) );

		// An https:// site whose home request failed altogether (loopback
		// blocked, timeout) says nothing about its certificate: the scan
		// completeness panel reports that failure, this check stays quiet.
		if ( ! $is_https && ! ( 'https' === $scheme && ! empty( $context['home_error'] ) ) ) {
			$details = array(
				'home_url' => home_url( '/' ),
				'note'     => 'https' === $scheme
					? __( 'The site address is configured as https://, but an HTTPS request to it did not succeed. Check the certificate and the server\'s HTTPS configuration.', 'technical-site-auditor' )
					: __( 'The site address in Settings → General starts with http://.', 'technical-site-auditor' ),
			);

			if ( $is_local ) {
				$details['severity'] = 'notice';
				$details['note']    .= ' ' . __( 'This looks like a local or development site, where plain HTTP is common.', 'technical-site-auditor' );
			}

			$issues[] = $this->issue( 'ssl_error', $url, $details );
		}

		// File editing. DISALLOW_FILE_MODS (or the file_mod_allowed filter)
		// also removes the editors, so it counts as disabled.
		if ( ! $this->file_editing_disabled() ) {
			$issues[] = $this->issue( 'file_editing_enabled', $url );
		}

		// "Discourage search engines" (blog_public).
		if ( '0' === (string) get_option( 'blog_public' ) ) {
			$details = array();

			if ( 'staging' === $environment || $is_local ) {
				// Discouraging indexing is the intended state on staging and
				// development copies. The one-click fix stays (it is a core
				// option with an undo record), but asks first - the same
				// question the enable_search_indexing fixer asks on its card.
				$details['severity'] = 'notice';
				$details['confirm']  = __( 'This site identifies itself as a staging or development environment, where discouraging search engines is intended. Enable indexing anyway?', 'technical-site-auditor' );
				$details['note']     = __( 'This site identifies itself as a staging or development environment, where discouraging search engines is intended. Leave the setting on here and make sure it is off on the production site.', 'technical-site-auditor' );
			}

			$issues[] = $this->issue( 'blog_public_discouraged', $url, $details );
		}

		// Open registration with an elevated default role.
		$issues = array_merge( $issues, $this->check_registration_role() );

		// "admin" user with a role on this site.
		$issues = array_merge( $issues, $this->check_admin_user() );

		// Secret keys and salts.
		$issues = array_merge( $issues, $this->check_salts() );

		// wp-config.php file permissions.
		$issues = array_merge( $issues, $this->check_wp_config_permissions() );

		// Login rate limiting.
		$issues = array_merge( $issues, $this->check_login_rate_limit() );

		// ------------------------------------------------------------------
		// Remote probes, most important first, each skipped once the scan's
		// shared deadline has passed.
		// ------------------------------------------------------------------

		$home        = $this->get_home_response( $context );
		$server_kind = $this->server_kind( $home );

		// PHP execution in the uploads directory (static, but needs the
		// server type, which may come from the home response).
		$issues = array_merge( $issues, $this->check_uploads_php_execution( $server_kind ) );

		// PHP errors in the output (homepage HTML + configuration).
		$issues = array_merge( $issues, $this->check_php_errors_displayed( $home, $environment, $is_local ) );

		// WordPress version in the homepage source.
		$issues = array_merge( $issues, $this->check_wp_version_exposed( $home ) );

		// Sensitive files (critical) - local existence first, then a small
		// ranged request per candidate.
		$issues = array_merge( $issues, $this->check_sensitive_files( $context, $server_kind ) );

		// Debug log.
		$issues = array_merge( $issues, $this->check_debug_log( $context, $server_kind ) );

		// http:// and www / non-www variants. The http:// probe is reused by
		// the HSTS check (a header sent over plain HTTP).
		$http_probe = null;
		$issues     = array_merge( $issues, $this->check_https_redirects( $context, $is_https, $is_local, $http_probe ) );

		// Response headers (HSTS, security headers, CSP, X-Powered-By).
		$issues = array_merge( $issues, $this->check_http_headers( $context, $home, $is_https, $http_probe ) );

		// XML-RPC and pingbacks share one POST to xmlrpc.php.
		$xmlrpc = $this->probe_xmlrpc( $context );
		$issues = array_merge( $issues, $this->check_xmlrpc( $xmlrpc ) );
		$issues = array_merge( $issues, $this->check_pingbacks( $xmlrpc ) );

		// User enumeration (REST and ?author=N).
		$issues = array_merge( $issues, $this->check_rest_user_enum( $context ) );
		$issues = array_merge( $issues, $this->check_author_enumeration( $context ) );

		// Directory listing.
		$issues = array_merge( $issues, $this->check_directory_listing( $context, $server_kind ) );

		// readme.html.
		$issues = array_merge( $issues, $this->check_readme( $context ) );

		// wp-admin/install.php.
		$issues = array_merge( $issues, $this->check_install_php( $context, $server_kind ) );

		// security.txt (a notice; last, so it never takes time from the rest).
		$issues = array_merge( $issues, $this->check_security_txt( $context, $environment, $is_local ) );

		return array_values( array_filter( $issues ) );
	}

	// =====================================================================
	// Shared helpers
	// =====================================================================

	/**
	 * Create an issue and apply per-issue overrides.
	 *
	 * 'severity' and 'fix_type' in $details override the definition for this
	 * one issue (A3 contract). They are applied here as well, so the result is
	 * right whether or not the base class already consumed them; a fix_type
	 * other than 'auto' also drops the fixer, so no Fix button is offered for
	 * a fix that cannot work in this environment.
	 *
	 * @param string $type    Issue type.
	 * @param string $url     URL.
	 * @param array  $details Details, optionally with severity/fix_type/dedupe_key.
	 * @return array Issue, or an empty array for an unknown type.
	 */
	private function issue( $type, $url, $details = array() ) {
		$issue = $this->create_issue( $type, $url, $details );

		if ( empty( $issue ) ) {
			return array();
		}

		foreach ( array( 'severity', 'fix_type' ) as $key ) {
			if ( isset( $issue['details'][ $key ] ) ) {
				$issue[ $key ] = $issue['details'][ $key ];
				unset( $issue['details'][ $key ] );
			} elseif ( isset( $details[ $key ] ) ) {
				$issue[ $key ] = $details[ $key ];
			}
		}

		if ( isset( $issue['fix_type'] ) && 'auto' !== $issue['fix_type'] ) {
			unset( $issue['fixer'] );
		}

		if ( isset( $issue['details'] ) && empty( $issue['details'] ) ) {
			unset( $issue['details'] );
		}

		return $issue;
	}

	/**
	 * Whether the scan's shared deadline for site-wide work has passed.
	 *
	 * @param array $context Site-wide context.
	 * @return bool True when no further remote probes should be started.
	 */
	private function past_deadline( $context ) {
		$deadline = isset( $context['deadline'] ) ? (int) $context['deadline'] : 0;

		if ( $deadline <= 0 ) {
			// No deadline from the scanner: fall back to a fixed budget
			// counted from the first call in this request.
			static $fallback = null;

			if ( null === $fallback ) {
				$fallback = time() + 45;
			}

			$deadline = $fallback;
		}

		return time() > $deadline;
	}

	/**
	 * Whether the site is served over working HTTPS.
	 *
	 * Uses the scanner's is_https (home URL scheme + a real request). The
	 * fallback is the home URL scheme - never is_ssl(), which describes the
	 * current request, not the site.
	 *
	 * @param array $context Site-wide context.
	 * @return bool
	 */
	private function context_is_https( $context ) {
		if ( isset( $context['is_https'] ) ) {
			return (bool) $context['is_https'];
		}

		return 'https' === strtolower( (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) );
	}

	/**
	 * Normalise response headers to lowercase name => string value.
	 *
	 * WordPress returns repeated headers as arrays (and the headers object is a
	 * CaseInsensitiveDictionary); every value is flattened with ", " so string
	 * functions never receive an array.
	 *
	 * @param mixed $headers Headers array, dictionary object or anything else.
	 * @return array Lowercase header name => string.
	 */
	private function normalize_headers( $headers ) {
		$normalized = array();

		if ( is_object( $headers ) && method_exists( $headers, 'getAll' ) ) {
			$headers = $headers->getAll();
		}

		if ( ! is_array( $headers ) && ! ( $headers instanceof Traversable ) ) {
			return $normalized;
		}

		foreach ( $headers as $name => $value ) {
			if ( ! is_string( $name ) ) {
				continue;
			}

			$normalized[ strtolower( $name ) ] = $this->header_string( $value );
		}

		return $normalized;
	}

	/**
	 * Flatten one header value to a string.
	 *
	 * @param mixed $value Header value (string, array of strings, null).
	 * @return string
	 */
	private function header_string( $value ) {
		if ( is_array( $value ) ) {
			$value = implode( ', ', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) );
		}

		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * Get one header from a raw wp_remote_*() response as a string.
	 *
	 * @param array|WP_Error $response Response.
	 * @param string         $name     Header name.
	 * @return string
	 */
	private function response_header( $response, $name ) {
		if ( is_wp_error( $response ) ) {
			return '';
		}

		return $this->header_string( wp_remote_retrieve_header( $response, $name ) );
	}

	/**
	 * Get the homepage response (status, headers, HTML, final URL).
	 *
	 * The scanner's site-wide context carries the homepage it already
	 * fetched. Without it, one GET follows up to three redirects, so a
	 * language redirect (/ -> /sv/) is not mistaken for the homepage.
	 *
	 * @param array $context Site-wide context.
	 * @return array {
	 *     @type bool   $ok        True when a usable (2xx) homepage response exists.
	 *     @type int    $status    HTTP status (0 when unknown).
	 *     @type array  $headers   Normalised headers.
	 *     @type string $html      Body ('' when unknown).
	 *     @type string $final_url URL after redirects.
	 * }
	 */
	private function get_home_response( $context ) {
		$home = array(
			'ok'        => false,
			'status'    => 0,
			'headers'   => array(),
			'html'      => '',
			'final_url' => home_url( '/' ),
		);

		if ( array_key_exists( 'home_headers', $context ) || array_key_exists( 'home_html', $context ) ) {
			$home['status']    = isset( $context['home_status'] ) ? (int) $context['home_status'] : 0;
			$home['headers']   = $this->normalize_headers( isset( $context['home_headers'] ) ? $context['home_headers'] : array() );
			$home['html']      = isset( $context['home_html'] ) && is_string( $context['home_html'] ) ? $context['home_html'] : '';
			$home['final_url'] = ! empty( $context['home_final_url'] ) && is_string( $context['home_final_url'] ) ? $context['home_final_url'] : $home['final_url'];
			$home['ok']        = $home['status'] >= 200 && $home['status'] < 300;

			return $home;
		}

		if ( $this->past_deadline( $context ) ) {
			return $home;
		}

		$response = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'             => 10,
				'redirection'         => 3,
				'sslverify'           => false,
				'limit_response_size' => 2 * MB_IN_BYTES,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $home;
		}

		$home['status']  = (int) wp_remote_retrieve_response_code( $response );
		$home['headers'] = $this->normalize_headers( wp_remote_retrieve_headers( $response ) );
		$home['html']    = (string) wp_remote_retrieve_body( $response );
		$home['ok']      = $home['status'] >= 200 && $home['status'] < 300;

		return $home;
	}

	/**
	 * Whether a 200 response sends the browser to the site's own host with a
	 * meta refresh or a script (a redirect without a redirect status).
	 *
	 * @param string $body Response body.
	 * @param string $host Site host (lower case).
	 * @return bool
	 */
	public static function has_client_side_redirect( $body, $host ) {
		$head = substr( (string) $body, 0, 20000 );
		$host = preg_quote( (string) $host, '#' );

		// <meta http-equiv="refresh" content="0; url=https://host/...">.
		if ( preg_match( '#<meta[^>]+http-equiv\s*=\s*["\']?refresh["\']?[^>]*url\s*=\s*["\']?\s*https?://(www\.)?' . $host . '#i', $head ) ) {
			return true;
		}

		// location = / location.href = / location.replace( 'https://host...' ).
		return (bool) preg_match( '#location(\.href)?\s*(=|\.replace\s*\(|\.assign\s*\()\s*["\']https?://(www\.)?' . $host . '#i', $head );
	}

	/**
	 * Classify the web server: 'apache' (incl. LiteSpeed), 'nginx', 'other'
	 * or 'unknown'.
	 *
	 * SERVER_SOFTWARE describes the server PHP runs under and is preferred.
	 * It is empty in WP-CLI / system cron, where the homepage's Server header
	 * is used instead (CDN values such as "cloudflare" say nothing about the
	 * origin and give 'unknown'). Per-issue fix_type downgrades only happen
	 * for a known non-Apache server; on 'unknown' the fixer decides.
	 *
	 * @param array $home Homepage response from get_home_response().
	 * @return string
	 */
	private function server_kind( $home ) {
		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? (string) $_SERVER['SERVER_SOFTWARE'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		if ( '' === trim( $software ) ) {
			if ( function_exists( 'apache_get_modules' ) ) {
				return 'apache';
			}

			$software = isset( $home['headers']['server'] ) ? (string) $home['headers']['server'] : '';
		}

		$software = strtolower( $software );

		if ( '' === trim( $software ) ) {
			return 'unknown';
		}

		if ( false !== strpos( $software, 'apache' ) || false !== strpos( $software, 'litespeed' ) ) {
			return 'apache';
		}

		if ( false !== strpos( $software, 'nginx' ) || false !== strpos( $software, 'openresty' ) ) {
			return 'nginx';
		}

		if ( false !== strpos( $software, 'iis' ) || false !== strpos( $software, 'caddy' ) || false !== strpos( $software, 'lighttpd' ) ) {
			return 'other';
		}

		return 'unknown';
	}

	/**
	 * Details that downgrade an .htaccess-only fix on a non-Apache server.
	 *
	 * @param string $server_kind Result of server_kind().
	 * @return array Override details (empty on Apache / unknown).
	 */
	private function htaccess_only_overrides( $server_kind ) {
		if ( ! in_array( $server_kind, array( 'nginx', 'other' ), true ) ) {
			return array();
		}

		return array(
			'fix_type' => 'guided',
			'server'   => $server_kind,
			'note'     => __( 'This server does not read .htaccess files, so the one-click fix cannot apply here. Follow the server-configuration steps instead, or ask your host.', 'technical-site-auditor' ),
		);
	}

	/**
	 * Active plugin basenames, including network-activated plugins.
	 *
	 * @return array Plugin basenames (folder/file.php).
	 */
	private function get_active_plugins() {
		$plugins = (array) get_option( 'active_plugins', array() );

		if ( is_multisite() ) {
			$network = get_site_option( 'active_sitewide_plugins', array() );

			if ( is_array( $network ) ) {
				$plugins = array_merge( $plugins, array_keys( $network ) );
			}
		}

		return array_values( array_unique( array_filter( $plugins, 'is_string' ) ) );
	}

	/**
	 * Small GET helper for probes: no redirects, short timeout, capped body.
	 *
	 * @param string $url   URL.
	 * @param array  $extra Extra request args.
	 * @return array|WP_Error Response.
	 */
	private function probe_get( $url, $extra = array() ) {
		return wp_remote_get(
			$url,
			array_merge(
				array(
					'timeout'             => 5,
					'redirection'         => 0,
					'sslverify'           => false,
					'limit_response_size' => 8192,
				),
				$extra
			)
		);
	}

	// =====================================================================
	// In-process checks
	// =====================================================================

	/**
	 * Whether the theme/plugin file editors are disabled.
	 *
	 * @return bool
	 */
	private function file_editing_disabled() {
		if ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) {
			return true;
		}

		if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
			return true;
		}

		// wp_is_file_mod_allowed() also honours the file_mod_allowed filter,
		// which core consults for the editor capabilities.
		if ( function_exists( 'wp_is_file_mod_allowed' ) && ! wp_is_file_mod_allowed( 'capability_edit_themes' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Open registration combined with an elevated default role.
	 *
	 * Decided from the role's capabilities rather than its name, so custom
	 * roles and e.g. WooCommerce's Shop Manager are covered. Subscriber,
	 * Customer and Contributor-like roles are not reported.
	 *
	 * @return array Issues found.
	 */
	private function check_registration_role() {
		if ( is_multisite() ) {
			$registration = (string) get_site_option( 'registration', 'none' );
			$open         = in_array( $registration, array( 'user', 'all' ), true );
		} else {
			$open = (bool) get_option( 'users_can_register' );
		}

		if ( ! $open ) {
			return array();
		}

		$default_role = (string) get_option( 'default_role', 'subscriber' );
		$role         = function_exists( 'get_role' ) ? get_role( $default_role ) : null;
		$caps         = ( $role && isset( $role->capabilities ) && is_array( $role->capabilities ) ) ? array_keys( array_filter( $role->capabilities ) ) : array();

		// Fallback when the role object is unavailable: judge by core names.
		if ( empty( $caps ) && in_array( $default_role, array( 'administrator', 'editor' ), true ) ) {
			$caps = array( 'edit_others_posts' );
		} elseif ( empty( $caps ) && 'author' === $default_role ) {
			$caps = array( 'publish_posts' );
		}

		$takeover = array( 'manage_options', 'edit_users', 'promote_users', 'create_users', 'install_plugins', 'activate_plugins', 'edit_plugins', 'edit_themes', 'unfiltered_html', 'edit_others_posts', 'manage_woocommerce' );
		$publish  = array( 'publish_posts', 'publish_pages', 'upload_files', 'edit_published_posts' );

		if ( array_intersect( $takeover, $caps ) ) {
			$severity = 'critical';
		} elseif ( array_intersect( $publish, $caps ) ) {
			$severity = 'warning';
		} else {
			return array();
		}

		return array(
			$this->issue(
				'registration_default_role',
				home_url(),
				array(
					'default_role' => $default_role,
					'severity'     => $severity,
				)
			),
		);
	}

	/**
	 * A user called "admin" with a role on this site.
	 *
	 * @return array Issues found.
	 */
	private function check_admin_user() {
		$admin_user = get_user_by( 'login', 'admin' );

		if ( ! $admin_user ) {
			return array();
		}

		// On multisite the login can belong to a network user who is not a
		// member of this site - nothing to report here then.
		if ( is_multisite() && function_exists( 'is_user_member_of_blog' ) && ! is_user_member_of_blog( $admin_user->ID ) ) {
			return array();
		}

		$roles = ( isset( $admin_user->roles ) && is_array( $admin_user->roles ) ) ? array_values( $admin_user->roles ) : array();

		if ( empty( $roles ) ) {
			return array();
		}

		$privileged = array_intersect( $roles, array( 'administrator', 'editor', 'shop_manager' ) ) || ( method_exists( $admin_user, 'has_cap' ) && $admin_user->has_cap( 'edit_others_posts' ) );

		return array(
			$this->issue(
				'admin_user_exists',
				home_url(),
				array(
					'user_id'  => $admin_user->ID,
					'roles'    => implode( ', ', $roles ),
					'severity' => $privileged ? 'warning' : 'notice',
				)
			),
		);
	}

	/**
	 * Authentication keys and salts.
	 *
	 * WordPress itself (wp_salt()) ignores a constant that is missing, set to
	 * the sample phrase or duplicated, and uses a random value stored in the
	 * database instead - so such a site is not trivially forgeable, but its
	 * keys live in the database. A short custom value is used as-is and is
	 * the weaker case.
	 *
	 * @return array Issues found.
	 */
	private function check_salts() {
		$names = array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' );

		$missing   = array();
		$default   = array();
		$short     = array();
		$values    = array();
		$duplicate = array();

		foreach ( $names as $name ) {
			if ( ! defined( $name ) || ! is_string( constant( $name ) ) || '' === constant( $name ) ) {
				$missing[] = $name;
				continue;
			}

			$value = constant( $name );

			if ( false !== stripos( $value, 'put your unique phrase here' ) ) {
				$default[] = $name;
				continue;
			}

			if ( strlen( $value ) < 32 ) {
				$short[] = $name;
			}

			if ( isset( $values[ $value ] ) ) {
				$duplicate[] = $name;
				$duplicate[] = $values[ $value ];
			} else {
				$values[ $value ] = $name;
			}
		}

		$duplicate = array_values( array_unique( $duplicate ) );

		if ( empty( $missing ) && empty( $default ) && empty( $short ) && empty( $duplicate ) ) {
			return array();
		}

		$details = array();

		if ( $missing ) {
			$details['missing'] = $missing;
		}

		if ( $default ) {
			$details['default_phrase'] = $default;
		}

		if ( $short ) {
			$details['shorter_than_32_chars'] = $short;
		}

		if ( $duplicate ) {
			$details['duplicated'] = $duplicate;
		}

		if ( $missing || $default ) {
			$details['note'] = __( 'WordPress replaces missing or sample keys with random values stored in the database, so logins still work - but anyone who can read the database (an SQL injection, a leaked backup) can then forge login cookies. Keys defined in wp-config.php avoid that.', 'technical-site-auditor' );
		}

		// Duplicates alone are ignored by wp_salt() in favour of database
		// values, so they are the mildest case.
		if ( ! $missing && ! $default && ! $short ) {
			$details['severity'] = 'notice';
		}

		return array( $this->issue( 'default_salts', home_url(), $details ) );
	}

	/**
	 * Check wp-config.php file permissions.
	 *
	 * Flags world-writable modes (0666/0777-style) only. Group-writable modes
	 * such as 0664 are the norm on managed hosting, where the web user and the
	 * deployment user share a group, so they are not reported.
	 *
	 * The file is looked up exactly the way wp-load.php does: ABSPATH first,
	 * then one directory up when that directory does not hold another
	 * WordPress installation (no wp-settings.php there).
	 *
	 * @return array Issues found.
	 */
	private function check_wp_config_permissions() {
		$issues = array();

		// Unix-style permission bits are meaningless on Windows.
		if ( 'WIN' === strtoupper( substr( PHP_OS, 0, 3 ) ) ) {
			return $issues;
		}

		$config_path = $this->locate_wp_config();

		if ( '' === $config_path ) {
			return $issues;
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- fileperms can fail on exotic filesystems; never fail hard.
		$perms = @fileperms( $config_path );

		if ( false === $perms ) {
			return $issues;
		}

		$mode = $perms & 0777;

		if ( $mode & 0002 ) {
			$issues[] = $this->issue(
				'wp_config_permissions',
				home_url(),
				array(
					'file'                => $config_path === ABSPATH . 'wp-config.php' ? 'wp-config.php' : '../wp-config.php',
					'current_permissions' => sprintf( '0%o', $mode ),
					'recommended'         => '0640 or 0600',
				)
			);
		}

		return $issues;
	}

	/**
	 * Locate this installation's wp-config.php the way wp-load.php does.
	 *
	 * @return string Absolute path, or '' when not found / not readable.
	 */
	private function locate_wp_config() {
		$path = ABSPATH . 'wp-config.php';

		if ( file_exists( $path ) ) {
			return is_readable( $path ) ? $path : '';
		}

		$parent = dirname( ABSPATH ) . '/wp-config.php';

		if ( @file_exists( $parent ) && ! @file_exists( dirname( ABSPATH ) . '/wp-settings.php' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir may forbid the parent directory.
			return is_readable( $parent ) ? $parent : '';
		}

		return '';
	}

	/**
	 * Login rate limiting: known plugins, Jetpack Protect, managed hosts.
	 *
	 * @return array Issues found.
	 */
	private function check_login_rate_limit() {
		// Matched on the plugin folder, so renamed main files still count.
		$protection_folders = array(
			'limit-login-attempts-reloaded',
			'limit-login-attempts',
			'loginizer',
			'wordfence',
			'better-wp-security',
			'ithemes-security-pro',
			'wp-cerber',
			'all-in-one-wp-security-and-firewall',
			'jetpack-protect',
			'wp-simple-firewall',
			'defender-security',
			'wp-defender',
			'sg-security',
			'login-lockdown',
			'wps-limit-login',
			'malcare-security',
			'ninjafirewall',
			'cleantalk-security',
			'security-ninja',
			'wp-limit-login-attempts',
			'limit-attempts',
		);

		$detected = '';

		foreach ( $this->get_active_plugins() as $plugin ) {
			$folder = strtolower( dirname( $plugin ) );

			if ( in_array( $folder, $protection_folders, true ) ) {
				$detected = $plugin;
				break;
			}
		}

		// Jetpack's Brute Force Protection module.
		if ( '' === $detected && class_exists( 'Jetpack' ) && method_exists( 'Jetpack', 'is_module_active' ) && Jetpack::is_module_active( 'protect' ) ) {
			$detected = 'jetpack:protect';
		}

		// Managed hosts with built-in login brute-force protection.
		if ( '' === $detected && ( defined( 'WPE_APIKEY' ) || function_exists( 'is_wpe' ) ) ) {
			$detected = 'host:wpengine';
		}

		if ( '' === $detected && defined( 'KINSTAMU_VERSION' ) ) {
			$detected = 'host:kinsta';
		}

		if ( '' === $detected && ( ( defined( 'IS_ATOMIC' ) && IS_ATOMIC ) || ( defined( 'IS_PRESSABLE' ) && IS_PRESSABLE ) ) ) {
			$detected = 'host:automattic';
		}

		if ( '' !== $detected ) {
			return array();
		}

		return array( $this->issue( 'login_no_rate_limit', home_url() ) );
	}

	// =====================================================================
	// Checks that use the homepage response
	// =====================================================================

	/**
	 * PHP errors printed into the output.
	 *
	 * Two independent signals:
	 * - the homepage HTML contains PHP's own error markup (any non-local
	 *   environment: a visible error is a fact, not a configuration guess);
	 * - display_errors is on, or WP_DEBUG with WP_DEBUG_DISPLAY, on a
	 *   production site (skipped in the CLI SAPI, whose ini differs from the
	 *   web server's, and when this plugin's own front-end override is on,
	 *   because the scan request is not a front-end request).
	 *
	 * @param array  $home        Homepage response.
	 * @param string $environment wp_get_environment_type().
	 * @param bool   $is_local    Local / development environment.
	 * @return array Issues found.
	 */
	private function check_php_errors_displayed( $home, $environment, $is_local ) {
		if ( $is_local ) {
			return array();
		}

		$details = array();
		$html    = isset( $home['html'] ) ? (string) $home['html'] : '';

		if ( '' !== $html ) {
			$pattern_html  = '#<b>\s*(?:Warning|Notice|Deprecated|Fatal error|Parse error|Strict Standards|Recoverable fatal error)\s*</b>\s*:.{1,500}?\bin\s*<b>[^<]{1,300}</b>\s*on line\s*<b>\d+</b>#is';
			$pattern_plain = '#(?:^|[>\s])(?:PHP\s+)?(?:Warning|Notice|Deprecated|Fatal error|Parse error):\s.{1,500}?\sin\s/\S{1,300}\.php\son\sline\s\d+#i';

			if ( preg_match( $pattern_html, $html, $match ) || preg_match( $pattern_plain, $html, $match ) ) {
				$excerpt = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $match[0] ) ) );

				$details['found_in_html'] = function_exists( 'mb_substr' ) ? mb_substr( $excerpt, 0, 240 ) : substr( $excerpt, 0, 240 );
			}
		}

		if ( 'production' === $environment && 'cli' !== PHP_SAPI && ! get_option( 'wtsa_hide_php_errors' ) ) {
			$display = strtolower( (string) ini_get( 'display_errors' ) );
			$on      = in_array( $display, array( '1', 'on', 'yes', 'true', 'stdout' ), true );

			if ( $on ) {
				$details['display_errors'] = $display;
			}

			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ) ) {
				$details['wp_debug_display'] = __( 'WP_DEBUG is on and WP_DEBUG_DISPLAY is not false', 'technical-site-auditor' );
			}
		}

		if ( empty( $details ) ) {
			return array();
		}

		return array( $this->issue( 'php_errors_displayed', home_url(), $details ) );
	}

	/**
	 * WordPress version in the homepage source.
	 *
	 * Generator meta tag, or a ?ver= query argument whose value is exactly the
	 * running core version (so 7.1 does not match 7.1.4, and plugin versions
	 * that merely start with the same digits are ignored).
	 *
	 * @param array $home Homepage response.
	 * @return array Issues found.
	 */
	private function check_wp_version_exposed( $home ) {
		$body = isset( $home['html'] ) ? (string) $home['html'] : '';

		if ( '' === $body ) {
			return array();
		}

		global $wp_version;

		$version = is_string( $wp_version ) ? $wp_version : '';
		$sources = array();

		if ( preg_match_all( '/<meta\b[^>]*>/i', $body, $metas ) ) {
			foreach ( $metas[0] as $meta ) {
				if ( preg_match( '/\bname\s*=\s*["\']?generator\b/i', $meta ) && preg_match( '/\bcontent\s*=\s*["\']\s*WordPress\s+\d+(?:\.\d+)*/i', $meta ) ) {
					$sources[] = __( 'generator meta tag', 'technical-site-auditor' );
					break;
				}
			}
		}

		if ( '' !== $version ) {
			$pattern = '/[?&](?:amp;|#038;)?ver=' . preg_quote( $version, '/' ) . '(?![0-9A-Za-z.\-])/';
			$count   = preg_match_all( $pattern, $body );

			if ( $count ) {
				/* translators: 1: number of asset URLs, 2: WordPress version */
				$sources[] = sprintf( _n( '%1$d asset URL with ?ver=%2$s', '%1$d asset URLs with ?ver=%2$s', $count, 'technical-site-auditor' ), $count, $version );
			}
		}

		if ( empty( $sources ) ) {
			return array();
		}

		return array(
			$this->issue(
				'wordpress_version_exposed',
				home_url(),
				array(
					'version' => $version,
					'sources' => $sources,
				)
			),
		);
	}

	/**
	 * Check HTTP security headers on the homepage response.
	 *
	 * @param array      $context    Site-wide context.
	 * @param array      $home       Homepage response.
	 * @param bool       $is_https   Site served over HTTPS.
	 * @param array|null $http_probe Result of the plain-HTTP probe, if any.
	 * @return array Issues found.
	 */
	private function check_http_headers( $context, $home, $is_https, $http_probe ) {
		$issues = array();

		// Headers of an error page say nothing about the site's policy.
		if ( empty( $home['ok'] ) ) {
			return $issues;
		}

		$headers = $home['headers'];

		// The four headers our own "security headers" fix sends from PHP are
		// stripped from a full-page-cached response, so a cached homepage
		// makes them look missing while every uncached visitor gets them.
		// When the fix is on and one of them is absent, ask once more with a
		// cache-busting URL before concluding anything.
		$uncached = $this->past_deadline( $context ) ? array() : $this->probe_uncached_security_headers( $headers );

		// HSTS (HTTPS sites only).
		if ( $is_https ) {
			$issues = array_merge( $issues, $this->check_hsts( $headers, $http_probe ) );
		}

		// X-Content-Type-Options.
		if ( ! $this->header_present( $headers, $uncached, 'x-content-type-options' ) ) {
			$issues[] = $this->issue( 'missing_x_content_type', home_url(), array( 'recommended' => 'nosniff' ) );
		}

		// Enforcing Content-Security-Policy (Report-Only enforces nothing).
		$csp = isset( $headers['content-security-policy'] ) ? $headers['content-security-policy'] : '';

		// X-Frame-Options, or CSP frame-ancestors (the modern equivalent).
		$has_frame_ancestors = '' !== $csp && false !== stripos( $csp, 'frame-ancestors' );

		if ( ! $this->header_present( $headers, $uncached, 'x-frame-options' ) && ! $has_frame_ancestors ) {
			$issues[] = $this->issue( 'missing_x_frame_options', home_url(), array( 'recommended' => 'SAMEORIGIN' ) );
		}

		// Referrer-Policy.
		if ( ! $this->header_present( $headers, $uncached, 'referrer-policy' ) ) {
			$issues[] = $this->issue( 'missing_referrer_policy', home_url(), array( 'recommended' => 'strict-origin-when-cross-origin' ) );
		}

		// Permissions-Policy (or legacy Feature-Policy).
		if ( ! $this->header_present( $headers, $uncached, 'permissions-policy' ) && empty( $headers['feature-policy'] ) ) {
			$issues[] = $this->issue( 'missing_permissions_policy', home_url() );
		}

		// Content-Security-Policy.
		$issues = array_merge( $issues, $this->check_csp( $headers, $csp, $is_https ) );

		// Deprecated headers still being sent.
		$issues = array_merge( $issues, $this->check_deprecated_headers( $headers ) );

		// X-Powered-By with a PHP version (may be several values, e.g. Plesk).
		$powered_by = isset( $headers['x-powered-by'] ) ? $headers['x-powered-by'] : '';

		if ( '' !== $powered_by && preg_match( '/php\s*\/?\s*\d/i', $powered_by ) ) {
			$issues[] = $this->issue( 'php_version_exposed', home_url(), array( 'header' => $powered_by ) );
		}

		return $issues;
	}

	/**
	 * HSTS: missing, or present but weak.
	 *
	 * @param array      $headers    Normalised HTTPS homepage headers.
	 * @param array|null $http_probe Plain-HTTP probe result (headers key).
	 * @return array Issues found.
	 */
	private function check_hsts( $headers, $http_probe ) {
		$value = isset( $headers['strict-transport-security'] ) ? $headers['strict-transport-security'] : '';

		if ( '' === $value ) {
			return array(
				$this->issue(
					'hsts_missing',
					home_url(),
					array(
						'recommended' => 'max-age=31536000',
						'note'        => __( 'Start with a short max-age, raise it once everything works over HTTPS, and add includeSubDomains only after checking every subdomain.', 'technical-site-auditor' ),
					)
				),
			);
		}

		$reasons = array();

		// Several headers are joined with ", "; browsers honour the first.
		$policies = array_values( array_filter( array_map( 'trim', explode( ',', $value ) ) ) );
		$policy   = isset( $policies[0] ) ? $policies[0] : $value;

		if ( count( $policies ) > 1 ) {
			$reasons[] = __( 'More than one Strict-Transport-Security header is sent; browsers use only the first.', 'technical-site-auditor' );
		}

		if ( ! preg_match( '/(?:^|;)\s*max-age\s*=\s*"?(\d+)"?/i', $policy, $m ) ) {
			$reasons[] = __( 'The header has no valid max-age directive, so browsers ignore it.', 'technical-site-auditor' );
			$max_age   = null;
		} else {
			$max_age = (int) $m[1];
		}

		if ( 0 === $max_age ) {
			// max-age=0 deliberately removes the policy: report it as missing.
			return array(
				$this->issue(
					'hsts_missing',
					home_url(),
					array(
						'header'      => $policy,
						'recommended' => 'max-age=31536000',
						'note'        => __( 'max-age=0 tells browsers to forget the HSTS policy, so it has no effect.', 'technical-site-auditor' ),
					)
				),
			);
		}

		if ( null !== $max_age && $max_age < self::HSTS_MIN_MAX_AGE ) {
			$days = (int) floor( $max_age / DAY_IN_SECONDS );

			/* translators: %d: max-age in days */
			$reasons[] = sprintf( _n( 'max-age is only %d day; at least 180 days (15552000 seconds) is recommended.', 'max-age is only %d days; at least 180 days (15552000 seconds) is recommended.', $days, 'technical-site-auditor' ), $days );
		}

		$has_preload = (bool) preg_match( '/(?:^|;)\s*preload\s*(?:;|$)/i', $policy );
		$has_subs    = (bool) preg_match( '/(?:^|;)\s*includeSubDomains\s*(?:;|$)/i', $policy );

		if ( $has_preload && ! $has_subs ) {
			$reasons[] = __( 'preload is set without includeSubDomains, so the domain does not qualify for the browser preload list.', 'technical-site-auditor' );
		}

		if ( is_array( $http_probe ) && ! empty( $http_probe['headers']['strict-transport-security'] ) ) {
			$reasons[] = __( 'The header is also sent over plain http://, where browsers ignore it; the http:// response should redirect to https:// instead.', 'technical-site-auditor' );
		}

		if ( empty( $reasons ) ) {
			return array();
		}

		return array(
			$this->issue(
				'hsts_weak',
				home_url(),
				array(
					'header'  => $policy,
					'reasons' => $reasons,
				)
			),
		);
	}

	/**
	 * Headers this plugin's "security headers via PHP" fix sends.
	 *
	 * @return array Lowercase header names.
	 */
	private function php_sent_security_headers() {
		return array(
			'x-content-type-options',
			'x-frame-options',
			'referrer-policy',
			'permissions-policy',
		);
	}

	/**
	 * Re-read the PHP-sent security headers from an uncached response.
	 *
	 * The fix at includes/fixers/class-fixer-add-security-headers.php sends
	 * X-Content-Type-Options, X-Frame-Options, Referrer-Policy and
	 * Permissions-Policy from PHP on every response. A full-page cache (or a
	 * CDN edge cache) serves the stored HTML without ever running that PHP, so
	 * the headers are missing from the cached response this scan gets.
	 *
	 * One extra request is made, and only when the fix is on AND at least one
	 * of the four is missing: the homepage with a cache-busting query argument
	 * and no-cache request headers. Anything the fresh response carries is
	 * treated as delivered.
	 *
	 * @param array $headers Normalised headers from the first response.
	 * @return array Lowercase header name => value, for headers found only on
	 *               the uncached response. Empty when no probe was made.
	 */
	private function probe_uncached_security_headers( $headers ) {
		if ( ! get_option( 'wtsa_security_headers_php' ) ) {
			return array();
		}

		$missing = array();

		foreach ( $this->php_sent_security_headers() as $name ) {
			if ( empty( $headers[ $name ] ) ) {
				$missing[] = $name;
			}
		}

		if ( empty( $missing ) ) {
			return array();
		}

		$response = wp_remote_head(
			add_query_arg( 'wtsa_cache_bust', (string) time(), home_url( '/' ) ),
			array(
				'timeout'     => 5,
				'redirection' => 3,
				'sslverify'   => false,
				'headers'     => array(
					'Cache-Control' => 'no-cache',
					'Pragma'        => 'no-cache',
				),
			)
		);

		if ( is_wp_error( $response ) || (int) wp_remote_retrieve_response_code( $response ) >= 400 ) {
			return array();
		}

		$fresh = $this->normalize_headers( wp_remote_retrieve_headers( $response ) );
		$found = array();

		foreach ( $missing as $name ) {
			if ( ! empty( $fresh[ $name ] ) ) {
				$found[ $name ] = $fresh[ $name ];
			}
		}

		return $found;
	}

	/**
	 * Whether a header was seen on either the cached or the uncached response.
	 *
	 * @param array  $headers  Normalised headers from the first response.
	 * @param array  $uncached Headers found only on the uncached probe.
	 * @param string $name     Lowercase header name.
	 * @return bool True when the header is being delivered.
	 */
	private function header_present( $headers, $uncached, $name ) {
		if ( ! empty( $headers[ $name ] ) ) {
			return true;
		}

		return ! empty( $uncached[ $name ] );
	}

	/**
	 * Check for an enforcing Content-Security-Policy header.
	 *
	 * Presence is all this can verify. A policy that consists only of
	 * upgrade-insecure-requests / block-all-mixed-content restricts no script
	 * source at all, so it counts as missing (with a note saying so).
	 *
	 * @param array  $headers  Normalised headers.
	 * @param string $csp      Enforcing Content-Security-Policy value ('' when absent).
	 * @param bool   $is_https Site served over HTTPS.
	 * @return array Issues found.
	 */
	private function check_csp( $headers, $csp, $is_https ) {
		$details = array();

		if ( '' !== $csp ) {
			$restricting = preg_replace( '/(?:^|;)\s*(?:upgrade-insecure-requests|block-all-mixed-content)\s*(?=;|$)/i', '', $csp );

			if ( '' !== trim( (string) $restricting, " \t;," ) ) {
				return array();
			}

			$details['current_policy'] = $csp;
			$details['upgrade_only']   = __( 'The policy only upgrades or blocks insecure (http://) requests. That fixes mixed content but does not restrict where scripts may load from.', 'technical-site-auditor' );
		}

		// A report-only policy means the owner is already working on this.
		$report_only = isset( $headers['content-security-policy-report-only'] ) ? $headers['content-security-policy-report-only'] : '';

		if ( '' !== $report_only ) {
			$details['report_only'] = __( 'A Content-Security-Policy-Report-Only header was found. It reports violations but enforces nothing - move it to Content-Security-Policy once the reports are clean.', 'technical-site-auditor' );
		}

		$details['note'] = __( 'Checked on the homepage response only. A policy delivered per page, or by a <meta http-equiv> tag in the HTML, is not visible to this check.', 'technical-site-auditor' );

		if ( ! $is_https ) {
			$details['note'] .= ' ' . __( 'Your site does not run on HTTPS yet - migrate first; a policy protects very little on a connection anyone can modify in transit.', 'technical-site-auditor' );
		}

		return array( $this->issue( 'csp_missing', home_url(), $details ) );
	}

	/**
	 * Check for deprecated security headers that are still being sent.
	 *
	 * X-XSS-Protection is only reported when it switches the legacy auditor ON
	 * (a value starting with 1). "X-XSS-Protection: 0" is the recommended way
	 * to disable that auditor and is deliberately not flagged.
	 *
	 * @param array $headers Normalised headers.
	 * @return array Issues found.
	 */
	private function check_deprecated_headers( $headers ) {
		$deprecated = array();

		$xss = isset( $headers['x-xss-protection'] ) ? $headers['x-xss-protection'] : '';

		if ( '' !== $xss && preg_match( '/^\s*1\b/', $xss ) ) {
			$deprecated['X-XSS-Protection'] = $xss;
		}

		$expect_ct = isset( $headers['expect-ct'] ) ? $headers['expect-ct'] : '';

		if ( '' !== $expect_ct ) {
			$deprecated['Expect-CT'] = $expect_ct;
		}

		if ( empty( $deprecated ) ) {
			return array();
		}

		return array(
			$this->issue(
				'deprecated_security_headers',
				home_url(),
				array(
					'headers' => $deprecated,
					'note'    => __( 'Detected on the homepage response. These headers may come from your server configuration, a security plugin, or a CDN - check all three if you cannot find where they are set.', 'technical-site-auditor' ),
				)
			),
		);
	}

	// =====================================================================
	// Remote probes
	// =====================================================================

	/**
	 * Sensitive files reachable over HTTP.
	 *
	 * Candidates are only requested when the file exists on disk in the
	 * directory that maps to the probed URL, so a normal site costs no
	 * requests at all. A candidate is reported only when the first few KB of
	 * the response match the file type's content signature - never on the
	 * status code alone (soft-404 pages answer 200 for everything).
	 *
	 * @param array  $context     Site-wide context.
	 * @param string $server_kind Result of server_kind().
	 * @return array Issues found.
	 */
	private function check_sensitive_files( $context, $server_kind ) {
		$issues = array();

		$roots = array(
			trailingslashit( ABSPATH ) => trailingslashit( site_url( '/' ) ),
		);

		$home_root = $this->get_home_root();

		if ( '' !== $home_root && untrailingslashit( home_url( '/' ) ) !== untrailingslashit( site_url( '/' ) ) ) {
			$roots[ $home_root ] = trailingslashit( home_url( '/' ) );
		}

		// The server's document root, when WordPress lives below it (Bedrock
		// with a document root above web/, WordPress in a sub-directory of
		// another site): .env, .git and dumps there are served from the root
		// of the host. Same names, same probe budget; the block-sensitive-
		// files fix writes to the WordPress web roots only, so findings from
		// this directory are guided.
		$outside_roots = array();
		$document_root = $this->get_document_root( array_keys( $roots ) );

		if ( '' !== $document_root ) {
			$origin = $this->origin_url();

			if ( '' !== $origin ) {
				$roots[ $document_root ]         = $origin;
				$outside_roots[ $document_root ] = true;
			}
		}

		$fixed = array(
			'.env'                  => 'env',
			'.git/HEAD'             => 'git_head',
			'.git/config'           => 'git_config',
			'wp-config.php.bak'     => 'wp_config',
			'wp-config.php.save'    => 'wp_config',
			'wp-config.php.old'     => 'wp_config',
			'wp-config.php.orig'    => 'wp_config',
			'wp-config.php~'        => 'wp_config',
			'wp-config.php.txt'     => 'wp_config',
			'wp-config.bak'         => 'wp_config',
			'wp-config.old'         => 'wp_config',
			'.wp-config.php.swp'    => 'wp_config',
			'phpinfo.php'           => 'phpinfo',
			'info.php'              => 'phpinfo',
			'php_info.php'          => 'phpinfo',
			'adminer.php'           => 'adminer',
		);

		$candidates = array();

		foreach ( $roots as $dir => $base_url ) {
			foreach ( $fixed as $relative => $kind ) {
				if ( @file_exists( $dir . $relative ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir.
					$candidate_url = $base_url . implode( '/', array_map( 'rawurlencode', explode( '/', $relative ) ) );

					if ( ! isset( $candidates[ $candidate_url ] ) ) {
						$candidates[ $candidate_url ] = array( $relative, $kind, isset( $outside_roots[ $dir ] ) );
					}
				}
			}

			// Database dumps and other wp-config copies with arbitrary names.
			$globs = array(
				'*.sql'        => 'sql',
				'*.sql.gz'     => 'sql_gz',
				'wp-config*'   => 'wp_config',
				'adminer*.php' => 'adminer',
			);

			foreach ( $globs as $pattern => $kind ) {
				$found = @glob( $dir . $pattern ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

				if ( ! is_array( $found ) ) {
					continue;
				}

				foreach ( array_slice( $found, 0, 5 ) as $path ) {
					$name = basename( $path );

					// wp-config.php itself and the sample are not leaks; other
					// .php copies are executed, not served as source.
					if ( 'wp_config' === $kind && ( in_array( $name, array( 'wp-config.php', 'wp-config-sample.php' ), true ) || '.php' === substr( $name, -4 ) ) ) {
						continue;
					}

					if ( is_file( $path ) && ! isset( $candidates[ $base_url . rawurlencode( $name ) ] ) ) {
						$candidates[ $base_url . rawurlencode( $name ) ] = array( $name, $kind, isset( $outside_roots[ $dir ] ) );
					}
				}
			}
		}

		$probes = 0;

		foreach ( $candidates as $url => $candidate ) {
			if ( $probes >= self::MAX_SENSITIVE_PROBES || $this->past_deadline( $context ) ) {
				break;
			}

			++$probes;

			list( $relative, $kind, $outside ) = $candidate;

			$response = $this->probe_get(
				$url,
				array(
					'timeout'             => 4,
					'limit_response_size' => 4096,
					'headers'             => array( 'Range' => 'bytes=0-4095' ),
				)
			);

			if ( is_wp_error( $response ) ) {
				continue;
			}

			$status = (int) wp_remote_retrieve_response_code( $response );

			if ( 200 !== $status && 206 !== $status ) {
				continue;
			}

			$body = (string) wp_remote_retrieve_body( $response );

			if ( ! $this->matches_sensitive_signature( $kind, $body ) ) {
				continue;
			}

			$details = array(
				'file'       => $relative,
				'file_url'   => $url,
				'kind'       => $this->sensitive_kind_label( $kind ),
				'dedupe_key' => $relative,
			);

			// phpinfo pages and Adminer expose configuration or a login
			// form, not stored secrets.
			if ( in_array( $kind, array( 'phpinfo', 'adminer' ), true ) ) {
				$details['severity'] = 'warning';
			}

			$details = array_merge( $details, $this->htaccess_only_overrides( $server_kind ) );

			if ( $outside ) {
				// Above the WordPress web root: out of the fixer's reach.
				$details['dedupe_key'] = 'docroot:' . $relative;
				$details['fix_type']   = 'guided';
				$details['note']       = __( 'This file is in the server\'s document root, above the WordPress installation, so the one-click fix (which protects the WordPress directories) does not reach it. Delete or move the file, or block it in the server configuration of the document root.', 'technical-site-auditor' );
			}

			$issues[] = $this->issue( 'sensitive_files_exposed', home_url(), $details );
		}

		return $issues;
	}

	/**
	 * The server's document root, when it is a directory ABOVE the WordPress
	 * roots already probed.
	 *
	 * Only a document root that contains ABSPATH counts (so it really is the
	 * root this site is served from), and only when it is none of the roots
	 * the check already covers. Empty in WP-CLI and system cron, where the
	 * server variable is not set.
	 *
	 * @param string[] $known Directories already probed.
	 * @return string Directory with trailing slash, '' when there is none.
	 */
	private function get_document_root( $known ) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- a server path, only compared and used with file_exists().
		$raw = isset( $_SERVER['DOCUMENT_ROOT'] ) ? (string) $_SERVER['DOCUMENT_ROOT'] : '';

		if ( '' === trim( $raw ) ) {
			return '';
		}

		$root    = @realpath( $raw ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir.
		$abspath = @realpath( ABSPATH ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir.

		if ( ! is_string( $root ) || ! is_string( $abspath ) || '' === $root || ! @is_dir( $root ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return '';
		}

		$root    = trailingslashit( wp_normalize_path( $root ) );
		$abspath = trailingslashit( wp_normalize_path( $abspath ) );

		// Not the filesystem root, and WordPress must live strictly below it.
		if ( '/' === $root || preg_match( '#^[A-Za-z]:/$#', $root ) || $root === $abspath || 0 !== strpos( $abspath, $root ) ) {
			return '';
		}

		foreach ( (array) $known as $dir ) {
			$resolved = @realpath( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir.

			if ( is_string( $resolved ) && trailingslashit( wp_normalize_path( $resolved ) ) === $root ) {
				return '';
			}
		}

		return $root;
	}

	/**
	 * Root URL of the site's host (scheme://host[:port]/), '' when unknown.
	 *
	 * @return string
	 */
	private function origin_url() {
		$parts = wp_parse_url( home_url( '/' ) );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}

		$scheme = ! empty( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : 'https';

		return $scheme . '://' . $parts['host'] . ( ! empty( $parts['port'] ) ? ':' . (int) $parts['port'] : '' ) . '/';
	}

	/**
	 * security.txt (RFC 9116) missing or expired.
	 *
	 * Looked for at the root of the host: /.well-known/security.txt, then the
	 * legacy /security.txt. Redirects are followed by hand, to another host
	 * too (the RFC allows a central file). A file counts when it answers 200
	 * as text/plain with a Contact line.
	 *
	 * Nothing is reported on a local, development or staging site, or when a
	 * request gave no usable answer (error, 401/403/429/5xx): a firewall that
	 * blocks the loopback request says nothing about the file.
	 *
	 * @param array  $context     Site-wide context.
	 * @param string $environment wp_get_environment_type().
	 * @param bool   $is_local    Whether the host is local.
	 * @return array Issues found.
	 */
	private function check_security_txt( $context, $environment, $is_local ) {
		if ( $is_local || 'production' !== $environment ) {
			return array();
		}

		$origin = $this->origin_url();

		if ( '' === $origin ) {
			return array();
		}

		$invalid = null;

		foreach ( array( '.well-known/security.txt', 'security.txt' ) as $relative ) {
			if ( $this->past_deadline( $context ) ) {
				return array();
			}

			$probe = $this->probe_security_txt( $origin . $relative, $context );

			if ( 'unknown' === $probe['state'] ) {
				return array();
			}

			if ( 'valid' === $probe['state'] ) {
				if ( null !== $probe['expires'] && $probe['expires'] < time() ) {
					return array(
						$this->issue(
							'security_txt_expired',
							home_url(),
							array(
								'file_url' => $probe['url'],
								'expires'  => gmdate( 'Y-m-d', (int) $probe['expires'] ),
							)
						),
					);
				}

				return array();
			}

			if ( 'invalid' === $probe['state'] && null === $invalid ) {
				$invalid = $probe;
			}
		}

		$details = array(
			'checked' => $origin . '.well-known/security.txt, ' . $origin . 'security.txt',
		);

		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$home_root = $this->get_home_root();
		$on_disk   = '' !== $home_root && '/' !== $home_root && @file_exists( $home_root . '.well-known/security.txt' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir.

		if ( null !== $invalid ) {
			// Something answers at the address: the fix never overwrites it.
			$details['fix_type'] = 'guided';
			$details['file_url'] = $invalid['url'];
			$details['note']     = $invalid['problem'];
		} elseif ( $on_disk ) {
			$details['fix_type'] = 'guided';
			$details['note']     = __( 'A .well-known/security.txt file exists in the web root, but the server does not serve it. Servers often block paths that begin with a dot: allow /.well-known/ in the server configuration (see How to fix, step 4).', 'technical-site-auditor' );
		} elseif ( '' !== trim( $home_path, '/' ) ) {
			$details['fix_type'] = 'guided';
			$details['note']     = __( 'This site lives in a sub-directory. security.txt belongs at the root of the host, outside this WordPress installation, so the file has to be created there by hand.', 'technical-site-auditor' );
		} elseif ( is_multisite() && ! is_main_site() ) {
			$details['fix_type'] = 'guided';
			$details['note']     = __( 'security.txt belongs at the root of the host, which this network site shares with the main site. Create it from the network\'s main site.', 'technical-site-auditor' );
		}

		return array( $this->issue( 'security_txt_missing', home_url(), $details ) );
	}

	/**
	 * Request one security.txt address and classify the answer.
	 *
	 * @param string $url     Address to request.
	 * @param array  $context Site-wide context.
	 * @return array array( 'state' => valid|invalid|missing|unknown, 'url' =>
	 *               final URL, 'expires' => int|null, 'problem' => string ).
	 */
	private function probe_security_txt( $url, $context ) {
		$result = array(
			'state'   => 'unknown',
			'url'     => $url,
			'expires' => null,
			'problem' => '',
		);

		$own_host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$response = null;

		for ( $hop = 0; $hop < 4; $hop++ ) {
			if ( $this->past_deadline( $context ) ) {
				return $result;
			}

			$args = array(
				'timeout'             => 4,
				'redirection'         => 0,
				'limit_response_size' => 32768,
			);

			// The site's own host through the same (loopback-tolerant) probe
			// as every other check; a foreign host through the safe API.
			$response = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) === $own_host
				? $this->probe_get( $url, $args )
				: wp_safe_remote_get( $url, $args );

			if ( is_wp_error( $response ) ) {
				return $result;
			}

			$status = (int) wp_remote_retrieve_response_code( $response );

			if ( $status < 300 || $status >= 400 ) {
				break;
			}

			$location = $this->header_string( wp_remote_retrieve_header( $response, 'location' ) );

			if ( '' === $location || 3 === $hop ) {
				// A redirect to nowhere, or a loop: nothing can be concluded.
				return $result;
			}

			$url = WP_Http::make_absolute_url( $location, $url );

			if ( ! preg_match( '#^https?://#i', $url ) ) {
				return $result;
			}
		}

		$result['url'] = $url;
		$status        = (int) wp_remote_retrieve_response_code( $response );

		if ( 404 === $status || 410 === $status ) {
			$result['state'] = 'missing';
			return $result;
		}

		if ( 200 !== $status ) {
			// 401, 403, 429, 5xx, ...: blocked or broken, not "no file".
			return $result;
		}

		$type   = strtolower( $this->header_string( wp_remote_retrieve_header( $response, 'content-type' ) ) );
		$body   = (string) wp_remote_retrieve_body( $response );
		$parsed = self::parse_security_txt( $body );
		$plain  = 0 === strpos( trim( $type ), 'text/plain' );

		if ( empty( $parsed['contact'] ) ) {
			if ( $plain && '' !== trim( $body ) ) {
				$result['state']   = 'invalid';
				$result['problem'] = __( 'A text file is served at this address, but it has no Contact line, so it is not a valid security.txt. Add a line such as "Contact: mailto:security@yourdomain".', 'technical-site-auditor' );
				return $result;
			}

			// An HTML page (a "soft 404") or an empty answer: no file.
			$result['state'] = 'missing';
			return $result;
		}

		if ( ! $plain ) {
			$result['state']   = 'invalid';
			$result['problem'] = sprintf(
				/* translators: %s: Content-Type header value. */
				__( 'A security.txt is served at this address, but with the content type "%s". RFC 9116 requires text/plain; set the type for this file in the server configuration.', 'technical-site-auditor' ),
				'' !== $type ? $type : __( 'none', 'technical-site-auditor' )
			);
			return $result;
		}

		$result['state']   = 'valid';
		$result['expires'] = $parsed['expires'];

		return $result;
	}

	/**
	 * Read the fields of a security.txt body.
	 *
	 * Pure. Field names are case-insensitive; comments, blank lines and an
	 * OpenPGP cleartext-signature wrapper are ignored. HTML is not a
	 * security.txt: a body that starts like an HTML document has no fields.
	 *
	 * @param string $body Response body.
	 * @return array array( 'contact' => string[], 'expires' => int|null,
	 *               'expires_raw' => string ).
	 */
	public static function parse_security_txt( $body ) {
		$result = array(
			'contact'     => array(),
			'expires'     => null,
			'expires_raw' => '',
		);

		$body = (string) $body;

		// UTF-8 byte order mark.
		if ( "\xEF\xBB\xBF" === substr( $body, 0, 3 ) ) {
			$body = substr( $body, 3 );
		}

		if ( preg_match( '/^\s*<(?:!doctype|html|head|body|\?xml)\b/i', $body ) ) {
			return $result;
		}

		foreach ( preg_split( '/\r\n|\r|\n/', $body ) as $line ) {
			$line = trim( $line );

			if ( '' === $line || '#' === $line[0] ) {
				continue;
			}

			if ( ! preg_match( '/^([A-Za-z][A-Za-z0-9-]*):\s*(\S.*)$/', $line, $m ) ) {
				continue;
			}

			$name  = strtolower( $m[1] );
			$value = trim( $m[2] );

			if ( 'contact' === $name ) {
				// A contact is a URI: mailto:, https:// or tel:.
				if ( preg_match( '/^(?:mailto:[^\s@]+@[^\s@]+|https?:\/\/\S+|tel:\S+)$/i', $value ) ) {
					$result['contact'][] = $value;
				}
			} elseif ( 'expires' === $name && '' === $result['expires_raw'] ) {
				$result['expires_raw'] = $value;

				// RFC 3339 date-time only; anything else is left unjudged.
				if ( preg_match( '/^\d{4}-\d{2}-\d{2}[Tt]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:[Zz]|[+-]\d{2}:\d{2})$/', $value ) ) {
					$time = strtotime( $value );

					if ( false !== $time ) {
						$result['expires'] = (int) $time;
					}
				}
			}
		}

		return $result;
	}

	/**
	 * Absolute path of the directory home_url() maps to.
	 *
	 * @return string Path with trailing slash, '' when unknown.
	 */
	private function get_home_root() {
		if ( ! function_exists( 'get_home_path' ) && file_exists( ABSPATH . 'wp-admin/includes/file.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! function_exists( 'get_home_path' ) ) {
			return '';
		}

		$path = (string) get_home_path();

		return '' === $path ? '' : trailingslashit( $path );
	}

	/**
	 * Whether a response body matches the content signature of a file kind.
	 *
	 * @param string $kind Kind key.
	 * @param string $body First bytes of the response.
	 * @return bool
	 */
	private function matches_sensitive_signature( $kind, $body ) {
		if ( '' === $body ) {
			return false;
		}

		$is_html = (bool) preg_match( '/<(?:!doctype\s+html|html|head|body)\b/i', substr( $body, 0, 1024 ) );

		switch ( $kind ) {
			case 'env':
				if ( $is_html ) {
					return false;
				}

				$assignments = preg_match_all( '/^\s*(?:export\s+)?[A-Z][A-Z0-9_]*\s*=/m', $body );
				$secret      = preg_match( '/^\s*(?:export\s+)?[A-Z0-9_]*(?:DB_|DATABASE|PASS|SECRET|_KEY|TOKEN|SALT|AUTH)[A-Z0-9_]*\s*=/m', $body );

				return $assignments >= 2 && $secret;

			case 'git_head':
				return ! $is_html && (bool) preg_match( '/^(?:ref:\s*refs\/|[0-9a-f]{40}\s*$)/', ltrim( $body ) );

			case 'git_config':
				return ! $is_html && false !== strpos( $body, '[core]' ) && false !== stripos( $body, 'repositoryformatversion' );

			case 'wp_config':
				return (bool) preg_match( '/define\s*\(\s*[\'"](?:DB_NAME|DB_USER|DB_PASSWORD|DB_HOST|AUTH_KEY)[\'"]/', $body );

			case 'phpinfo':
				return (bool) preg_match( '/<title>\s*PHP\s+\d[^<]*phpinfo\(\)\s*<\/title>/i', $body )
					|| ( false !== strpos( $body, 'phpinfo()' ) && false !== strpos( $body, 'PHP Version' ) );

			case 'adminer':
				return (bool) preg_match( '/<title>[^<]*Adminer[^<]*<\/title>/i', $body ) || false !== stripos( $body, 'adminer.org' );

			case 'sql':
				return ! $is_html && (bool) preg_match( '/(?:^|\n)\s*(?:CREATE TABLE|INSERT INTO|DROP TABLE IF EXISTS|LOCK TABLES)\b|--\s*(?:MySQL|MariaDB) dump|--\s*phpMyAdmin SQL Dump/i', $body );

			case 'sql_gz':
				return "\x1f\x8b" === substr( $body, 0, 2 );
		}

		return false;
	}

	/**
	 * Human-readable label for a sensitive file kind.
	 *
	 * @param string $kind Kind key.
	 * @return string
	 */
	private function sensitive_kind_label( $kind ) {
		$labels = array(
			'env'        => __( 'Environment file with credentials', 'technical-site-auditor' ),
			'git_head'   => __( 'Git repository metadata', 'technical-site-auditor' ),
			'git_config' => __( 'Git repository configuration', 'technical-site-auditor' ),
			'wp_config'  => __( 'wp-config.php backup with database credentials', 'technical-site-auditor' ),
			'phpinfo'    => __( 'phpinfo() page', 'technical-site-auditor' ),
			'adminer'    => __( 'Adminer database tool', 'technical-site-auditor' ),
			'sql'        => __( 'Database dump', 'technical-site-auditor' ),
			'sql_gz'     => __( 'Compressed database dump', 'technical-site-auditor' ),
		);

		return isset( $labels[ $kind ] ) ? $labels[ $kind ] : $kind;
	}

	/**
	 * Debug log reachable over HTTP.
	 *
	 * Probes the default wp-content/debug.log and, when WP_DEBUG_LOG is a
	 * custom path inside the web root, that file too. A probe is only made
	 * when the file exists on disk, and a 200 only counts when the body looks
	 * like a log (soft-404 pages answer 200 with HTML).
	 *
	 * @param array  $context     Site-wide context.
	 * @param string $server_kind Result of server_kind().
	 * @return array Issues found.
	 */
	private function check_debug_log( $context, $server_kind ) {
		$candidates = array();

		$default_path = trailingslashit( WP_CONTENT_DIR ) . 'debug.log';

		if ( @file_exists( $default_path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$candidates[ content_url( '/debug.log' ) ] = $default_path;
		}

		if ( defined( 'WP_DEBUG_LOG' ) && is_string( WP_DEBUG_LOG ) && '' !== WP_DEBUG_LOG ) {
			$custom = wp_normalize_path( WP_DEBUG_LOG );
			$roots  = array( wp_normalize_path( trailingslashit( ABSPATH ) ) => trailingslashit( site_url( '/' ) ) );

			$home_root = $this->get_home_root();

			if ( '' !== $home_root ) {
				$roots[ wp_normalize_path( $home_root ) ] = trailingslashit( home_url( '/' ) );
			}

			foreach ( $roots as $root => $base_url ) {
				if ( 0 === strpos( $custom, $root ) && @file_exists( $custom ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$relative = ltrim( substr( $custom, strlen( $root ) ), '/' );
					$candidates[ $base_url . implode( '/', array_map( 'rawurlencode', explode( '/', $relative ) ) ) ] = $custom;
					break;
				}
			}
		}

		foreach ( $candidates as $url => $path ) {
			if ( $this->past_deadline( $context ) ) {
				break;
			}

			$response = $this->probe_get( $url, array( 'limit_response_size' => 2048 ) );

			if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				continue;
			}

			$content_type = $this->response_header( $response, 'content-type' );
			$log_body     = (string) wp_remote_retrieve_body( $response );

			if ( '' === $log_body || preg_match( '/<(?:!doctype\s+html|html|body)\b/i', $log_body ) ) {
				continue;
			}

			$looks_like_log = 0 === stripos( $content_type, 'text/plain' ) ||
				preg_match( '/^\[\d{2}-[A-Za-z]{3}-\d{4}/m', $log_body ) ||
				preg_match( '/PHP (?:Notice|Warning|Deprecated|Fatal error|Parse error)/', $log_body );

			if ( ! $looks_like_log ) {
				continue;
			}

			$details = array_merge(
				array(
					'file_url'   => $url,
					'dedupe_key' => $url,
				),
				$this->htaccess_only_overrides( $server_kind )
			);

			return array( $this->issue( 'debug_log_public', home_url(), $details ) );
		}

		return array();
	}

	/**
	 * http:// and www / non-www variants that serve the site instead of
	 * redirecting.
	 *
	 * Each variant is requested without following redirects. It is reported
	 * when it answers 200 with this site's content (the body references the
	 * canonical home URL - so a hosting default page on a wildcard DNS name
	 * is not mistaken for a duplicate), or when it redirects somewhere other
	 * than the canonical host. Whether an http->https redirect is permanent
	 * (301 vs 302) is the redirects checker's business, not this one's.
	 *
	 * @param array      $context    Site-wide context.
	 * @param bool       $is_https   Site served over HTTPS.
	 * @param bool       $is_local   Local / development environment.
	 * @param array|null $http_probe Receives the plain-HTTP probe (headers) for the HSTS check.
	 * @return array Issues found.
	 */
	private function check_https_redirects( $context, $is_https, $is_local, &$http_probe ) {
		$issues = array();

		if ( $is_local ) {
			return $issues;
		}

		$home  = home_url( '/' );
		$parts = wp_parse_url( $home );

		if ( empty( $parts['host'] ) || $this->is_local_host( $parts['host'] ) ) {
			return $issues;
		}

		$host   = strtolower( $parts['host'] );
		$scheme = $is_https ? 'https' : ( isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : 'http' );
		$path   = isset( $parts['path'] ) ? $parts['path'] : '/';
		$port   = isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';

		$variants = array();

		if ( $is_https && '' === $port ) {
			$variants['http'] = 'http://' . $host . $path;
		}

		$alt_host = 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host;

		if ( false !== strpos( $alt_host, '.' ) && $this->host_resolves( $alt_host ) ) {
			$variants['host'] = $scheme . '://' . $alt_host . $port . $path;
		}

		foreach ( $variants as $variant => $variant_url ) {
			if ( $this->past_deadline( $context ) ) {
				break;
			}

			$location = '';
			$response = $this->probe_get( $variant_url, array( 'limit_response_size' => 65536 ) );

			if ( is_wp_error( $response ) ) {
				// Port 80 closed or the host not served at all: no duplicate.
				continue;
			}

			$status = (int) wp_remote_retrieve_response_code( $response );

			if ( 'http' === $variant ) {
				$http_probe = array(
					'status'  => $status,
					'headers' => $this->normalize_headers( wp_remote_retrieve_headers( $response ) ),
				);
			}

			$problem     = '';
			$client_side = false;

			if ( $status >= 200 && $status < 300 ) {
				$body = (string) wp_remote_retrieve_body( $response );

				// Only this site's own pages contain links to its home URL.
				if ( false !== stripos( $body, '//' . $host ) ) {
					$problem = 'serves_content';

					// A page that sends the visitor on with a meta refresh or
					// a script does redirect browsers, but not with a status
					// code: search engines and tools see a 200. Still worth
					// fixing, but it is not the open door a missing redirect is.
					$client_side = self::has_client_side_redirect( $body, $host );
				}
			} elseif ( $status >= 300 && $status < 400 ) {
				$location = $this->response_header( $response, 'location' );
				$location = trim( (string) strtok( $location, ',' ) );
				$target   = wp_parse_url( $location );

				if ( is_array( $target ) && ! empty( $target['host'] ) ) {
					$target_host   = strtolower( $target['host'] );
					$target_scheme = isset( $target['scheme'] ) ? strtolower( $target['scheme'] ) : $scheme;

					if ( $target_host !== $host || ( $is_https && 'https' !== $target_scheme ) ) {
						$problem = 'wrong_target';
					}
				}
			}

			if ( '' === $problem ) {
				continue;
			}

			$details = array(
				'variant'    => 'http' === $variant ? __( 'http:// version of the site', 'technical-site-auditor' ) : __( 'www / non-www variant of the domain', 'technical-site-auditor' ),
				'tested_url' => $variant_url,
				'status'     => $status,
				'expected'   => $home,
				'dedupe_key' => $variant,
			);

			if ( 'wrong_target' === $problem ) {
				$details['redirects_to'] = $location;
			}

			if ( 'serves_content' === $problem && ! empty( $client_side ) ) {
				$details['severity'] = 'notice';
				$details['note']     = __( 'The page redirects with a meta refresh or JavaScript instead of a 301. Browsers follow it, but search engines and link checkers see a normal page; replace it with a server redirect.', 'technical-site-auditor' );
			}

			$issues[] = $this->issue( 'https_redirect_missing', home_url(), $details );
		}

		return $issues;
	}

	/**
	 * Whether a hostname resolves in DNS (A or AAAA).
	 *
	 * @param string $host Hostname.
	 * @return bool
	 */
	private function host_resolves( $host ) {
		if ( function_exists( 'checkdnsrr' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return @checkdnsrr( $host . '.', 'A' ) || @checkdnsrr( $host . '.', 'AAAA' );
		}

		return gethostbyname( $host ) !== $host;
	}

	/**
	 * POST system.listMethods to xmlrpc.php.
	 *
	 * A GET answers 405 even when XML-RPC is switched off by filter, so the
	 * method list is the only honest signal: it shows whether authenticated
	 * methods (and pingback.ping) are registered. Nothing logs in - a failed
	 * login probe could trip the site's own lockout rules.
	 *
	 * @param array $context Site-wide context.
	 * @return array|null {
	 *     @type bool  $reachable True when xmlrpc.php answered with a method list.
	 *     @type array $methods   Method names.
	 * } Null when the probe could not be made or failed at network level.
	 */
	private function probe_xmlrpc( $context ) {
		if ( $this->past_deadline( $context ) ) {
			return null;
		}

		$response = wp_remote_post(
			site_url( '/xmlrpc.php' ),
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'sslverify'           => false,
				'limit_response_size' => 65536,
				'headers'             => array( 'Content-Type' => 'text/xml' ),
				'body'                => '<?xml version="1.0"?><methodCall><methodName>system.listMethods</methodName><params></params></methodCall>',
			)
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = (string) wp_remote_retrieve_body( $response );

		if ( 200 !== $status || false === stripos( $body, '<methodResponse' ) || false !== stripos( $body, '<fault>' ) ) {
			// Blocked (403/404), disabled, or not an XML-RPC answer.
			return array(
				'reachable' => false,
				'methods'   => array(),
				'status'    => $status,
			);
		}

		preg_match_all( '#<string>\s*([A-Za-z0-9_.]+)\s*</string>#', $body, $m );

		return array(
			'reachable' => true,
			'methods'   => array_values( array_unique( $m[1] ) ),
			'status'    => $status,
		);
	}

	/**
	 * XML-RPC with login methods available.
	 *
	 * @param array|null $xmlrpc Result of probe_xmlrpc().
	 * @return array Issues found.
	 */
	private function check_xmlrpc( $xmlrpc ) {
		if ( ! is_array( $xmlrpc ) || empty( $xmlrpc['reachable'] ) ) {
			return array();
		}

		$auth_methods = array( 'wp.getUsersBlogs', 'wp.getOptions', 'metaWeblog.getUsersBlogs', 'blogger.getUsersBlogs', 'wp.getPosts' );

		if ( ! array_intersect( $auth_methods, $xmlrpc['methods'] ) ) {
			// Every authenticated method was removed (xmlrpc_methods filter).
			return array();
		}

		// The xmlrpc_enabled filter turns every authenticated method into a
		// "XML-RPC services are disabled" fault while the list stays intact.
		// Security plugins (and this plugin's fix) add it unconditionally.
		if ( ! apply_filters( 'xmlrpc_enabled', true ) ) {
			return array();
		}

		return array(
			$this->issue(
				'xmlrpc_enabled',
				home_url(),
				array(
					'endpoint' => site_url( '/xmlrpc.php' ),
					'multicall' => in_array( 'system.multicall', $xmlrpc['methods'], true ),
				)
			),
		);
	}

	/**
	 * Incoming pingbacks accepted.
	 *
	 * Pingbacks arrive through the pingback.ping XML-RPC method and are
	 * accepted for posts whose ping_status is open. default_ping_status only
	 * governs new posts, so existing open posts are counted as well.
	 *
	 * @param array|null $xmlrpc Result of probe_xmlrpc().
	 * @return array Issues found.
	 */
	private function check_pingbacks( $xmlrpc ) {
		// A known answer without pingback.ping (or no XML-RPC at all) means
		// pingbacks cannot arrive, whatever the settings say.
		if ( is_array( $xmlrpc ) && ( empty( $xmlrpc['reachable'] ) || ! in_array( 'pingback.ping', $xmlrpc['methods'], true ) ) ) {
			return array();
		}

		global $wpdb;

		$default_open = 'open' === get_option( 'default_ping_status' );

		// Capped count: the exact number does not matter beyond "many".
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$open_ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE ping_status = 'open' AND post_status = 'publish' LIMIT 1000" );
		$open_ids = is_array( $open_ids ) ? $open_ids : array();

		if ( ! $default_open && empty( $open_ids ) ) {
			return array();
		}

		// A pings_open filter (e.g. a "disable comments" fix) closes pings on
		// every post even when ping_status says open.
		if ( ! empty( $open_ids ) && function_exists( 'pings_open' ) && ! pings_open( (int) $open_ids[0] ) ) {
			return array();
		}

		$count = count( $open_ids );

		return array(
			$this->issue(
				'pingback_enabled',
				home_url(),
				array(
					'default_for_new_posts' => $default_open ? __( 'open', 'technical-site-auditor' ) : __( 'closed', 'technical-site-auditor' ),
					'published_posts_open'  => $count >= 1000 ? '1000+' : $count,
				)
			),
		);
	}

	/**
	 * User enumeration via the REST users endpoint.
	 *
	 * @param array $context Site-wide context.
	 * @return array Issues found.
	 */
	private function check_rest_user_enum( $context ) {
		if ( $this->past_deadline( $context ) || ! function_exists( 'rest_url' ) ) {
			return array();
		}

		$endpoint = add_query_arg(
			array(
				'per_page' => 5,
				'_fields'  => 'id,slug',
			),
			rest_url( 'wp/v2/users' )
		);

		$response = $this->probe_get( $endpoint, array( 'limit_response_size' => 16384 ) );

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}

		$users = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $users ) || empty( $users ) ) {
			return array();
		}

		$slugs = array();

		foreach ( $users as $user ) {
			if ( is_array( $user ) && isset( $user['slug'] ) && is_string( $user['slug'] ) ) {
				$slugs[] = $user['slug'];
			}
		}

		if ( empty( $slugs ) ) {
			return array();
		}

		return array(
			$this->issue(
				'rest_api_user_enum',
				home_url(),
				array(
					'endpoint'      => rest_url( 'wp/v2/users' ),
					'exposed_slugs' => $slugs,
				)
			),
		);
	}

	/**
	 * Author enumeration via ?author=N.
	 *
	 * Probes the lowest user ID that has published posts (redirect_canonical
	 * only redirects authors with posts, so ?author=1 misses sites where user
	 * 1 never published). Reported when the redirect target or the archive
	 * page itself reveals the user's slug - with any author base, and on
	 * plain permalinks where ?author=N renders the archive directly.
	 *
	 * @param array $context Site-wide context.
	 * @return array Issues found.
	 */
	private function check_author_enumeration( $context ) {
		if ( $this->past_deadline( $context ) || ! function_exists( 'get_users' ) ) {
			return array();
		}

		$users = get_users(
			array(
				'has_published_posts' => true,
				'number'              => 1,
				'orderby'             => 'ID',
				'order'               => 'ASC',
				'fields'              => array( 'ID', 'user_nicename' ),
			)
		);

		if ( empty( $users ) || ! is_object( $users[0] ) || empty( $users[0]->user_nicename ) ) {
			return array();
		}

		$user_id  = (int) $users[0]->ID;
		$nicename = (string) $users[0]->user_nicename;
		$test_url = add_query_arg( 'author', $user_id, home_url( '/' ) );

		$response = $this->probe_get( $test_url, array( 'limit_response_size' => 65536 ) );

		if ( is_wp_error( $response ) ) {
			return array();
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$quoted  = preg_quote( $nicename, '#' );
		$leak    = '';
		$details = array( 'test_url' => $test_url );

		if ( $status >= 300 && $status < 400 ) {
			$location = $this->response_header( $response, 'location' );

			if ( '' !== $location && preg_match( '#[/=]' . $quoted . '(?:/|$|[?&\#])#i', rawurldecode( $location ) ) ) {
				$leak                    = 'redirect';
				$details['redirects_to'] = $location;
			}
		} elseif ( 200 === $status ) {
			$body = (string) wp_remote_retrieve_body( $response );

			// The archive's body class carries "author-{nicename}".
			if ( preg_match( '#<body[^>]*class=["\'][^"\']*\bauthor-' . $quoted . '\b#i', $body ) ) {
				$leak               = 'archive';
				$details['note']    = __( 'The author archive is served directly at ?author=N and its body class contains the user slug.', 'technical-site-auditor' );
			}
		}

		if ( '' === $leak ) {
			return array();
		}

		return array( $this->issue( 'author_enumeration', home_url(), $details ) );
	}

	/**
	 * Directory listing under uploads.
	 *
	 * plugins/ and themes/ ship an index.php ("Silence is golden"), so they
	 * never list. Upload year/month folders have no index file, and that is
	 * where listings actually leak; only folders that exist are probed.
	 *
	 * @param array  $context     Site-wide context.
	 * @param string $server_kind Result of server_kind().
	 * @return array Issues found.
	 */
	private function check_directory_listing( $context, $server_kind ) {
		$uploads = wp_get_upload_dir();

		if ( empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) ) {
			return array();
		}

		$basedir = trailingslashit( $uploads['basedir'] );
		$baseurl = trailingslashit( $uploads['baseurl'] );
		$year    = gmdate( 'Y' );
		$month   = gmdate( 'm' );
		$prev    = (string) ( (int) $year - 1 );

		$relative_dirs = array( $year . '/' . $month . '/', $year . '/', $prev . '/', '' );

		foreach ( $relative_dirs as $relative ) {
			if ( $this->past_deadline( $context ) ) {
				break;
			}

			if ( ! is_dir( $basedir . $relative ) || file_exists( $basedir . $relative . 'index.php' ) || file_exists( $basedir . $relative . 'index.html' ) ) {
				continue;
			}

			$dir_url  = $baseurl . $relative;
			$response = $this->probe_get( $dir_url, array( 'limit_response_size' => 16384 ) );

			if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				continue;
			}

			$body = (string) wp_remote_retrieve_body( $response );

			$is_listing = preg_match( '#<title>\s*Index of\s*/#i', $body ) ||
				preg_match( '#<h1>\s*Index of\s*/#i', $body ) ||
				false !== strpos( $body, '[To Parent Directory]' );

			if ( ! $is_listing ) {
				continue;
			}

			$details = array_merge(
				array( 'directory' => $dir_url ),
				$this->htaccess_only_overrides( $server_kind )
			);

			return array( $this->issue( 'directory_listing', home_url(), $details ) );
		}

		return array();
	}

	/**
	 * readme.html reachable.
	 *
	 * @param array $context Site-wide context.
	 * @return array Issues found.
	 */
	private function check_readme( $context ) {
		if ( $this->past_deadline( $context ) ) {
			return array();
		}

		// No file, nothing to expose: a catch-all 200 page would otherwise
		// report a readme the fixer then cannot find.
		if ( ! file_exists( ABSPATH . 'readme.html' ) ) {
			return array();
		}

		$response = $this->probe_get( site_url( '/readme.html' ), array( 'limit_response_size' => 4096 ) );

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}

		// A catch-all 200 page is not the core readme.
		if ( false === stripos( (string) wp_remote_retrieve_body( $response ), 'WordPress' ) ) {
			return array();
		}

		$details = array( 'file_url' => site_url( '/readme.html' ) );
		$path    = ABSPATH . 'readme.html';

		// The fix deletes the file; it cannot when PHP may not write it.
		if ( file_exists( $path ) && ! wp_is_writable( $path ) ) {
			$details['fix_type'] = 'guided';
			$details['note']     = __( 'readme.html is not writable by PHP, so it has to be deleted over SFTP or blocked in the server configuration.', 'technical-site-auditor' );
		}

		return array( $this->issue( 'readme_exists', home_url(), $details ) );
	}

	/**
	 * wp-admin/install.php reachable.
	 *
	 * On an installed site install.php answers 200 with "Already Installed".
	 * That is not a vulnerability by itself, so this is a notice: the script
	 * is a needless public entry point. A response is only counted when it is
	 * the WordPress installer page (its stylesheet / wp-core-ui markup), not a
	 * WAF or hosting page that happens to answer 200.
	 *
	 * @param array  $context     Site-wide context.
	 * @param string $server_kind Result of server_kind().
	 * @return array Issues found.
	 */
	private function check_install_php( $context, $server_kind ) {
		if ( $this->past_deadline( $context ) ) {
			return array();
		}

		$install_url = admin_url( 'install.php' );
		$response    = $this->probe_get( $install_url, array( 'limit_response_size' => 8192 ) );

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}

		$body = (string) wp_remote_retrieve_body( $response );

		if ( ! preg_match( '/wp-core-ui|css\/install(?:\.min)?\.css|install\.php\?step=/i', $body ) ) {
			return array();
		}

		$details = array_merge(
			array( 'file_url' => $install_url ),
			$this->htaccess_only_overrides( $server_kind )
		);

		return array( $this->issue( 'install_php_accessible', home_url(), $details ) );
	}

	/**
	 * Check whether PHP execution appears to be blocked in the uploads dir.
	 *
	 * Static check of protective rules only (no live exploit test): on Apache
	 * (or LiteSpeed) it looks for an .htaccess in uploads containing a
	 * PHP-handler denial. On nginx, .htaccess is ineffective and the server
	 * config cannot be inspected, so a guided notice is emitted. Other or
	 * unknown servers are skipped rather than guessed.
	 *
	 * @param string $server_kind Result of server_kind().
	 * @return array Issues found.
	 */
	private function check_uploads_php_execution( $server_kind ) {
		$issues = array();

		if ( 'apache' === $server_kind ) {
			$uploads = wp_get_upload_dir();
			$basedir = ! empty( $uploads['basedir'] ) ? $uploads['basedir'] : '';

			if ( empty( $basedir ) || ! is_dir( $basedir ) ) {
				return $issues;
			}

			$protected = $this->htaccess_blocks_php( $this->read_htaccess( trailingslashit( $basedir ) . '.htaccess' ) );

			if ( ! $protected ) {
				// The site's root .htaccess can also block PHP under uploads
				// with a rewrite rule, so check there before reporting.
				$protected = $this->root_htaccess_blocks_uploads_php();
			}

			if ( ! $protected ) {
				$issues[] = $this->issue(
					'uploads_php_execution',
					home_url(),
					array(
						'server'        => 'Apache/LiteSpeed',
						'htaccess_path' => 'wp-content/uploads/.htaccess',
						'note'          => __( 'Static check of .htaccess rules only: no rule disabling the PHP handler for the uploads directory was found. Protection configured at server level (vhost, <Directory> block, security module) is invisible to this check.', 'technical-site-auditor' ),
					)
				);
			}
		} elseif ( 'nginx' === $server_kind ) {
			// nginx ignores .htaccess and its configuration cannot be read
			// from PHP: a guided notice instead of an auto-fixable warning.
			$issues[] = $this->issue(
				'uploads_php_execution',
				home_url(),
				array(
					'server'   => 'nginx',
					'note'     => __( 'nginx detected: .htaccess rules have no effect and the server configuration cannot be inspected from PHP. Confirm that a location block denies PHP execution under /wp-content/uploads/ in your nginx config.', 'technical-site-auditor' ),
					'severity' => 'notice',
					'fix_type' => 'guided',
				)
			);
		}

		return $issues;
	}

	/**
	 * Read an .htaccess file with comments stripped.
	 *
	 * @param string $path Absolute path.
	 * @return string File contents without comment lines ('' when unreadable).
	 */
	private function read_htaccess( $path ) {
		if ( ! is_readable( $path ) ) {
			return '';
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.NoSilencedErrors.Discouraged
		$contents = @file_get_contents( $path );

		if ( ! is_string( $contents ) || '' === $contents ) {
			return '';
		}

		// Drop comment lines so commented-out rules never count as protection.
		return (string) preg_replace( '/^[ \t]*#.*$/m', '', $contents );
	}

	/**
	 * Whether .htaccess content disables the PHP handler.
	 *
	 * Deliberately narrow, because a false "protected" verdict silences the
	 * whole check. Recognised as protection:
	 *
	 * - php_flag / php_admin_flag / php_value engine off (mod_php only, but an
	 *   explicit and unambiguous statement of intent),
	 * - RemoveHandler / RemoveType applied to a .php extension,
	 * - a <Files> / <FilesMatch> block whose pattern targets PHP files and
	 *   whose body denies access, removes the handler or forces a plain type.
	 *
	 * Notably NOT protection: "RewriteEngine off" (matched by the previous
	 * unanchored /engine\s+off/ pattern), or any rule that merely mentions
	 * "php" somewhere - CDN and cache plugins write both routinely.
	 *
	 * @param string $contents .htaccess contents (comments stripped).
	 * @return bool True when PHP execution is denied by these rules.
	 */
	private function htaccess_blocks_php( $contents ) {
		if ( ! is_string( $contents ) || '' === trim( $contents ) ) {
			return false;
		}

		// Comment lines never protect anything (idempotent - read_htaccess()
		// already strips them).
		$contents = (string) preg_replace( '/^[ \t]*#.*$/m', '', $contents );

		// php_flag engine off / php_admin_flag engine off / php_value engine 0.
		if ( preg_match( '/(^|\s)php_(?:admin_)?(?:flag|value)\s+engine\s+(?:off|0|false)\b/im', $contents ) ) {
			return true;
		}

		// Explicit handler removal for PHP files.
		if ( preg_match( '/(^|\s)(?:RemoveHandler|RemoveType)\s+[^\r\n]*\.?php\b/im', $contents ) ) {
			return true;
		}

		// <Files "*.php"> / <FilesMatch "\.php$"> blocks that deny PHP.
		if ( preg_match_all( '#<Files(Match)?\s+([^>]*)>(.*?)</Files(?:Match)?\s*>#is', $contents, $blocks, PREG_SET_ORDER ) ) {
			foreach ( $blocks as $block ) {
				$pattern = isset( $block[2] ) ? $block[2] : '';
				$body    = isset( $block[3] ) ? $block[3] : '';

				// The block must target PHP files. Both a plain extension list
				// ("\.php$") and a grouped one ("\.ph(p[0-9]?|tml|ar)$") count.
				if ( ! preg_match( '/ph(?:p[0-9]?|tml|ar|ps|t)\b|ph\s*[\(\[\|]/i', $pattern ) ) {
					continue;
				}

				$denies = preg_match(
					'/(^|\s)(?:Require\s+all\s+denied|Deny\s+from\s+all|SetHandler\s+none|ForceType\s+text\/plain|php_(?:admin_)?(?:flag|value)\s+engine\s+(?:off|0|false)|RemoveHandler|RemoveType)/im',
					$body
				);

				if ( $denies ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Whether the site's root .htaccess forbids PHP requests under uploads.
	 *
	 * Matches the common "RewriteRule ^wp-content/uploads/.*\.php$ - [F]"
	 * hardening rule, which protects uploads without a file in the uploads
	 * directory itself.
	 *
	 * @return bool True when such a rule is present.
	 */
	private function root_htaccess_blocks_uploads_php() {
		$root = defined( 'ABSPATH' ) ? ABSPATH : '';

		if ( '' === $root ) {
			return false;
		}

		$contents = $this->read_htaccess( trailingslashit( $root ) . '.htaccess' );

		if ( '' === $contents ) {
			return false;
		}

		// A rewrite rule matching .php under uploads and returning Forbidden/Gone.
		if ( preg_match( '#RewriteRule[^\r\n]*uploads[^\r\n]*\.php[^\r\n]*\[[^\]\r\n]*\b(?:F|G)\b#i', $contents ) ) {
			return true;
		}

		// <Files>/<FilesMatch> denial in the root file also covers subdirectories
		// only when scoped to uploads via a Directory-style path pattern.
		if ( preg_match( '#<FilesMatch\s+[^>]*uploads[^>]*ph(?:p[0-9]?|tml)[^>]*>#i', $contents ) ) {
			return true;
		}

		return false;
	}
}
