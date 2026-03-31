<?php
/**
 * Optimize view.
 *
 * Simple, unified view for all optimizations.
 * No tabs, no confusion - just one clear interface.
 *
 * @package WTSA
 * @since 2.1.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Load the unified optimizer view.
include WTSA_PLUGIN_DIR . 'admin/views/optimize-unified.php';
