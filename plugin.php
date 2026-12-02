<?php
/**
 * Plugin Name: Insane statistics
 * Plugin URI: https://github.com/Latz/yourls-insane-statistics
 * Description: Analytics dashboard for the click log: key figures with trends, time series, world map, year calendar, heatmaps, link performance, referrers, devices, Fediverse reach. German and English.
 * Version: 1.0
 * Author: Latz
 * Author URI: https://github.com/Latz
 * License: MIT
 */

/*
 * Aufbau
 *   plugin.php              Hooks, Filter aus der Anfrage lesen, Daten laden, Einstellungen speichern
 *   includes/Classifier.php Bot-/Referrer-/User-Agent-Klassifizierung (rein, ohne YOURLS)
 *   includes/Metrics.php    Kennzahlen aus Link- und Klick-Arrays (rein, ohne YOURLS)
 *   includes/I18n.php       Deutsch/Englisch, Sprache aus Accept-Language des Browsers (Fallback Englisch)
 *   includes/View.php       HTML-Gerüst, KPI-Karten, Tabellen, Diagrammdaten als JSON
 *   assets/stats.js|css     ECharts-Diagramme, Light/Dark-Umschalter, Layout
 *   assets/vendor/          echarts 6.1.0 (Apache-2.0), basecoat-css 1.3.0 CDN-Build + basecoat/combobox JS (MIT) – lokal, keine Dritt-Anfragen
 *                           world.json: Natural Earth 1:110m (Public Domain) via world-atlas 2.0.2 (ISC), Ländercodes/-namen aus
 *                           i18n-iso-countries 7.14.0 (MIT); Länder an der Datumsgrenze (±180°) aufgeteilt, Antarktis entfernt
 *   tools/build-world.cjs   erzeugt assets/vendor/world.json neu (Anleitung im Dateikopf)
 *   tests/phpunit/         PHPUnit-Tests (make test); Prüfungen insgesamt: make check
 *   tests/guard.php         Schutz öffentlicher Installationen
 *
 * Erweiterungspunkt Link-Hygiene: YOURLS speichert keinen HTTP-Status der Ziele. Ein Link-Checker-Plugin kann
 * ihn über den Filter 'stats_link_status' liefern: [ keyword => 404 | 410 | 503 | 301 | 'tls' ].
 */

if ( ! defined( 'YOURLS_ABSPATH' ) ) {
    die();
}

require_once __DIR__ . '/includes/I18n.php';
require_once __DIR__ . '/includes/Classifier.php';
require_once __DIR__ . '/includes/Metrics.php';
require_once __DIR__ . '/includes/View.php';
require_once __DIR__ . '/includes/Api.php';

yourls_add_action( 'plugins_loaded', [ 'StatsPlugin', 'register_page' ] );
// "load-<slug>" feuert vor yourls_html_head(): eigene Seite statt YOURLS-Admin-Layout (Basecoat-Basisstyles würden es verbiegen).
yourls_add_action( 'load-stats', [ 'StatsPlugin', 'page' ] );
// API-Aktion "analytics": dieselben Kennzahlen als JSON/XML (z. B. für eine Desktop-App); Details in includes/Api.php.
yourls_add_filter( 'api_actions', [ 'StatsApi', 'register_action' ] );

/**
 * Statistik-Seite und gemeinsame Datenaufbereitung (Seite und API).
 */
final class StatsPlugin {


    public const SLUG = 'insane-statistics';

    /**
     * Registriert die Admin-Seite (Menü "Manage Plugins" → "Statistik").
     *
     * @return void
     */
    public static function register_page(): void {
        yourls_register_plugin_page( self::SLUG, StatsI18n::t( 'Insane statistics' ), [ 'StatsPlugin', 'page' ] );
    }

