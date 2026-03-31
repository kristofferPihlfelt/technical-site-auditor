<?php
/**
 * Optimize - Fixes tab partial.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Set partial flag to hide outer wrapper.
$is_partial = true;

// Include the full fixes view.
include WTSA_PLUGIN_DIR . 'admin/views/fixes.php';
