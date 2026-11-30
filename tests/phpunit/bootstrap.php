<?php
/**
 * PHPUnit bootstrap: loads the local YOURLS install (config, database, active plugins) and the plugin.
 *
 * Most tests only exercise pure functions (classifier, metrics, API response builder, i18n). Tests that need YOURLS
 * (filters, report, API action) read from the real database and never write to it.
 *
 * YOURLS root: env YOURLS_DIR, else five levels up (tests/phpunit → plugin → plugins → user → YOURLS).
 */

define( 'YOURLS_ADMIN', true ); // load YOURLS like an admin page, i.e. without front-end redirects

$stats_yourls_dir = rtrim( getenv( 'YOURLS_DIR' ) ?: dirname( __DIR__, 5 ), '/' );
require_once $stats_yourls_dir . '/includes/load-yourls.php';

// YOURLS already loaded the plugin if it is active; otherwise load it here
if ( ! class_exists( 'StatsPlugin' ) ) {
    require dirname( __DIR__, 2 ) . '/plugin.php';
}