    /**
     * Hook "load-stats": gibt die eigenständige Seite aus und beendet die Anfrage.
     *
     * Die Anmeldung hat admin/plugins.php vorher per yourls_maybe_require_auth() geprüft.
     *
     * @return never
     */
    public static function page(): never {
        // Sprache hängt vom Browser ab: Caches/Proxys dürfen die Seite nicht sprachübergreifend wiederverwenden.
        header( 'Vary: Accept-Language, Cookie' );
        header( 'Content-Language: ' . StatsI18n::lang() );
        self::render();
        exit;
    }

    /**
     * Verweigert die Seite auf öffentlichen Installationen und beendet die Anfrage.
     *
     * Auf einer öffentlichen Installation (YOURLS_PRIVATE = false, oder per Filter 'is_private') verlangt der
     * Admin-Bereich keine Anmeldung: Jeder könnte Link- und Klickdaten sehen und die Einstellungen ändern.
     * Gleiches Vorgehen wie bei api-click-log. yourls_is_private() berücksichtigt auch den Filter 'is_private'.
     *
     * @return void Kehrt nur auf privaten Installationen zurück.
     */
    private static function require_private(): void {
        if ( yourls_is_private() ) {
            return;
        }
        yourls_die(
            StatsI18n::t( 'Die Statistikseite ist nur auf privaten Installationen verfügbar (<code>YOURLS_PRIVATE</code> = <code>true</code>). Auf einer öffentlichen Installation könnte jeder die Link- und Klickdaten sehen und die Einstellungen ändern.' ),
            StatsI18n::t( 'Nicht verfügbar' ),
            403
        );
    }

    /**
     * Einstellungen speichern, Filter lesen, rechnen, Seite ausgeben.
     *
     * Die Prüfung steht ganz vorn, damit auch das Speichern der Einstellungen (POST) abgedeckt ist.
     *
     * @return void
     */
    public static function render(): void {
        self::require_private();
        $notice = '';
        if ( isset( $_POST['stats_settings'] ) ) {
            yourls_verify_nonce( 'stats_settings' );
            yourls_update_option( 'stats_bot_patterns', self::lines( (string) ( $_POST['bot_patterns'] ?? '' ) ) );
            yourls_update_option( 'stats_own_hosts', self::lines( (string) ( $_POST['own_hosts'] ?? '' ) ) );
            yourls_update_option( 'stats_exclude_ips', self::lines( (string) ( $_POST['exclude_ips'] ?? '' ) ) );
            $notice = StatsI18n::t( 'Einstellungen gespeichert.' );
        }

        $report = self::report( $_GET );
        $links  = $report['links'];

        $all_domains = array_unique( array_map( static fn( $l ) => StatsClassifier::host( $l['url'] ), $links ) );
        sort( $all_domains );

        StatsView::render(
            $report['result'],
            $report['filters'],
            [
                'domains'     => array_filter( $all_domains ),
                'links'       => array_column( $links, null, 'keyword' ),
                'bots'        => $report['bots'],
                'own_hosts'   => $report['own_hosts'],
                'exclude_ips' => self::exclude_ips(),
                'status'      => (array) yourls_apply_filter( 'stats_link_status', [] ),
                'assets'      => yourls_plugin_url( __DIR__ ) . '/assets',
                'version'     => (string) max( filemtime( __DIR__ . '/assets/stats.js' ), filemtime( __DIR__ . '/assets/stats.css' ) ),
                'notice'      => $notice,
            ]
        );
    }

