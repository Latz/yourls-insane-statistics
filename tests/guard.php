<?php
/**
 * Prüft den Schutz öffentlicher Installationen mit der echten YOURLS-Umgebung.
 *
 * Aufruf (das Plugin muss in user/plugins/ einer YOURLS-Installation liegen):
 *   php tests/guard.php
 *
 * Simuliert per Filter 'is_private' eine öffentliche Installation, einen API-Aufruf und einen Versuch, die Einstellungen
 * zu ändern. Erwartet: API-Aktion "analytics" antwortet 403 ohne Daten, Seite verweigert, nichts gespeichert,
 * keine Diagrammdaten ausgegeben.
 */

require dirname( __DIR__, 4 ) . '/includes/load-yourls.php';
require_once dirname( __DIR__ ) . '/plugin.php';

yourls_add_filter( 'is_private', static fn() => false );

// API-Aktion: muss ohne Berechnung mit 403 antworten.
$api    = StatsApi::api_action();
$api_ok = ( $api['errorCode'] ?? '' ) === '403' && ! isset( $api['analytics'] );

$before         = yourls_get_option( 'stats_bot_patterns' );
$_POST          = [ 'stats_settings' => '1', 'bot_patterns' => "guardtest\n", 'nonce' => 'x' ];
$_COOKIE['ystats_lang'] = 'en';

ob_start();

// yourls_die() beendet das Skript; geprüft wird deshalb beim Beenden.
register_shutdown_function( static function () use ( $before, $api_ok ): void {
    $out = (string) ob_get_clean();
    $ok  = $api_ok
        && str_contains( $out, 'only available on private installs' )
        && ! str_contains( $out, 'ystats-data' )
        && yourls_get_option( 'stats_bot_patterns' ) === $before;
    echo $ok ? "OK\n" : "FAIL\n" . substr( strip_tags( $out ), 0, 300 ) . "\n";
    exit( $ok ? 0 : 1 );
} );

StatsPlugin::render();

// Nur erreichbar, wenn der Schutz nicht greift.
ob_end_clean();
echo "FAIL: render() lief auf einer öffentlichen Installation weiter\n";
exit( 1 );
