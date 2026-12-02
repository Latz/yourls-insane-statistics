<?php
/**
 * API-Aktion "analytics": dieselben Kennzahlen wie die Statistikseite, als sprachneutrales JSON/XML.
 *
 * Anfrage: yourls-api.php?action=analytics[&range=30d][&bots=human]…&format=json&signature=…
 * Die Anmeldung (Signatur oder Benutzer/Passwort) prüft yourls-api.php vor jeder Aktion.
 * Wie bei api-click-log gilt: nur auf privaten Installationen (sonst HTTP 403).
 *
 * Die Berechnung ist dieselbe wie auf der Seite (StatsPlugin::report()); hier werden nur Parameter übersetzt
 * und das Ergebnis in eine stabile, sprachunabhängige Form gebracht. Die Seite verwendet intern deutsche Kategorienamen
 * ("Suchmaschinen", "Unbekannt" …); die API liefert und akzeptiert dafür feste englische Codes.
 */

/**
 * API-Aktion "analytics".
 */
final class StatsApi {


    /**
     * Version des Antwortformats (meta.api_version); steigt bei inkompatiblen Änderungen.
     */
    public const VERSION = 1;

    /**
     * Abschnitte der Antwort => Standard (true = ohne ?sections enthalten).
     * Der Kalender ist groß (ein Eintrag je Tag mit Klicks) und daher nur auf Wunsch dabei.
     */
    public const SECTIONS = [
        'kpis'            => true,
        'series'          => true,
        'heatmap'         => true,
        'decay'           => true,
        'top_links'       => true,
        'top_links_all'   => true,
        'trending'        => true,
        'domains'         => true,
        'referrer_groups' => true,
        'referrer_sites'  => true,
        'countries'       => true,
        'devices'         => true,
        'os'              => true,
        'browsers'        => true,
        'fediverse'       => true,
        'concentration'   => true,
        'device_hour'     => true,
        'referrer_device' => true,
        'visitors'        => true,
        'movers'          => true,
        'link_age'        => true,
        'peak_days'       => true,
        'bot_families'    => true,
        'lifecycle'       => true,
        'calendar'        => false,
    ];

    /**
     * Interne Referrer-Gruppe => API-Code.
     */
    private const REFERRER_CODES = [
        'Direct / Dark Social' => 'direct',
        'Suchmaschinen'        => 'search',
        'Fediverse/Mastodon'   => 'fediverse',
        'Bluesky'              => 'bluesky',
        'Social Media'         => 'social',
        'Eigene Domains'       => 'own',
        'Sonstige Websites'    => 'other',
        'Unbekannt'            => 'unknown',
    ];

    /**
     * Interner Gerätetyp => API-Code.
     */
    private const DEVICE_CODES = [ 'Desktop' => 'desktop', 'Mobil' => 'mobile', 'Tablet' => 'tablet', 'Unbekannt' => 'unknown' ];

    /**
     * Interne Klassen der Zeit bis zum ersten Klick => API-Code.
     */
    private const FIRST_CLICK_CODES = [ '≤ 1 h' => 'le_1h', '1–24 h' => 'h1_h24', '1–7 Tage' => 'd1_d7', '> 7 Tage' => 'gt_d7', 'Nie' => 'never' ];

    /**
     * Interne Klassen des Link-Alters => API-Code.
     */
    private const AGE_CODES = [ '≤ 1 Tag' => 'le_1d', '1–7 Tage' => 'd1_d7', '7–30 Tage' => 'd7_d30', '30–90 Tage' => 'd30_d90', '> 90 Tage' => 'gt_d90' ];

    /**
     * Interne Bot-Familie => API-Code.
     */
    private const BOT_FAMILY_CODES = [
        'Fediverse'             => 'fediverse',
        'KI-Crawler'            => 'ai_crawler',
        'Suchmaschinen-Crawler' => 'search_crawler',
        'SEO/Monitoring'        => 'seo_monitoring',
        'Link-Vorschau'         => 'link_preview',
        'Skripte/Tools'         => 'script_tool',
        'Unbekannt'             => 'unknown',
        'Sonstige Bots'         => 'other',
    ];

    /**
     * Parameter, die als Text erwartet werden (Arrays → 400).
     */
    private const PARAMS = [
        'range', 'start', 'end', 'bots', 'domain', 'link', 'referrer_group', 'referrer_site', 'country', 'device', 'os', 'browser',
        'sections',
    ];