    /**
     * Lädt die Daten und berechnet alle Kennzahlen für eine Filter-Anfrage (gemeinsam für Seite und API).
     *
     * @param  array<string, mixed> $query     Filterparameter wie bei filters() ($_GET der Seite bzw. von StatsApi aufbereitet).
     * @param  bool                 $lifecycle false lässt die zusätzliche Abfrage für Lebenszyklus/Kalender weg (API ohne diese Abschnitte).
     * @param  int|null             $now       Jetzt (Unix, UTC); Standard: time().
     * @return array{filters:array<string, mixed>, result:array<string, mixed>, links:array<int, array<string, mixed>>, bots:string[], own_hosts:string[]}
     */
    public static function report( array $query, bool $lifecycle = true, ?int $now = null ): array {
        $bots      = self::bot_patterns();
        $own_hosts = self::own_hosts();
        $f         = self::filters( $query, $now ?? time(), yourls_get_time_offset() * 3600 );
        $links     = self::load_links();
        $clicks    = self::load_clicks( self::load_from( $f ) );
        $result    = StatsMetrics::compute( $links, $clicks, $f, $bots, $own_hosts );
        if ( $lifecycle ) {
            $result['lifecycle'] = StatsMetrics::lifecycle( self::load_lifecycle( $f['offset'] ), $result['link_by_kw'], $f, $bots );
        }
        return [ 'filters' => $f, 'result' => $result, 'links' => $links, 'bots' => $bots, 'own_hosts' => $own_hosts ];
    }

    /**
     * Liest und validiert die Filter aus der Anfrage und berechnet Zeitraum und Vorperiode.
     *
     * Ungültige Werte fallen auf Standardwerte zurück (30 Tage, Human, kein Domain-/Keyword-Filter).
     *
     * @param  array<string, mixed> $q      Anfrageparameter ($_GET).
     * @param  int                  $now    Jetzt (Unix, UTC).
     * @param  int                  $offset Zeitzonen-Offset in Sekunden (YOURLS_HOURS_OFFSET).
     * @return array{range:string, start:string, end:string, from:?int, to:int, prev_from:?int, now:int, offset:int, bots:string, domain:string, keyword:string, ref:string, refhost:string, country:string, device:string, os:string, browser:string}
     *         Zeitraum und Traffic-Filter sowie die Drill-down-Filter aus StatsMetrics::DRILL_FILTERS (leer = nicht gesetzt).
     */
    public static function filters( array $q, int $now, int $offset ): array {
        $str   = static fn( string $k ): string => is_string( $q[ $k ] ?? null ) ? trim( $q[ $k ] ) : '';
        $range = in_array( $str( 'range' ), [ 'today', '7d', '30d', 'all', 'custom' ], true ) ? $str( 'range' ) : '30d';
        $bots  = in_array( $str( 'bots' ), [ 'human', 'bots', 'all' ], true ) ? $str( 'bots' ) : 'human';

        // Lokale Mitternacht als UTC-Zeitstempel.
        $midnight = static fn( int $t ): int => intdiv( $t + $offset, 86400 ) * 86400 - $offset;
        $date     = static function ( string $s ) use ( $offset ): ?int {
            $d = DateTimeImmutable::createFromFormat( '!Y-m-d', $s, new DateTimeZone( 'UTC' ) );
            return $d && $d->format( 'Y-m-d' ) === $s ? $d->getTimestamp() - $offset : null;
        };

        $to                     = $now + 1;
        [ $from, $start, $end ] = match ( $range ) {
            'today' => [ $midnight( $now ), '', '' ],
            '7d'    => [ $now - 7 * 86400, '', '' ],
            '30d'   => [ $now - 30 * 86400, '', '' ],
            'all'   => [ null, '', '' ],
            'custom' => [ $date( $str( 'start' ) ), $str( 'start' ), $str( 'end' ) ],
        };

        if ( $range === 'custom' ) {
            $end_ts = $date( $str( 'end' ) );
            if ( $from === null || $end_ts === null || $end_ts < $from ) {
                // Unvollständiges oder vertauschtes Datum → wie 30 Tage.
                return self::filters( [ 'range' => '30d' ] + $q, $now, $offset );
            }
            $to = $end_ts + 86400;
        }

        // Drill-down-Filter: freie Werte (Länder, Browser …), daher nur begrenzt in der Länge; sie werden nur verglichen, nie ausgeführt.
        $drill = [];
        foreach ( StatsMetrics::DRILL_FILTERS as $key ) {
            $drill[ $key ] = mb_substr( $str( $key ), 0, 100 );
        }

        return [
            'range'     => $range,
            'start'     => $start,
            'end'       => $end,
            'from'      => $from,
            'to'        => $to,
            'prev_from' => $from === null ? null : $from - ( $to - $from ),
            'now'       => $now,
            'offset'    => $offset,
            'bots'      => $bots,
            'domain'    => strtolower( $str( 'domain' ) ),
            'keyword'   => $str( 'keyword' ),
        ] + $drill;
    }

