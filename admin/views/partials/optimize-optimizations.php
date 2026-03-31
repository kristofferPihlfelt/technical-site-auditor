<?php
/**
 * Optimize - Optimizations tab partial.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Set partial flag to hide outer wrapper.
$is_partial = true;

// Include the full optimizations view.
include WTSA_PLUGIN_DIR . 'admin/views/optimizations.php';