    /**
     * Registriert die API-Aktion (Filter 'api_actions', aufgerufen von yourls-api.php vor dem Dispatch).
     *
     * @param  array<string, callable|string> $api_actions Aktionen (Name => Callback).
     * @return array<string, callable|string> Dieselbe Liste, ergänzt um "analytics".
     */
    public static function register_action( $api_actions ) {
        $api_actions['analytics'] = 'StatsApi::api_action';
        return $api_actions;
    }

    /**
     * API-Aktion "analytics".
     *
     * @return array<string, mixed> Antwort für yourls_api_output() (JSON/XML/…).
     */
    public static function api_action() {
        // Admin-Daten (Links, Referrer, Länder) nur auf privaten Installationen, wie api-click-log.
        if ( ! yourls_is_private() ) {
            return self::error( 403, 'Action "analytics" requires a private install (YOURLS_PRIVATE)' );
        }

        $parsed = self::parse( $_REQUEST );
        if ( is_string( $parsed ) ) {
            return self::error( 400, $parsed );
        }
        [ $query, $sections ] = $parsed;

        // Lebenszyklus/Kalender brauchen eine zusätzliche Abfrage über das gesamte Log: nur laden, wenn gewünscht.
        $report = StatsPlugin::report( $query, (bool) array_intersect( $sections, [ 'lifecycle', 'calendar' ] ) );

        return [
            'analytics'  => self::build( $report, $sections, static fn( string $kw ): string => yourls_link( $kw ) ),
            'statusCode' => '200',
            'message'    => 'success',
            'simple'     => 'Need either XML or JSON format for analytics',
        ];
    }

    /**
     * Übersetzt API-Parameter in die Filter der Seite und prüft sie.
     *
     * @param  array<string, mixed> $req Anfrageparameter.
     * @return array{0:array<string, string>, 1:string[]}|string [Filter für StatsPlugin::filters(), Abschnitte] oder Fehlertext.
     */
    public static function parse( array $req ): array|string {
        foreach ( self::PARAMS as $key ) {
            if ( isset( $req[ $key ] ) && ! is_string( $req[ $key ] ) ) {
                return "Invalid \"$key\" parameter";
            }
        }
        $s = static fn( string $k ): string => trim( (string) ( $req[ $k ] ?? '' ) );

        if ( $s( 'range' ) !== '' && ! in_array( $s( 'range' ), [ 'today', '7d', '30d', 'all', 'custom' ], true ) ) {
            return 'Invalid "range" parameter (today, 7d, 30d, all or custom)';
        }
        if ( $s( 'bots' ) !== '' && ! in_array( $s( 'bots' ), [ 'human', 'bots', 'all' ], true ) ) {
            return 'Invalid "bots" parameter (human, bots or all)';
        }

        // Codes der API → interne Werte der Seite (unbekannte Werte werden unverändert durchgereicht und filtern nichts Passendes).
        $unknown = static fn( string $v, string $internal ): string => strtolower( $v ) === 'unknown' ? $internal : $v;
        $query   = [
            'range'   => $s( 'range' ),
            'start'   => $s( 'start' ),
            'end'     => $s( 'end' ),
            'bots'    => $s( 'bots' ),
            'domain'  => $s( 'domain' ),
            'keyword' => $s( 'link' ),
            'ref'     => array_flip( self::REFERRER_CODES )[ $s( 'referrer_group' ) ] ?? $s( 'referrer_group' ),
            'refhost' => $s( 'referrer_site' ),
            'country' => $unknown( strtoupper( $s( 'country' ) ), 'Unbekannt' ),
            'device'  => array_flip( self::DEVICE_CODES )[ $s( 'device' ) ] ?? $s( 'device' ),
            'os'      => $unknown( $s( 'os' ), 'Unbekannt' ),
            'browser' => $unknown( $s( 'browser' ), 'Unbekannt' ),
        ];

        // Eigener Zeitraum: filters() fällt bei ungültigen Daten still auf 30 Tage zurück – für eine API wäre das irreführend.
        if ( $query['range'] === 'custom' && StatsPlugin::filters( $query, time(), 0 )['range'] !== 'custom' ) {
            return 'Invalid "start"/"end" parameters (YYYY-MM-DD, start <= end)';
        }

        $names = array_keys( self::SECTIONS );
        if ( $s( 'sections' ) === '' ) {
            $sections = array_keys( array_filter( self::SECTIONS ) );
        } elseif ( $s( 'sections' ) === 'all' ) {
            $sections = $names;
        } else {
            $sections = array_values( array_unique( array_filter( array_map( 'trim', explode( ',', $s( 'sections' ) ) ) ) ) );
            $invalid  = array_diff( $sections, $names );
            if ( $invalid ) {
                return 'Invalid "sections" parameter, unknown: ' . implode( ', ', $invalid ) . ' (valid: ' . implode( ', ', $names ) . ', all)';
            }
        }
        return [ $query, $sections ];
    }