    /**
     * Frühester Zeitpunkt, ab dem Klicks geladen werden müssen (Vorperiode und Burst-Fenster).
     *
     * @param  array<string, mixed> $f Filter.
     * @return int|null null = alles laden.
     */
    public static function load_from( array $f ): ?int {
        return $f['prev_from'] === null ? null : min( $f['prev_from'], $f['now'] - 7 * 86400 );
    }

    /**
     * Alle Links aus der URL-Tabelle.
     *
     * @return array<int, array{keyword:string, url:string, title:string, created:int, clicks:int}>
     */
    private static function load_links(): array {
        $rows = yourls_get_db( 'read-stats_links' )->fetchAll( 'SELECT `keyword`, `url`, `title`, `timestamp`, `clicks` FROM `' . YOURLS_DB_TABLE_URL . '`' );
        return array_map(
            static fn( $r ) => [
                'keyword' => (string) $r['keyword'],
                'url'     => (string) $r['url'],
                'title'   => (string) $r['title'],
                'created' => (int) strtotime( $r['timestamp'] . ' UTC' ),
                'clicks'  => (int) $r['clicks'],
            ],
            $rows
        );
    }

    /**
     * Klick-Log über die gesamte Laufzeit, verdichtet auf Link × User-Agent × Tag
     * (für StatsMetrics::lifecycle(): Lebenszyklus und Jahreskalender).
     *
     * Grenze – ponytail: Zeilen ≈ Links × verschiedene UAs × aktive Tage; bei sehr vielen UAs (Millionen-Logs) eine
     * Bot-Spalte bzw. Voraggregation per Cronjob einführen.
     *
     * @param  int $offset Zeitzonen-Offset in Sekunden (Tagesgrenzen in Ortszeit).
     * @return array<int, array{keyword:string, ua:string, day:string, first:int, last:int, n:int}>
     */
    private static function load_lifecycle( int $offset ): array {
        [ $where, $binds ] = self::ip_exclusion();
        $sql               = 'SELECT `shorturl`, `user_agent`, DATE_FORMAT( DATE_ADD( `click_time`, INTERVAL :off SECOND ), \'%Y-%m-%d\' ) AS `day`,'
            . ' MIN( `click_time` ) AS `first`, MAX( `click_time` ) AS `last`, COUNT(*) AS `n`'
            . ' FROM `' . YOURLS_DB_TABLE_LOG . '`' . ( $where ? " WHERE $where" : '' ) . ' GROUP BY `shorturl`, `user_agent`, `day`';
        return array_map(
            static fn( $r ) => [
                'keyword' => (string) $r['shorturl'],
                'ua'      => (string) $r['user_agent'],
                'day'     => (string) $r['day'],
                'first'   => (int) strtotime( $r['first'] . ' UTC' ),
                'last'    => (int) strtotime( $r['last'] . ' UTC' ),
                'n'       => (int) $r['n'],
            ],
            yourls_get_db( 'read-stats_lifecycle' )->fetchAll( $sql, [ 'off' => $offset ] + $binds )
        );
    }

