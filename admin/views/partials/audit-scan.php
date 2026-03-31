<?php
/**
 * Audit - Scan tab partial.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Set partial flag to hide outer wrapper.
$is_partial = true;

// Include the full scan view.
include WTSA_PLUGIN_DIR . 'admin/views/scan.php';