    /**
     * Baut die Antwort aus dem Ergebnis von StatsPlugin::report().
     *
     * Reine Funktion ohne YOURLS-Aufrufe (die Kurz-URL kommt über $short_url), damit sie sich ohne YOURLS testen lässt (tests/phpunit/tests/ApiTest.php).
     *
     * @param         array<string, mixed> $report    Ergebnis von StatsPlugin::report() (filters, result, links).
     * @param         string[]             $sections  Gewünschte Abschnitte (Schlüssel aus SECTIONS).
     * @param         callable             $short_url Keyword → vollständige Kurz-URL.
     * @phpstan-param array{filters:array<string, mixed>, result:array<string, mixed>, links:array<int, array<string, mixed>>} $report
     * @phpstan-param callable(string):string $short_url
     * @return        array<string, mixed>
     * @throws        InvalidArgumentException Bei einem unbekannten Abschnitt.
     */
    public static function build( array $report, array $sections, callable $short_url ): array {
        $f  = $report['filters'];
        $r  = $report['result'];
        $lc = $r['lifecycle'] ?? [];

        $r2   = static fn( ?float $v ): ?float => $v === null ? null : round( $v, 2 );
        $iso  = static fn( ?int $t ): ?string => $t === null ? null : gmdate( 'Y-m-d\\TH:i:s\\Z', $t );
        $code = static fn( array $map, string $v ): string => $map[ $v ] ?? strtolower( $v );

        // Link mit Titel und URLs; Titel/Ziel kommen aus den (gefilterten) Links des Ergebnisses.
        $link = static fn( string $kw ): array => [
            'keyword'   => $kw,
            'title'     => (string) ( $r['link_by_kw'][ $kw ]['title'] ?? '' ),
            'url'       => (string) ( $r['link_by_kw'][ $kw ]['url'] ?? '' ),
            'short_url' => $short_url( $kw ),
        ];
        // Zähltabelle Name => Anzahl → Liste von Objekten (JSON-Objekte hätten keine feste Reihenfolge).
        $rows      = static function ( array $counts, string $key, ?callable $map = null, string $value = 'clicks' ): array {
            $out = [];
            foreach ( $counts as $name => $n ) {
                $out[] = [ $key => $map ? $map( (string) $name ) : (string) $name, $value => $n ];
            }
            return $out;
        };
        $link_rows = static function ( array $counts, string $value = 'clicks' ) use ( $link ): array {
            $out = [];
            foreach ( $counts as $kw => $n ) {
                $out[] = $link( (string) $kw ) + [ $value => $n ];
            }
            return $out;
        };
        $unknown   = static fn( string $v ): string => $v === 'Unbekannt' ? 'unknown' : $v;
        $kpi       = static fn( array $k, bool $as_float = false ) => [
            'value'         => $as_float ? round( (float) $k['value'], 2 ) : (int) $k['value'],
            'trend_percent' => $k['trend'] === null ? null : round( (float) $k['trend'], 2 ),
        ];

        // Gesetzte Filter (leere Werte weglassen), mit API-Codes statt interner Kategorien.
        $set_filters = [
            'bots'           => $f['bots'],
            'domain'         => $f['domain'],
            'link'           => $f['keyword'],
            'referrer_group' => ( $f['ref'] ?? '' ) !== '' ? $code( self::REFERRER_CODES, $f['ref'] ) : '',
            'referrer_site'  => $f['refhost'] ?? '',
            'country'        => ( $f['country'] ?? '' ) !== '' ? $unknown( $f['country'] ) : '',
            'device'         => ( $f['device'] ?? '' ) !== '' ? $code( self::DEVICE_CODES, $f['device'] ) : '',
            'os'             => ( $f['os'] ?? '' ) !== '' ? $unknown( $f['os'] ) : '',
            'browser'        => ( $f['browser'] ?? '' ) !== '' ? $unknown( $f['browser'] ) : '',
        ];
        $filters     = array_filter( $set_filters, static fn( $v ) => '' !== $v );

        $data = [
            'meta' => [
                'api_version'           => self::VERSION,
                'generated_at'          => $iso( $f['now'] ),
                'timezone_offset_hours' => intdiv( $f['offset'], 3600 ),
                'period'                => [ 'range' => $f['range'], 'from' => $iso( $f['from'] ), 'to' => $iso( $f['to'] - 1 ), 'previous_from' => $iso( $f['prev_from'] ) ],
                'filters'               => $filters,
                'sections'              => array_values( $sections ),
            ],
        ];

        foreach ( $sections as $section ) {
            $data[ $section ] = match ( $section ) {
                'kpis'    => [
                    'short_links'                  => $kpi( $r['kpis']['links'] ),
                    'clicks'                       => $kpi( $r['kpis']['clicks'] ),
                    'unique_clicks_estimated'      => $kpi( $r['kpis']['unique'] ),
                    'links_without_clicks_percent' => $kpi( $r['kpis']['zero_share'], true ),
                    'bot_share_percent'            => $kpi( $r['kpis']['bot_share'], true ),
                ],
                'series'  => [
                    'unit'   => $r['series']['unit'],
                    'points' => array_map( static fn( $d, $b ) => [ 'date' => (string) $d, 'human' => $b['human'], 'bot' => $b['bot'] ], array_keys( $r['series']['buckets'] ), array_values( $r['series']['buckets'] ) ),
                ],
                'heatmap' => [ 'weekdays' => [ 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ], 'matrix' => $r['heatmap'] ],
                'decay'   => [
                    'clicks'             => $r['decay']['n'],
                    'within_1h_percent'  => $r2( $r['decay']['h1'] ),
                    'within_24h_percent' => $r2( $r['decay']['h24'] ),
                    'within_7d_percent'  => $r2( $r['decay']['d7'] ),
                    'half_life_seconds'  => $r['decay']['half_life'],
                ],
                'top_links'     => $link_rows( $r['top_range'] ),
                'top_links_all' => $link_rows( $r['top_all'] ),
                'trending'      => array_map(
                    static fn( $kw, $b ) => $link( (string) $kw ) + [ 'clicks_24h' => $b['last24'], 'average_per_day' => $r2( $b['avg'] ), 'factor' => $r2( $b['ratio'] ) ],
                    array_keys( $r['bursts'] ),
                    array_values( $r['bursts'] )
                ),
                'domains'         => $rows( $r['domains'], 'domain', static fn( $d ) => $d === '(ungültig)' ? '(invalid)' : $d ),
                'referrer_groups' => $rows( $r['referrers'], 'group', static fn( $g ) => $code( self::REFERRER_CODES, $g ) ),
                'referrer_sites'  => [
                    'sites'            => array_map(
                        static fn( $host, $h ) => [ 'site' => (string) $host, 'group' => $code( self::REFERRER_CODES, $h['group'] ), 'clicks' => $h['n'] ],
                        array_keys( $r['ref_hosts']['hosts'] ),
                        array_values( $r['ref_hosts']['hosts'] )
                    ),
                    'sites_total'      => $r['ref_hosts']['distinct'],
                    'with_referrer'    => $r['ref_hosts']['referred'],
                    'without_referrer' => $r['ref_hosts']['none'],
                ],
                'countries' => array_map(
                    static fn( $c, $n ) => [ 'country' => $c === 'Unbekannt' ? null : (string) $c, 'clicks' => $n ],
                    array_keys( $r['countries'] ),
                    array_values( $r['countries'] )
                ),
                'devices'  => $rows( $r['clients']['device'], 'name', static fn( $d ) => $code( self::DEVICE_CODES, $d ) ),
                'os'       => $rows( $r['clients']['os'], 'name', $unknown ),
                'browsers' => $rows( $r['clients']['browser'], 'name', $unknown ),
                'fediverse' => [
                    'instances'      => $r['fediverse']['instances'],
                    'links'          => $r['fediverse']['links'],
                    'fetches'        => $r['fediverse']['fetches'],
                    'links_by_reach' => $link_rows( $r['fediverse']['by_link'], 'instances' ),
                    'top_instances'  => $rows( $r['fediverse']['top_instances'], 'instance', null, 'links' ),
                    'software'       => $rows( $r['fediverse']['software'], 'software', null, 'instances' ),
                ],
                'concentration' => [
                    'links'                => $r['pareto']['links'],
                    'clicks'               => $r['pareto']['clicks'],
                    'links_for_80_percent' => $r2( $r['pareto']['links_for_80'] ),
                    'top10_percent_share'  => $r2( $r['pareto']['top10_share'] ),
                    'curve'                => $r['pareto']['curve'],
                ],
                'device_hour' => [
                    'devices' => array_map( static fn( $d ) => $code( self::DEVICE_CODES, (string) $d ), array_keys( $r['cross']['device_hour'] ) ),
                    'matrix'  => array_values( $r['cross']['device_hour'] ),
                ],
                'referrer_device' => array_map(
                    static fn( $group, $by ) => [
                        'group'   => $code( self::REFERRER_CODES, (string) $group ),
                        'clicks'  => array_sum( $by ),
                        'devices' => array_combine( array_map( static fn( $d ) => $code( self::DEVICE_CODES, (string) $d ), array_keys( $by ) ), array_values( $by ) ),
                    ],
                    array_keys( $r['cross']['referrer_device'] ),
                    array_values( $r['cross']['referrer_device'] )
                ),
                'visitors' => [
                    'new'       => $r['visitors']['new'],
                    'returning' => $r['visitors']['returning'],
                ],
                // Ohne Vorperiode (range=all) null.
                'movers'   => $r['movers'] === null ? null : [
                    'up'   => array_map( static fn( $kw, $m ) => $link( (string) $kw ) + [ 'clicks' => $m['now'], 'previous_clicks' => $m['before'], 'change' => $m['delta'] ], array_keys( $r['movers']['up'] ), array_values( $r['movers']['up'] ) ),
                    'down' => array_map( static fn( $kw, $m ) => $link( (string) $kw ) + [ 'clicks' => $m['now'], 'previous_clicks' => $m['before'], 'change' => $m['delta'] ], array_keys( $r['movers']['down'] ), array_values( $r['movers']['down'] ) ),
                ],
                'link_age' => $rows( $r['link_age'], 'age', static fn( $a ) => self::AGE_CODES[ $a ] ?? $a ),
                'peak_days' => array_map(
                    static fn( $day, $p ) => [ 'date' => (string) $day, 'clicks' => $p['n'], 'top_link' => $link( $p['keyword'] ) + [ 'clicks' => $p['keyword_n'] ] ],
                    array_keys( $r['peaks'] ),
                    array_values( $r['peaks'] )
                ),
                'bot_families' => $rows( $r['bot_families'], 'family', static fn( $b ) => $code( self::BOT_FAMILY_CODES, $b ) ),
                'lifecycle' => [
                    'first_click' => [
                        'median_seconds' => $lc['first_click_median'],
                        'buckets'        => $rows( $lc['first_click'], 'bucket', static fn( $b ) => self::FIRST_CLICK_CODES[ $b ] ?? $b, 'links' ),
                    ],
                    'dormant'     => [
                        'days'  => StatsMetrics::DORMANT_DAYS,
                        'count' => $lc['dormant_count'],
                        'links' => array_map( static fn( $kw, $d ) => $link( (string) $kw ) + [ 'clicks' => $d['total'], 'last_click' => $iso( $d['last'] ) ], array_keys( $lc['dormant'] ), array_values( $lc['dormant'] ) ),
                    ],
                    'evergreen'   => [
                        'months' => $lc['months'],
                        'count'  => $lc['evergreen_count'],
                        'links'  => array_map( static fn( $kw, $e ) => $link( (string) $kw ) + [ 'clicks' => $e['total'], 'clicks_per_month' => $e['months'] ], array_keys( $lc['evergreen'] ), array_values( $lc['evergreen'] ) ),
                    ],
                ],
                'calendar' => [
                    'note' => 'Whole lifetime, ignores the period; honours bots, domain and link filters only',
                    'days' => $rows( $lc['calendar']['days'], 'date' ),
                ],
                default => throw new InvalidArgumentException( "Unknown section: $section" ),
            };
        }
        return $data;
    }

    /**
     * Fehlerantwort im Format des YOURLS-API (errorCode wird auch als HTTP-Status verwendet).
     *
     * @param  int    $code    HTTP-Status.
     * @param  string $message Meldung.
     * @return array<string, string>
     */
    private static function error( int $code, string $message ): array {
        return [ 'errorCode' => (string) $code, 'message' => $message, 'simple' => $message ];
    }
}