    /**
     * Klicks aus der Log-Tabelle ab $from.
     *
     * Grenze – ponytail: lädt den Zeitraum komplett in PHP; bei Logs im Millionenbereich (Gesamtzeitraum) auf SQL-Aggregation umstellen.
     *
     * @param  int|null $from Unix-Zeit (UTC) oder null für alle.
     * @return array<int, array{t:int, keyword:string, referrer:string, ua:string, ip:string, country:string}>
     */
    private static function load_clicks( ?int $from ): array {
        $sql                  = 'SELECT `click_time`, `shorturl`, `referrer`, `user_agent`, `ip_address`, `country_code` FROM `' . YOURLS_DB_TABLE_LOG . '`';
        [ $ip_where, $binds ] = self::ip_exclusion();
        $where                = $ip_where ? [ $ip_where ] : [];
        if ( $from !== null ) {
            $where[]       = '`click_time` >= :from';
            $binds['from'] = gmdate( 'Y-m-d H:i:s', $from );
        }
        if ( $where ) {
            $sql .= ' WHERE ' . implode( ' AND ', $where );
        }
        $out = [];
        foreach ( yourls_get_db( 'read-stats_clicks' )->fetchAll( $sql, $binds ) as $r ) {
            $out[] = [
                't'        => (int) strtotime( $r['click_time'] . ' UTC' ),
                'keyword'  => (string) $r['shorturl'],
                'referrer' => (string) $r['referrer'],
                'ua'       => (string) $r['user_agent'],
                'ip'       => (string) $r['ip_address'],
                'country'  => (string) $r['country_code'],
            ];
        }
        return $out;
    }

    /**
     * Konfigurierte Bot-Muster (klein geschrieben) oder Standardliste.
     *
     * @return string[]
     */
    private static function bot_patterns(): array {
        $saved = yourls_get_option( 'stats_bot_patterns' );
        return is_array( $saved ) && $saved ? array_map( 'strtolower', $saved ) : StatsClassifier::DEFAULT_BOTS;
    }

    /**
     * Ausgeschlossene IP-Adressen (exakt, klein geschrieben).
     *
     * @return string[]
     */
    private static function exclude_ips(): array {
        $saved = yourls_get_option( 'stats_exclude_ips' );
        return is_array( $saved ) ? array_map( 'strval', $saved ) : [];
    }

    /**
     * SQL-Bedingung und Bindings, die Klicks ausgeschlossener IPs aus dem Log herausnehmen.
     *
     * Grenze – ponytail: nur exakte Adressen, keine Netze (CIDR); bei Bedarf per Präfix-LIKE oder INET6_ATON-Bereich erweitern.
     *
     * @return array{0:string, 1:array<string, string>} Bedingung ('' = keine) und Bindings.
     */
    private static function ip_exclusion(): array {
        $ips = self::exclude_ips();
        if ( ! $ips ) {
            return [ '', [] ];
        }
        $binds = [];
        foreach ( $ips as $i => $ip ) {
            $binds[ "ip$i" ] = $ip;
        }
        return [ '`ip_address` NOT IN (:' . implode( ', :', array_keys( $binds ) ) . ')', $binds ];
    }

    /**
     * Eigene Domains für die Referrer-Gruppe "Eigene Domains"; Standard: Host der YOURLS-Installation.
     *
     * @return string[]
     */
    private static function own_hosts(): array {
        $saved = yourls_get_option( 'stats_own_hosts' );
        $hosts = is_array( $saved ) && $saved ? $saved : [ yourls_get_yourls_site() ];
        // Eingaben wie "https://www.example.org" oder "example.org" auf den nackten Host bringen.
        return array_map( static fn( $h ) => StatsClassifier::host( str_contains( $h, '://' ) ? $h : "http://$h" ), $hosts );
    }

    /**
     * Textarea-Inhalt → Liste nicht-leerer, klein geschriebener Zeilen.
     *
     * @param  string $text Eingabe.
     * @return string[]
     */
    private static function lines( string $text ): array {
        return array_values( array_unique( array_filter( array_map( static fn( $l ) => strtolower( trim( $l ) ), explode( "\n", $text ) ) ) ) );
    }
}
