<?php
/**
 * HTML-Ausgabe der Statistikseite als eigenständiges Dokument (Basecoat UI, ECharts, Light/Dark).
 *
 * PHP liefert Gerüst, KPI-Karten, Tabellen und die Diagrammdaten als JSON-Block;
 * assets/stats.js zeichnet daraus die Diagramme. Keine Berechnung hier außer Formatierung.
 */

/**
 * HTML-Ausgabe der Statistikseite.
 */
final class StatsView {


    /**
     * Gruppen fürs Menü "Diagramme": Karten-ID bzw. ID-Präfix (endet auf "*") => Gruppe.
     * Erste Übereinstimmung gewinnt; nicht gelistete Karten landen in "links".
     */
    private const GROUPS = [
        'series'            => 'time',
        'calendar'          => 'time',
        'heatmap'           => 'time',
        'crossHour'         => 'time',
        'decay'             => 'time',
        'dist:first_click'  => 'time',
        'dist:peaks'        => 'time',
        'dist:link_age'     => 'time',
        'dist:visitors'     => 'origin',
        'dist:bot_families' => 'tech',
        'map'               => 'origin',
        'dist:referrers'    => 'origin',
        'dist:ref_hosts'    => 'origin',
        'dist:countries'    => 'origin',
        'crossRef'          => 'origin',
        'fediverse'         => 'origin',
        'dist:fedi_*'       => 'origin',
        'dist:device'       => 'tech',
        'dist:os'           => 'tech',
        'dist:browser'      => 'tech',
    ];

    /**
     * Verteilungs-Diagramme: Schlüssel im JSON => Titel (deutsch, übersetzt bei Ausgabe).
     */
    private const DISTRIBUTIONS = [
        'top_range' => 'Top-Links im Zeitraum',
        'top_all'   => 'Top-Links gesamt (Zähler)',
        'referrers' => 'Referrer',
        'ref_hosts' => 'Top-Referrer (Websites)',
        'domains'   => 'Ziel-Domains',
        'countries' => 'Länder',
        'device'    => 'Gerätetyp',
        'os'        => 'Betriebssystem',
        'browser'   => 'Browser',
    ];

    /**
     * Gibt die komplette Seite aus.
     *
     * @param  array<string, mixed> $r   Ergebnis von StatsMetrics::compute().
     * @param  array<string, mixed> $f   Filter von StatsPlugin::filters().
     * @param  array<string, mixed> $ctx domains, links (alle, nach Keyword), bots, own_hosts, status, assets (URL), version, notice.
     * @return void
     */
    public static function render( array $r, array $f, array $ctx ): void {
        $data = self::chart_data( $r );
        // "Heute" in Ortszeit als Ende des rollierenden Kalenderjahrs.
        $data['calendar']['today'] = gmdate( 'Y-m-d', $f['now'] + $f['offset'] );
        $assets                    = $ctx['assets'];
        $ver                       = rawurlencode( $ctx['version'] );

        echo '<!doctype html><html lang="' . StatsI18n::lang() . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
        echo '<title>' . yourls_esc_html( StatsI18n::t( 'Statistik – YOURLS' ) ) . '</title>';
        // Zuletzt angewendete Filter (stats.js speichert sie) wiederherstellen, wenn die Seite ohne Filterparameter geöffnet wird.
        echo "<script>try{const q=new URLSearchParams(location.search);const s=JSON.parse(localStorage.getItem('ystats-filter')??'null');if(s&&[...q.keys()].every((k)=>k==='page')){for(const k of ['range','start','end','bots','domain'])if(typeof s[k]==='string'&&s[k]!=='')q.set(k,s[k]);if([...q.keys()].length>1)location.replace(location.pathname+'?'+q)}}catch{}</script>";
        // Vor dem CSS: Theme sofort setzen, sonst blitzt die helle Version kurz auf.
        echo "<script>document.documentElement.classList.toggle('dark', (localStorage.getItem('ystats-theme') ?? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')) === 'dark');</script>";
        echo '<link rel="stylesheet" href="' . yourls_esc_attr( "$assets/vendor/basecoat.cdn.min.css?ver=$ver" ) . '">';
        echo '<link rel="stylesheet" href="' . yourls_esc_attr( "$assets/stats.css?ver=$ver" ) . '">';
        echo '<script src="' . yourls_esc_attr( "$assets/vendor/echarts.min.js?ver=$ver" ) . '" defer></script>';
        // type=module: wartet wie defer aufs DOM und erlaubt await (Kartendaten nachladen).
        echo '<script src="' . yourls_esc_attr( "$assets/stats.js?ver=$ver" ) . '" type="module"></script>';
        // Basecoat-Kern zuerst, dann die Combobox (registriert sich bei window.basecoat).
        echo '<script src="' . yourls_esc_attr( "$assets/vendor/basecoat.min.js?ver=$ver" ) . '" defer></script>';
        echo '<script src="' . yourls_esc_attr( "$assets/vendor/combobox.min.js?ver=$ver" ) . '" defer></script>';
        echo '</head><body><div class="ystats">';

        self::header();
        if ( $ctx['notice'] !== '' ) {
            echo '<div class="alert" role="status">' . yourls_esc_html( $ctx['notice'] ) . '</div>';
        }
        self::filter_form( $f, $ctx['domains'], self::link_options( $ctx['links'] ) );
        self::drill_chips( $f );

        $k = $r['kpis'];
        echo '<section class="ystats-kpis" aria-label="' . yourls_esc_attr( StatsI18n::t( 'Kennzahlen' ) ) . '">';
        self::kpi( StatsI18n::t( $f['range'] === 'all' ? 'Kurzlinks gesamt' : 'Neue Kurzlinks' ), self::num( $k['links']['value'] ), $k['links']['trend'] );
        self::kpi( StatsI18n::t( 'Klicks' ), self::num( $k['clicks']['value'] ), $k['clicks']['trend'] );
        self::kpi( StatsI18n::t( 'Unique Clicks (geschätzt)' ), self::num( $k['unique']['value'] ), $k['unique']['trend'] );
        self::kpi( StatsI18n::t( 'Links mit 0 Klicks' ), self::pct( $k['zero_share']['value'] ), $k['zero_share']['trend'], true );
        self::kpi( StatsI18n::t( 'Bot-Anteil' ), self::pct( $k['bot_share']['value'] ), $k['bot_share']['trend'], true );
        echo '</section>';

        // Hinweis, wenn alle Karten ausgeblendet sind (sichtbar geschaltet von stats.js).
        echo '<div id="ystats-all-hidden" class="card ystats-all-hidden" hidden><p class="ystats-empty">' . yourls_esc_html( StatsI18n::t( 'Alle Diagramme ausgeblendet.' ) )
            . '</p><button type="button" class="btn" data-variant="outline" data-visibility="show">' . yourls_esc_html( StatsI18n::t( 'Alle einblenden' ) ) . '</button></div>';
        echo '<section class="ystats-grid">';
        $series_title = $r['series']['unit'] === 'week'
            ? 'Klicks pro Woche (Human & Bot, unabhängig vom Traffic-Filter)'
            : 'Klicks pro Tag (Human & Bot, unabhängig vom Traffic-Filter)';
        self::chart_card( StatsI18n::t( $series_title ), 'series', $data['series']['total'] > 0, 'wide' );
        $map_note = StatsI18n::t( 'Mausrad/Ziehen zum Zoomen und Verschieben. Sehr kleine Staaten fehlen auf der Karte, stehen aber im Diagramm „Länder“.' )
            . ( $data['map']['unknown'] > 0 ? ' ' . StatsI18n::t( 'Ohne Länderzuordnung: %s Klicks.', self::num( $data['map']['unknown'] ) ) : '' );
        self::chart_card( StatsI18n::t( 'Herkunft der Klicks' ), 'map', $data['map']['max'] > 0, 'wide', yourls_esc_html( $map_note ), 0, "$assets/vendor/world.json?ver=$ver" );
        self::calendar_card( $r['lifecycle']['calendar'] );
        self::cross_cards( $data['cross'] );
        self::chart_card( StatsI18n::t( 'Wochentag × Uhrzeit' ), 'heatmap', $data['heatmap']['max'] > 0, 'wide', yourls_esc_html( StatsI18n::t( 'Jedes Feld = Klicks an diesem Wochentag in dieser Stunde (Ortszeit), summiert über den Zeitraum. Je dunkler, desto mehr.' ) ) );

        $decay_note = $r['decay']['n'] > 0
            ? yourls_esc_html( StatsI18n::t( 'Halbwertszeit (Median)' ) ) . ': <strong>' . self::duration( $r['decay']['half_life'] ) . '</strong> · '
                . yourls_esc_html( StatsI18n::t( 'Basis: %s Klicks', self::num( $r['decay']['n'] ) ) )
            : '';
        self::chart_card( StatsI18n::t( 'Click-Decay (Anteil Klicks nach Link-Erstellung)' ), 'decay', $r['decay']['n'] > 0, '', $decay_note );
        self::chart_card(
            StatsI18n::t( 'Klickstärkste Tage' ),
            'dist:peaks',
            $data['dist']['peaks'] !== [],
            '',
            yourls_esc_html( StatsI18n::t( 'Die 5 Tage mit den meisten Klicks im Zeitraum; Tooltip = stärkster Link dieses Tages.' ) ),
            count( $data['dist']['peaks'] )
        );
        self::chart_card(
            StatsI18n::t( 'Klicks nach Link-Alter' ),
            'dist:link_age',
            array_sum( $r['link_age'] ) > 0,
            '',
            yourls_esc_html( StatsI18n::t( 'Wie alt der Link zum Zeitpunkt des Klicks war: Zeigt, ob ein Link nur kurz zündet oder lange weiterwirkt.' ) ),
            count( $r['link_age'] )
        );
        self::card( StatsI18n::t( 'Trending (24 h ≥ %d× 7-Tage-Schnitt)', StatsMetrics::BURST_FACTOR ), self::bursts( $r['bursts'], $r['link_by_kw'] ), '', 'trending' );
        self::movers_cards( $r['movers'], $data );
        self::lifecycle_cards( $r );

        foreach ( self::DISTRIBUTIONS as $key => $title ) {
            $items = $data['dist'][ $key ];
            $note  = $key === 'ref_hosts' ? yourls_esc_html( self::referrer_note( $r['ref_hosts'] ) ) : '';
            self::chart_card( StatsI18n::t( $title ), "dist:$key", array_sum( array_column( $items, 'value' ) ) > 0, '', $note, count( $items ) );
        }
        self::chart_card(
            StatsI18n::t( 'Neue vs. wiederkehrende Besucher' ),
            'dist:visitors',
            array_sum( $r['visitors'] ) > 0,
            '',
            yourls_esc_html( StatsI18n::t( 'Besucher = IP + User-Agent (Näherung). Wiederkehrend: Klicks an mindestens zwei Tagen im Zeitraum oder schon in der Vorperiode.' ) )
        );
        self::chart_card(
            StatsI18n::t( 'Bot-Familien' ),
            'dist:bot_families',
            $r['bot_families'] !== [],
            '',
            yourls_esc_html( StatsI18n::t( 'Bot-Klicks nach Art des Absenders, unabhängig vom Traffic-Filter.' ) ),
            count( $r['bot_families'] )
        );
        self::fediverse_cards( $r['fediverse'], $data );
        self::card( StatsI18n::t( 'Link-Hygiene' ), self::hygiene( $ctx['status'], $r['link_by_kw'] ), 'wide', 'hygiene' );
        echo '</section>';

        self::referrer_dialog( $r['ref_hosts'] );
        self::settings( $ctx['bots'], $ctx['own_hosts'], $ctx['exclude_ips'] ?? [] );

        echo '<script type="application/json" id="ystats-data">'
            . json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR )
            . '</script>';
        echo '</div></body></html>';
    }

    /**
     * Bereitet die Diagrammdaten für stats.js auf.
     *
     * @param  array<string, mixed> $r Ergebnis von StatsMetrics::compute().
     * @return array<string, mixed>
     */
    public static function chart_data( array $r ): array {
        $buckets = $r['series']['buckets'];
        $heat    = [];
        foreach ( $r['heatmap'] as $day => $hours ) {
            foreach ( $hours as $hour => $n ) {
                $heat[] = [ $hour, $day, $n ];
            }
        }

        $links = $r['link_by_kw'];
        // Kategorien ("Unbekannt", "Suchmaschinen" …) hier übersetzen; Domains, Länder-Codes usw. bleiben unverändert.
        // $param = Filter, den ein Klick auf den Balken setzt (Drill-down); der Wert ist die unübersetzte Kategorie.
        $list = static fn( array $counts, string $param = '' ): array => array_map(
            static fn( $label, $n ) => [ 'name' => StatsI18n::t( (string) $label ), 'value' => $n ]
                + ( $param !== '' ? [ 'f' => [ $param, (string) $label ] ] : [] ),
            array_keys( $counts ),
            array_values( $counts )
        );
        // Link-Balken: Titel als Beschriftung; Ziel-URL und Kurz-URL im Tooltip.
        // Klick filtert auf den Link (f), Strg/Cmd+Klick öffnet die YOURLS-Infoseite (href).
        $link_item = static fn( string $kw, int $n ): array => [
            'name'  => self::display_name( $kw, $links ),
            'value' => $n,
            'url'   => $links[ $kw ]['url'] ?? '',
            'short' => yourls_link( $kw ),
            'href'  => yourls_link( $kw ) . '+',
            'f'     => [ 'keyword', $kw ],
        ];
        $link_list = static fn( array $counts ): array => array_map(
            static fn( $kw, $n ) => $link_item( (string) $kw, $n ),
            array_keys( $counts ),
            array_values( $counts )
        );

        $mover_list = static fn( array $rows ): array => array_map(
            static fn( $kw, $m ) => $link_item( (string) $kw, $m['delta'] ) + [ 'extra' => StatsI18n::t( 'Vorperiode: %1$s → jetzt: %2$s', self::num( $m['before'] ), self::num( $m['now'] ) ) ],
            array_keys( $rows ),
            array_values( $rows )
        );

        return [
            'series'   => [
                'unit'   => $r['series']['unit'],   // Tag oder Woche: Ein Klick auf einen Balken zeigt nur diesen Zeitraum.
                'labels' => array_keys( $buckets ),
                'human'  => array_column( $buckets, 'human' ),
                'bot'    => array_column( $buckets, 'bot' ),
                'total'  => array_sum( array_map( static fn( $b ) => $b['human'] + $b['bot'], $buckets ) ),
            ],
            'heatmap'  => [
                'data'     => $heat,
                'max'      => max( [ 0, ...array_map( 'max', $r['heatmap'] ) ] ),
                'weekdays' => StatsI18n::weekdays(),
            ],
            'decay'    => [ $r['decay']['h1'], $r['decay']['h24'], $r['decay']['d7'] ],
            'map'      => [
                // Ländercode (ISO-Alpha-2) => Klicks; "Unbekannt" gehört auf keine Karte.
                'items'   => array_map(
                    static fn( $code, $n ) => [ 'name' => (string) $code, 'value' => $n, 'f' => [ 'country', (string) $code ] ],
                    array_keys( array_diff_key( $r['countries'], [ 'Unbekannt' => 0 ] ) ),
                    array_values( array_diff_key( $r['countries'], [ 'Unbekannt' => 0 ] ) )
                ),
                'max'     => max( [ 0, ...array_values( array_diff_key( $r['countries'], [ 'Unbekannt' => 0 ] ) ) ] ),
                'total'   => array_sum( $r['countries'] ),
                'unknown' => $r['countries']['Unbekannt'] ?? 0,
            ],
            'dist'     => [
                'top_range'      => $link_list( $r['top_range'] ),
                'top_all'        => $link_list( $r['top_all'] ),
                'referrers'      => $list( $r['referrers'], 'ref' ),
                // Einzelne Websites: Gruppe als Zusatzzeile, Klick filtert auf die Website, Strg+Klick öffnet sie.
                'ref_hosts'      => array_map(
                    static fn( $host, $h ) => [
                        'name'     => (string) $host,
                        'value'    => $h['n'],
                        'extra'    => StatsI18n::t( 'Gruppe: %s', StatsI18n::t( $h['group'] ) ),
                        'f'        => [ 'refhost', (string) $host ],
                        'href'     => 'https://' . $host . '/',
                        'hrefKind' => 'site',
                    ],
                    array_keys( $r['ref_hosts']['hosts'] ),
                    array_values( $r['ref_hosts']['hosts'] )
                ),
                'domains'        => $list( array_slice( $r['domains'], 0, 15, true ), 'domain' ),
                // Ländernamen statt Codes; Code bleibt im Tooltip ("code") erkennbar.
                'countries'      => array_map(
                    static fn( $code, $n ) => [ 'name' => StatsI18n::country( (string) $code ), 'value' => $n, 'code' => (string) $code, 'f' => [ 'country', (string) $code ] ],
                    array_keys( array_slice( $r['countries'], 0, 20, true ) ),
                    array_values( array_slice( $r['countries'], 0, 20, true ) )
                ),
                'device'         => $list( $r['clients']['device'], 'device' ),
                'os'             => $list( $r['clients']['os'], 'os' ),
                'browser'        => $list( $r['clients']['browser'], 'browser' ),
                // Fediverse: Link => Instanzen, Instanz => Links (Klick öffnet die Instanz), Software => Instanzen.
                'fedi_links'     => $link_list( $r['fediverse']['by_link'] ),
                'fedi_instances' => array_map(
                    static fn( $host, $n ) => [ 'name' => (string) $host, 'value' => $n ] + ( str_starts_with( (string) $host, '(' ) ? [] : [ 'href' => 'https://' . $host ] ),
                    array_keys( $r['fediverse']['top_instances'] ),
                    array_values( $r['fediverse']['top_instances'] )
                ),
                'fedi_software'  => $list( $r['fediverse']['software'] ),
                'visitors'       => $list( [ 'Neue Besucher' => $r['visitors']['new'], 'Wiederkehrende Besucher' => $r['visitors']['returning'] ] ),
                'bot_families'   => $list( $r['bot_families'] ),
                'link_age'       => $list( $r['link_age'] ),
                // Klickstärkste Tage: Datum als Beschriftung, stärkster Link im Tooltip.
                'peaks'          => array_map(
                    static fn( $day, $p ) => [
                        'name'   => (string) $day,
                        'value'  => $p['n'],
                        'period' => (string) $day,   // Klick: nur diesen Tag zeigen (drillPeriod).
                        'extra'  => StatsI18n::t( 'Stärkster Link: %1$s (%2$s Klicks)', self::display_name( $p['keyword'], $links ), self::num( $p['keyword_n'] ) ),
                    ],
                    array_keys( $r['peaks'] ),
                    array_values( $r['peaks'] )
                ),
                // Gewinner/Verlierer: Balken = Klickveränderung, Tooltip = vorher → jetzt.
                'movers'         => [ ...$mover_list( $r['movers']['up'] ?? [] ), ...$mover_list( $r['movers']['down'] ?? [] ) ],
                // Lebenszyklus (gesamte Laufzeit): "extra" erscheint als zusätzliche Tooltip-Zeile.
                'first_click'    => $list( $r['lifecycle']['first_click'] ),
                'dormant'        => array_map(
                    static fn( $kw, $d ) => $link_item( (string) $kw, $d['total'] ) + [ 'extra' => StatsI18n::t( 'Letzter Klick: %s', StatsI18n::date( $d['last'] ) ), 'ts' => $d['last'] ],
                    array_keys( $r['lifecycle']['dormant'] ),
                    array_values( $r['lifecycle']['dormant'] )
                ),
                'evergreen'      => array_map(
                    static fn( $kw, $e ) => $link_item( (string) $kw, $e['total'] ) + [
                        'extra'  => implode( ' · ', array_map( static fn( $m, $n ) => "$m: $n", array_keys( $e['months'] ), $e['months'] ) ),
                        'series' => array_values( $e['months'] ),   // Klicks je Monat für die Heatmap (Monate: distMeta.evergreen.months).

                    ],
                    array_keys( $r['lifecycle']['evergreen'] ),
                    array_values( $r['lifecycle']['evergreen'] )
                ),
            ],
            'pareto'   => $r['pareto']['curve'],
            'cross'    => self::cross_data( $r['cross'] ),
            'calendar' => [
                'days' => array_map( null, array_keys( $r['lifecycle']['calendar']['days'] ), array_values( $r['lifecycle']['calendar']['days'] ) ),
            ],
            'distMeta' => [
                'fedi_links'     => [ 'unit' => StatsI18n::t( 'Instanzen' ), 'share' => false ],
                'fedi_instances' => [ 'unit' => StatsI18n::t( 'Links' ), 'share' => false ],
                'fedi_software'  => [ 'unit' => StatsI18n::t( 'Instanzen' ), 'share' => true ],
                'first_click'    => [ 'unit' => StatsI18n::t( 'Links' ), 'share' => true ],
                'visitors'       => [ 'unit' => StatsI18n::t( 'Besucher' ), 'share' => true ],
                'movers'         => [ 'unit' => StatsI18n::t( 'Klicks' ), 'share' => false, 'signed' => true ],
                'dormant'        => [ 'share' => false ],
                'evergreen'      => [ 'share' => false, 'months' => $r['lifecycle']['months'] ],
            ],
            // Texte und Zahlenformat für stats.js.
            'i18n'     => [
                'lang'      => StatsI18n::lang(),
                'locale'    => StatsI18n::locale(),
                'pctSuffix' => StatsI18n::pct_suffix(),
                's'         => [
                    // Einheit hinter Zahlen ("235 clicks"); im Deutschen groß, im Englischen klein.
                    'clicks'      => StatsI18n::lang() === 'en' ? 'clicks' : 'Klicks',
                    'noClicks'    => StatsI18n::t( 'keine Klicks' ),
                    'short'       => StatsI18n::t( 'Kurz-URL' ),
                    'd7'          => StatsI18n::t( '≤ 7 Tage' ),
                    'mapError'    => StatsI18n::t( 'Kartendaten konnten nicht geladen werden.' ),
                    'paretoTip'   => StatsI18n::t( '%1$s der Links bringen %2$s der Klicks' ),
                    'paretoX'     => StatsI18n::t( 'Anteil der Links' ),
                    'paretoY'     => StatsI18n::t( 'Anteil der Klicks' ),
                    'equal'       => StatsI18n::t( 'Gleichverteilung' ),
                    'calNone'     => StatsI18n::t( 'Keine Klicks in diesem Jahr.' ),
                    'few'         => StatsI18n::t( 'zu wenige Klicks für eine Aussage' ),
                    'ofRow'       => StatsI18n::t( 'der Klicks dieser Zeile' ),
                    'total'       => StatsI18n::t( 'gesamt' ),
                    'hiddenCount' => StatsI18n::t( '%d ausgeblendet' ),
                    'refList'     => StatsI18n::t( 'Alle Referrer-Websites anzeigen' ),
                    'view'        => StatsI18n::t( 'Ansicht: %s' ),
                    'modes'       => [
                        'bar'      => StatsI18n::t( 'Balken' ),
                        'pie'      => StatsI18n::t( 'Torte' ),
                        'column'   => StatsI18n::t( 'Säulen' ),
                        'stack'    => StatsI18n::t( 'Gestapelter Balken' ),
                        'diverge'  => StatsI18n::t( 'Abweichung' ),
                        'heatmap'  => StatsI18n::t( 'Heatmap' ),
                        'scatter'  => StatsI18n::t( 'Streudiagramm' ),
                        'timeline' => StatsI18n::t( 'Zeitverlauf' ),
                        'spark'    => StatsI18n::t( 'Tabelle mit Mini-Verlauf' ),
                        'table'    => StatsI18n::t( 'Tabelle' ),
                    ],
                    'drill'       => StatsI18n::t( 'Klick: darauf filtern' ),
                    'drillLink'   => StatsI18n::t( 'Klick: filtern · Strg+Klick: Infoseite' ),
                    'drillDay'    => StatsI18n::t( 'Klick: nur diesen Zeitraum zeigen' ),
                    'drillSite'   => StatsI18n::t( 'Klick: filtern · Strg+Klick: Website öffnen' ),
                    'groups'      => [
                        'time'   => StatsI18n::t( 'Zeit' ),
                        'origin' => StatsI18n::t( 'Herkunft' ),
                        'links'  => StatsI18n::t( 'Link-Auswertungen' ), // Nicht 'Links': im Englischen schon die Einheit 'links'.
                        'tech'   => StatsI18n::t( 'Technik' ),
                    ],
                    'light'       => StatsI18n::t( 'Helles Design' ),
                    'dark'        => StatsI18n::t( 'Dunkles Design' ),
                ],
            ],
        ];
    }

    /**
     * Kopfzeile mit Zurück-Link, Einstellungen und Theme-Umschalter.
     *
     * @return void
     */
    private static function header(): void {
        $sun  = '<svg class="icon-sun" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>';
        $moon = '<svg class="icon-moon" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>';

        echo '<header class="ystats-header">';
        echo '<a class="btn" data-variant="ghost" data-size="sm" href="' . yourls_esc_attr( yourls_admin_url( 'index.php' ) ) . '">' . yourls_esc_html( StatsI18n::t( '← YOURLS-Admin' ) ) . '</a>';
        echo '<h1>' . yourls_esc_html( StatsI18n::t( 'Insane Statistics' ) ) . '</h1>';
        echo '<div class="ystats-actions">';
        // Sprache erzwingen; "Auto" = Browser entscheidet. stats.js setzt das Cookie und lädt neu.
        $forced = StatsI18n::forced();
        echo '<select id="ystats-lang" class="select ystats-lang" aria-label="' . yourls_esc_attr( StatsI18n::t( 'Sprache' ) ) . '" data-cookie="' . StatsI18n::COOKIE . '">';
        foreach ( [ '' => 'Auto', 'de' => 'DE', 'en' => 'EN' ] as $value => $label ) {
            $title = $value === '' ? ' title="' . yourls_esc_attr( StatsI18n::t( 'Sprache des Browsers' ) ) . '"' : '';
            echo '<option value="' . $value . '"' . ( $value === $forced ? ' selected' : '' ) . $title . '>' . $label . '</option>';
        }
        echo '</select>';
        // Menü "Diagramme" (natives popover); Inhalt baut stats.js aus den Karten, Badge = Zahl ausgeblendeter Karten.
        echo '<button type="button" class="btn" data-variant="outline" data-size="sm" popovertarget="ystats-charts-menu">'
            . yourls_esc_html( StatsI18n::t( 'Diagramme' ) ) . ' <span class="badge" data-variant="secondary" hidden>0</span></button>';
        echo '<div id="ystats-charts-menu" popover class="card ystats-menu"><header><h2 class="card-title">' . yourls_esc_html( StatsI18n::t( 'Sichtbare Diagramme' ) ) . '</h2></header>'
            . '<section class="ystats-menu-groups"></section><footer>'
            . '<button type="button" class="btn" data-variant="outline" data-size="sm" data-visibility="show">' . yourls_esc_html( StatsI18n::t( 'Alle einblenden' ) ) . '</button>'
            . '<button type="button" class="btn" data-variant="ghost" data-size="sm" data-visibility="hide">' . yourls_esc_html( StatsI18n::t( 'Alle ausblenden' ) ) . '</button>'
            . '</footer></div>';
        echo '<button type="button" class="btn" data-variant="outline" data-size="sm" onclick="document.getElementById(\'ystats-settings\').showModal()">' . yourls_esc_html( StatsI18n::t( 'Einstellungen' ) ) . '</button>';
        echo '<button type="button" id="ystats-theme" class="btn" data-variant="outline" data-size="icon-sm" aria-label="' . yourls_esc_attr( StatsI18n::t( 'Dunkles Design' ) ) . '" aria-pressed="false">' . $sun . $moon . '</button>';
        echo '</div></header>';
    }

    /**
     * Filterformular (GET, damit Ansichten verlinkbar sind).
     *
     * @param  array<string, mixed>                          $f       Aktive Filter.
     * @param  string[]                                      $domains Alle Ziel-Domains.
     * @param  array<string, array{name:string, url:string}> $links   Keyword => Name/Ziel (für die
     *                                                                Link-Auswahl).
     * @return void
     */
    private static function filter_form( array $f, array $domains, array $links ): void {
        $opt    = static fn( string $value, string $label, string $current ): string =>
            '<option value="' . yourls_esc_attr( $value ) . '"' . ( $value === $current ? ' selected' : '' ) . '>' . yourls_esc_html( $label ) . '</option>';
        $select = static function ( string $name, string $label, array $options, string $current ) use ( $opt ): string {
            $html = '<div class="field"><label class="label" for="f-' . $name . '">' . yourls_esc_html( $label ) . '</label><select class="select" id="f-' . $name . '" name="' . $name . '">';
            foreach ( $options as $v => $l ) {
                $html .= $opt( (string) $v, (string) $l, $current );
            }
            return $html . '</select></div>';
        };
        $input  = static fn( string $type, string $name, string $label, string $value ): string =>
            '<div class="field"><label class="label" for="f-' . $name . '">' . yourls_esc_html( $label ) . '</label><input class="input" type="' . $type . '" id="f-' . $name . '" name="' . $name . '" value="' . yourls_esc_attr( $value ) . '"></div>';

        echo '<form method="get" class="card ystats-filter"><input type="hidden" name="page" value="' . StatsPlugin::SLUG . '">';
        // Per Diagramm-Klick gesetzte Filter bleiben beim "Anwenden" erhalten (Entfernen über die Chips darunter).
        foreach ( StatsMetrics::DRILL_FILTERS as $key ) {
            if ( ( $f[ $key ] ?? '' ) !== '' ) {
                echo '<input type="hidden" name="' . $key . '" value="' . yourls_esc_attr( $f[ $key ] ) . '">';
            }
        }
        $t = static fn( string $de ): string => StatsI18n::t( $de );
        echo $select( 'range', $t( 'Zeitraum' ), [ 'today' => $t( 'Heute' ), '7d' => $t( 'Letzte 7 Tage' ), '30d' => $t( 'Letzte 30 Tage' ), 'all' => $t( 'Gesamt' ), 'custom' => $t( 'Benutzerdefiniert' ) ], $f['range'] );
        echo $input( 'date', 'start', $t( 'Von' ), $f['start'] );
        echo $input( 'date', 'end', $t( 'Bis' ), $f['end'] );
        echo $select( 'bots', 'Traffic', [ 'human' => $t( 'Human (bereinigt)' ), 'bots' => $t( 'Bots/Link-Previewer' ), 'all' => $t( 'Alle' ) ], $f['bots'] );
        echo $select( 'domain', $t( 'Ziel-Domain' ), [ '' => $t( 'Alle' ) ] + array_combine( $domains, $domains ), $f['domain'] );
        echo self::link_combobox( $links, $f['keyword'] );
        echo '<button type="submit" class="btn" data-variant="primary">' . yourls_esc_html( $t( 'Anwenden' ) ) . '</button></form>';
    }

    /**
     * Query-String der aktuellen Auswahl für Links (Filter entfernen), ohne die genannten Drill-Filter.
     *
     * @param  array<string, mixed> $f       Aktive Filter.
     * @param  string[]             $without Drill-Filter, die weggelassen werden.
     * @return string "?page=insane-statistics&…"
     */
    private static function query( array $f, array $without = [] ): string {
        $q = [ 'page' => StatsPlugin::SLUG, 'range' => $f['range'], 'bots' => $f['bots'] ];
        if ( $f['range'] === 'custom' ) {
            $q += [ 'start' => $f['start'], 'end' => $f['end'] ];
        }
        foreach ( [ 'domain', 'keyword', ...StatsMetrics::DRILL_FILTERS ] as $key ) {
            if ( ( $f[ $key ] ?? '' ) !== '' && ! in_array( $key, $without, true ) ) {
                $q[ $key ] = $f[ $key ];
            }
        }
        return '?' . http_build_query( $q );
    }

    /**
     * Chips für die per Diagramm-Klick gesetzten Filter (je ein Klick entfernt sie) oder, ohne Filter, ein Tipp.
     *
     * @param  array<string, mixed> $f Aktive Filter.
     * @return void
     */
    private static function drill_chips( array $f ): void {
        $labels = [
            'ref'     => 'Referrer',
            'refhost' => 'Referrer-Website',
            'country' => 'Land',
            'device'  => 'Gerätetyp',
            'os'      => 'Betriebssystem',
            'browser' => 'Browser',
        ];
        $active = array_filter( StatsMetrics::DRILL_FILTERS, static fn( $k ) => ( $f[ $k ] ?? '' ) !== '' );
        if ( ! $active ) {
            echo '<p class="ystats-note ystats-tip">' . yourls_esc_html( StatsI18n::t( 'Tipp: Ein Klick auf einen Balken, ein Land auf der Karte oder einen Tag im Kalender schränkt die gesamte Auswertung darauf ein.' ) ) . '</p>';
            return;
        }
        echo '<div class="ystats-chips" role="group" aria-label="' . yourls_esc_attr( StatsI18n::t( 'Aktive Filter' ) ) . '">';
        foreach ( $active as $key ) {
            $value = $key === 'country' ? StatsI18n::country( $f[ $key ] ) : StatsI18n::t( $f[ $key ] );
            $text  = StatsI18n::t( $labels[ $key ] ) . ': ' . $value;
            echo '<a class="badge ystats-chip" data-variant="secondary" href="' . yourls_esc_attr( self::query( $f, [ $key ] ) ) . '" aria-label="'
                . yourls_esc_attr( StatsI18n::t( 'Filter entfernen: %s', $text ) ) . '">' . yourls_esc_html( $text ) . ' <span aria-hidden="true">✕</span></a>';
        }
        if ( count( $active ) > 1 ) {
            echo '<a class="btn" data-variant="ghost" data-size="sm" href="' . yourls_esc_attr( self::query( $f, $active ) ) . '">' . yourls_esc_html( StatsI18n::t( 'Alle Filter entfernen' ) ) . '</a>';
        }
        // Lebenszyklus-Karten und Kalender laufen über das verdichtete Gesamtlog, das kein Land/Referrer/Gerät enthält.
        if ( array_intersect( $active, [ 'ref', 'refhost', 'country', 'device', 'os', 'browser' ] ) ) {
            echo '<span class="ystats-note">' . yourls_esc_html( StatsI18n::t( 'Jahreskalender und Lebenszyklus-Karten (gesamte Laufzeit) berücksichtigen diese Filter nicht.' ) ) . '</span>';
        }
        echo '</div>';
    }

    /**
     * Eine KPI-Karte.
     *
     * @param  string     $label   Titel.
     * @param  string     $value   Formatierter Wert.
     * @param  float|null $trend   Veränderung in % oder null.
     * @param  bool       $inverse true: Anstieg ist schlecht (Bot-Anteil, 0-Klick-Links).
     * @return void
     */
    private static function kpi( string $label, string $value, ?float $trend, bool $inverse = false ): void {
        if ( $trend === null ) {
            $badge = '<span class="badge" data-variant="outline" title="' . yourls_esc_attr( StatsI18n::t( 'Kein Vergleich möglich (Gesamtzeitraum oder Vorperiode = 0)' ) ) . '">—</span>';
        } else {
            $good  = $inverse ? $trend <= 0 : $trend >= 0;
            $badge = sprintf(
                '<span class="badge" data-variant="outline" data-trend="%s" title="%s">%s%s%s</span>',
                $good ? 'good' : 'bad',
                yourls_esc_attr( StatsI18n::t( 'gegenüber Vorperiode' ) ),
                $trend >= 0 ? '▲ +' : '▼ ',
                self::num( $trend, 1 ),
                StatsI18n::pct_suffix()
            );
        }
        echo '<div class="card ystats-kpi"><header><p class="card-description">' . yourls_esc_html( $label ) . '</p><h2 class="card-title">' . $value . '</h2></header><footer>' . $badge . '</footer></div>';
    }

    /**
     * Karte mit Diagramm-Container (oder Leerzustand).
     *
     * @param  string $title     Titel.
     * @param  string $chart     Diagramm-Schlüssel für stats.js (series, heatmap, decay,
     *                           dist:<key>).
     * @param  bool   $has_data  false → Hinweis statt
     *                           Diagramm.
     * @param  string $css_class Zusatzklasse (z. B. "wide").
     * @param  string $note      HTML unter dem Diagramm (bereits escaped).
     * @param  int    $rows      Anzahl Balken (bestimmt die Höhe bei
     *                           Verteilungen).
     * @param  string $src       URL nachzuladender Daten (Weltkarte), sonst leer.
     * @return void
     */
    private static function chart_card( string $title, string $chart, bool $has_data, string $css_class = '', string $note = '', int $rows = 0, string $src = '' ): void {
        $body = $has_data
            ? sprintf(
                '<div class="ystats-chart" data-chart="%s" role="img" aria-label="%s"%s%s></div>',
                yourls_esc_attr( $chart ),
                yourls_esc_attr( StatsI18n::t( 'Diagramm: %s', $title ) ),
                $rows ? ' style="--rows:' . $rows . '"' : '',
                $src !== '' ? ' data-src="' . yourls_esc_attr( $src ) . '"' : ''
            ) . ( $note !== '' ? '<p class="ystats-note">' . $note . '</p>' : '' )
            : self::empty();
        self::card( $title, $body, $css_class, $chart );
    }

    /**
     * Basecoat-Karte mit Titel, Verschiebe-Griff und fertigem HTML.
     *
     * Die ID (data-card) ist sprachunabhängig und identifiziert die Karte für die gespeicherte Anordnung (stats.js).
     *
     * @param  string $title     Titel.
     * @param  string $html      Inhalt (bereits escaped).
     * @param  string $css_class Zusatzklasse.
     * @param  string $id        Stabile Karten-ID; Diagramm-Karten nutzen ihren
     *                           Diagramm-Schlüssel.
     * @return void
     */
    private static function card( string $title, string $html, string $css_class = '', string $id = '' ): void {
        $grip    = '<svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="currentColor"><circle cx="9" cy="5" r="1.6"/><circle cx="15" cy="5" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="19" r="1.6"/><circle cx="15" cy="19" r="1.6"/></svg>';
        $cross   = '<svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';
        $actions = '<div class="card-action ystats-card-actions">'
            . '<button type="button" class="btn ystats-drag" data-variant="ghost" data-size="icon-sm" aria-label="'
            . yourls_esc_attr( StatsI18n::t( '„%s“ verschieben (ziehen oder Pfeiltasten)', $title ) ) . '">' . $grip . '</button>'
            . '<button type="button" class="btn ystats-hide" data-variant="ghost" data-size="icon-sm" aria-label="'
            . yourls_esc_attr( StatsI18n::t( '„%s“ ausblenden', $title ) ) . '" title="' . yourls_esc_attr( StatsI18n::t( 'Ausblenden' ) ) . '">' . $cross . '</button>'
            . '</div>';
        echo '<article class="card ' . yourls_esc_attr( $css_class ) . '" data-card="' . yourls_esc_attr( $id ) . '" data-group="' . self::group( $id ) . '"><header><h3 class="card-title">'
            . yourls_esc_html( $title ) . '</h3>' . $actions . '</header><section>' . $html . '</section></article>';
    }

    /**
     * Gruppe einer Karte fürs Menü "Diagramme" (siehe GROUPS).
     *
     * @param  string $id Karten-ID.
     * @return string time | origin | links | tech
     */
    private static function group( string $id ): string {
        foreach ( self::GROUPS as $pattern => $group ) {
            if ( $pattern === $id || ( str_ends_with( $pattern, '*' ) && str_starts_with( $id, rtrim( $pattern, '*' ) ) ) ) {
                return $group;
            }
        }
        return 'links';
    }

    /**
     * Trending-Links als Tabelle.
     *
     * @param  array<string, array{last24:int, avg:float, ratio:float, spark:int[]}> $bursts Ergebnis von StatsMetrics::bursts().
     * @param  array<string, array<string, mixed>>                                   $links  Links nach Keyword.
     * @return string
     */
    private static function bursts( array $bursts, array $links ): string {
        if ( ! $bursts ) {
            return self::empty( StatsI18n::t( 'Aktuell keine Ausreißer.' ) );
        }
        $rows = '';
        foreach ( $bursts as $kw => $b ) {
            $rows .= '<tr><td>' . self::link( (string) $kw, $links ) . '</td><td>' . $b['last24'] . '</td><td>' . self::num( $b['avg'], 1 ) . '</td><td>' . self::num( $b['ratio'], 1 ) . '×</td><td>' . self::spark( $b['spark'] ) . '</td></tr>';
        }
        // Fünfte Spalte (Mini-Verlauf) lässt sich per Umschalter in der Karte ausblenden (stats.js, CSS).
        return self::table( [ 'Link', '24 h', StatsI18n::t( 'Ø/Tag' ), StatsI18n::t( 'Faktor' ), StatsI18n::t( '7 Tage' ) ], $rows );
    }

    /**
     * Mini-Verlauf (Sparkline) als Inline-SVG.
     *
     * @param  int[] $values Werte, ältester zuerst (mindestens zwei).
     * @return string
     */
    private static function spark( array $values ): string {
        $max    = max( 1, ...$values );
        $step   = 68 / max( 1, count( $values ) - 1 );
        $points = [];
        foreach ( array_values( $values ) as $i => $v ) {
            $points[] = round( 1 + $i * $step, 1 ) . ',' . round( 19 - $v / $max * 18, 1 );
        }
        return '<svg class="ystats-spark" viewBox="0 0 70 20" width="70" height="20" role="img" aria-label="'
            . yourls_esc_attr( implode( ', ', $values ) ) . '"><polyline points="' . implode( ' ', $points ) . '" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" stroke-linecap="round"/></svg>';
    }

    /**
     * Kreuzauswertungen für stats.js: Anteile je Zeile (Gerät bzw. Referrer-Gruppe) plus absolute Zahlen.
     *
     * @param         array<string, mixed> $cross Ergebnis von StatsMetrics::cross() (devices, device_hour, referrer_device).
     * @phpstan-param array{devices:string[], device_hour:array<string, int[]>, referrer_device:array<string, array<string, int>>} $cross
     * @return        array<string, mixed>
     */
    private static function cross_data( array $cross ): array {
        $hour = [];
        foreach ( array_values( $cross['device_hour'] ) as $row => $hours ) {
            $sum = array_sum( $hours );
            foreach ( $hours as $h => $n ) {
                $hour[] = [ $h, $row, $sum ? round( $n / $sum * 100, 2 ) : 0, $n, $sum ];
            }
        }
        $ref = [];
        foreach ( $cross['referrer_device'] as $group => $by_device ) {
            $sum   = array_sum( $by_device );
            $ref[] = [
                'name'   => StatsI18n::t( (string) $group ),
                'total'  => $sum,
                'shares' => array_map( static fn( $d ) => [ round( ( $by_device[ $d ] ?? 0 ) / $sum * 100, 2 ), $by_device[ $d ] ?? 0 ], $cross['devices'] ),
            ];
        }
        return [
            'deviceKeys' => $cross['devices'],
            'devices'    => array_map( static fn( $d ) => StatsI18n::t( $d ), $cross['devices'] ),
            'hour'       => $hour,
            'ref'        => $ref,
            'min'        => StatsMetrics::CROSS_MIN_CLICKS,
        ];
    }

    /**
     * Kreuzauswertungen: Gerät × Tageszeit und Referrer-Gruppe × Gerät.
     *
     * @param  array<string, mixed> $cross Ergebnis von cross_data().
     * @return void
     */
    private static function cross_cards( array $cross ): void {
        $has  = $cross['devices'] !== [];
        $grey = StatsI18n::t( 'Grau = weniger als %d Klicks, zu wenig für eine Aussage.', StatsMetrics::CROSS_MIN_CLICKS );
        self::chart_card(
            StatsI18n::t( 'Gerät × Tageszeit' ),
            'crossHour',
            $has,
            'wide',
            yourls_esc_html( StatsI18n::t( 'Anteil der Klicks je Gerätetyp nach Stunde (Ortszeit): Jede Zeile ergibt 100 %, so werden Unterschiede im Verhalten sichtbar – nicht nur, welches Gerät häufiger ist.' ) . ' ' . $grey ),
            count( $cross['devices'] )
        );
        self::chart_card(
            StatsI18n::t( 'Referrer × Gerät' ),
            'crossRef',
            $has,
            'wide',
            yourls_esc_html( StatsI18n::t( 'Geräte-Mix je Herkunft: Jeder Balken ergibt 100 %.' ) . ' ' . $grey ),
            count( $cross['ref'] )
        );
    }

    /**
     * Jahreskalender: Klicks pro Tag als Kalender-Heatmap; Auswahl rollierende 12 Monate oder Kalenderjahr.
     *
     * @param  array{days:array<string, int>, years:int[], max:int} $cal Kalenderdaten aus StatsMetrics::lifecycle().
     * @return void
     */
    private static function calendar_card( array $cal ): void {
        $options = '<option value="last">' . yourls_esc_html( StatsI18n::t( 'Letzte 12 Monate' ) ) . '</option>';
        foreach ( $cal['years'] as $year ) {
            $options .= '<option value="' . $year . '">' . $year . '</option>';
        }
        $note = '<label class="ystats-cal-range">' . yourls_esc_html( StatsI18n::t( 'Ansicht' ) )
            . ' <select class="select" id="ystats-cal-range">' . $options . '</select></label> '
            . yourls_esc_html( StatsI18n::t( 'Jedes Kästchen = ein Tag; je dunkler, desto mehr Klicks. Gilt für die gesamte Laufzeit, unabhängig vom gewählten Zeitraum oben.' ) );
        self::chart_card( StatsI18n::t( 'Jahreskalender' ), 'calendar', $cal['max'] > 0, 'wide', $note );
    }

    /**
     * Hinweis unter dem Diagramm "Top-Referrer (Websites)": was nicht gezeigt wird.
     *
     * @param  array{hosts:array<string, mixed>, none:int, distinct:int, referred:int} $rh Ergebnis von StatsMetrics::referrer_hosts().
     * @return string
     */
    private static function referrer_note( array $rh ): string {
        $parts = [ StatsI18n::t( 'Anteile beziehen sich auf Klicks mit Referrer.' ) ];
        if ( $rh['none'] > 0 ) {
            $parts[] = StatsI18n::t( '%s Klicks ohne Referrer (direkt) sind nicht enthalten.', self::num( $rh['none'] ) );
        }
        if ( $rh['distinct'] > count( $rh['hosts'] ) ) {
            $parts[] = StatsI18n::t( 'Gezeigt: %1$d von %2$s Websites.', count( $rh['hosts'] ), self::num( $rh['distinct'] ) );
        }
        return implode( ' ', $parts );
    }

    /**
     * Konzentration (Pareto) und Lebenszyklus: Zeit bis zum ersten Klick, ruhende Links, Evergreens.
     *
     * @param  array<string, mixed> $r Ergebnis von StatsMetrics::compute() inkl. lifecycle.
     * @return void
     */
    private static function lifecycle_cards( array $r ): void {
        $pa   = $r['pareto'];
        $note = $pa['links_for_80'] === null ? '' : yourls_esc_html(
            StatsI18n::t(
                '%1$s der Links bringen 80 %% der Klicks; die Top 10 %% der Links bringen %2$s.',
                self::pct( $pa['links_for_80'] ),
                self::pct( $pa['top10_share'] )
            )
        );
        self::chart_card( StatsI18n::t( 'Konzentration der Klicks' ), 'pareto', $pa['curve'] !== [], '', $note );

        $lc       = $r['lifecycle'];
        $lifetime = ' ' . StatsI18n::t( '(gesamte Laufzeit)' );
        self::chart_card(
            StatsI18n::t( 'Zeit bis zum ersten Klick' ) . $lifetime,
            'dist:first_click',
            array_sum( $lc['first_click'] ) > 0,
            '',
            $lc['first_click_median'] === null ? '' : yourls_esc_html( StatsI18n::t( 'Median: %s', self::duration( $lc['first_click_median'] ) ) ),
            count( $lc['first_click'] )
        );

        $title = StatsI18n::t( 'Ruhende Links (seit %d Tagen kein Klick)', StatsMetrics::DORMANT_DAYS );
        if ( $lc['dormant_count'] === 0 ) {
            self::card( $title, self::empty( StatsI18n::t( 'Keine ruhenden Links – jeder Link mit Klicks wurde in diesem Zeitraum noch geklickt.' ) ), '', 'dist:dormant' );
        } else {
            self::chart_card( $title, 'dist:dormant', true, '', yourls_esc_html( StatsI18n::t( '%s Links ruhen. Balken = Klicks insgesamt, Tooltip = letzter Klick.', self::num( $lc['dormant_count'] ) ) ), count( $lc['dormant'] ) );
        }

        $title = StatsI18n::t( 'Evergreens (Klicks in jedem der letzten %d Monate)', StatsMetrics::EVERGREEN_MONTHS );
        if ( $lc['evergreen_count'] === 0 ) {
            self::card( $title, self::empty( StatsI18n::t( 'Kein Link wurde in jedem der letzten Monate geklickt.' ) ), '', 'dist:evergreen' );
        } else {
            self::chart_card( $title, 'dist:evergreen', true, '', yourls_esc_html( StatsI18n::t( '%s Evergreens. Balken = Klicks in diesen Monaten, Tooltip = Klicks je Monat.', self::num( $lc['evergreen_count'] ) ) ), count( $lc['evergreen'] ) );
        }
    }

    /**
     * Gewinner und Verlierer gegenüber der Vorperiode; ohne Vorperiode (Gesamtzeitraum) eine Hinweiskarte.
     *
     * @param  array<string, mixed>|null $movers Ergebnis von StatsMetrics::movers() oder null.
     * @param  array<string, mixed>      $data   Diagrammdaten (für die Zeilenzahl).
     * @return void
     */
    private static function movers_cards( ?array $movers, array $data ): void {
        if ( null === $movers ) {
            self::card( StatsI18n::t( 'Gewinner & Verlierer' ), self::empty( StatsI18n::t( 'Für den Gesamtzeitraum gibt es keine Vorperiode zum Vergleich.' ) ), '', 'dist:movers_up' );
            return;
        }
        $note = yourls_esc_html( StatsI18n::t( 'Veränderung der Klicks gegenüber der Vorperiode: Gewinner grün, Verlierer rot; Tooltip = Klicks vorher und jetzt.' ) );
        self::chart_card( StatsI18n::t( 'Gewinner & Verlierer' ), 'dist:movers', $data['dist']['movers'] !== [], '', $note, count( $data['dist']['movers'] ) );
    }

    /**
     * Fediverse-Reichweite: drei Diagramme mit Zusammenfassung, oder eine Hinweiskarte ohne Daten.
     *
     * @param  array<string, mixed> $fedi Ergebnis von StatsMetrics::fediverse().
     * @param  array<string, mixed> $data Diagrammdaten (für die Zeilenzahl).
     * @return void
     */
    private static function fediverse_cards( array $fedi, array $data ): void {
        if ( $fedi['instances'] === 0 ) {
            self::card( StatsI18n::t( 'Fediverse-Reichweite' ), self::empty( StatsI18n::t( 'Keine Vorschau-Abrufe von Fediverse-Instanzen im Zeitraum. Wird ein Kurzlink z. B. auf Mastodon geteilt, ruft jede Instanz, die den Beitrag anzeigt, einmal die Vorschau ab – hier erscheint dann, wie weit sich der Link verbreitet hat.' ) ), 'wide', 'fediverse' );
            return;
        }
        $summary = yourls_esc_html(
            StatsI18n::t(
                '%1$s Instanzen haben Vorschauen von %2$s Links abgerufen (%3$s Abrufe).',
                self::num( $fedi['instances'] ),
                self::num( $fedi['links'] ),
                self::num( $fedi['fetches'] )
            )
        );
        $rows    = static fn( string $key ): int => count( $data['dist'][ $key ] );
        self::chart_card( StatsI18n::t( 'Links nach Fediverse-Reichweite' ), 'dist:fedi_links', true, '', $summary, $rows( 'fedi_links' ) );
        self::chart_card( StatsI18n::t( 'Top-Instanzen' ), 'dist:fedi_instances', true, '', yourls_esc_html( StatsI18n::t( 'Anzahl Links, deren Vorschau die Instanz abgerufen hat.' ) ), $rows( 'fedi_instances' ) );
        self::chart_card( StatsI18n::t( 'Fediverse-Software' ), 'dist:fedi_software', true, '', yourls_esc_html( StatsI18n::t( 'Anzahl Instanzen je Server-Software.' ) ), $rows( 'fedi_software' ) );
    }

    /**
     * Link-Hygiene: nicht-2xx-Status, sortiert nach Klickzähler.
     *
     * @param  array<string, int|string>           $status Keyword => HTTP-Status oder 'tls'.
     * @param  array<string, array<string, mixed>> $links  Gefilterte Links.
     * @return string
     */
    private static function hygiene( array $status, array $links ): string {
        if ( ! $status ) {
            return self::empty( StatsI18n::t( 'Keine Statusdaten vorhanden. Ein Link-Checker kann sie über den Filter „stats_link_status“ liefern.' ) );
        }
        $problems = [];
        foreach ( array_intersect_key( $status, $links ) as $kw => $s ) {
            $label = match ( true ) {
                ! is_numeric( $s )                       => 'TLS/Verbindung',
                in_array( (int) $s, [ 404, 410 ], true ) => 'Nicht gefunden/Gelöscht',
                $s >= 500                                => 'Serverfehler',
                $s >= 400                                => 'Clientfehler',
                $s >= 300                                => 'Redirect',
                default                                  => null,
            };
            if ( $label !== null ) {
                $problems[ $kw ] = [ $s, StatsI18n::t( $label ), $links[ $kw ]['clicks'] ];
            }
        }
        if ( ! $problems ) {
            return self::empty( StatsI18n::t( 'Alle geprüften Ziele antworten mit 2xx.' ) );
        }
        uasort( $problems, static fn( $a, $b ) => $b[2] <=> $a[2] );
        $rows = '';
        foreach ( $problems as $kw => [ $s, $label, $clicks ] ) {
            $rows .= '<tr><td>' . self::link( (string) $kw, $links ) . '</td><td>' . yourls_esc_html( (string) $s ) . '</td><td>' . yourls_esc_html( $label ) . '</td><td>' . self::num( $clicks ) . '</td></tr>';
        }
        return self::table( [ 'Link', 'Status', StatsI18n::t( 'Problem' ), StatsI18n::t( 'Klicks' ) ], $rows );
    }

    /**
     * Basecoat-Tabelle.
     *
     * @param  string[] $head Spaltentitel.
     * @param  string   $rows Fertige <tr>-Zeilen.
     * @return string
     */
    private static function table( array $head, string $rows ): string {
        return '<div class="table-container"><table class="table"><thead><tr><th>' . implode( '</th><th>', array_map( 'yourls_esc_html', $head ) ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table></div>';
    }

    /**
     * Popup mit allen einzelnen Referrer-Websites (Suche, Gruppe, Klicks, Anteil); ein Klick auf eine Zeile filtert darauf (stats.js).
     * Ohne Referrer-Klicks wird kein Dialog ausgegeben.
     *
     * @param  array{hosts:array<string, mixed>, all:array<string, array{n:int, group:string}>, none:int, distinct:int, referred:int} $rh Ergebnis von StatsMetrics::referrer_hosts().
     * @return void
     */
    private static function referrer_dialog( array $rh ): void {
        if ( ! $rh['all'] ) {
            return;
        }
        $t    = static fn( string $de ): string => yourls_esc_html( StatsI18n::t( $de ) );
        $rows = '';
        foreach ( $rh['all'] as $host => $h ) {
            $host  = (string) $host;
            $rows .= '<tr data-host="' . yourls_esc_attr( $host ) . '"><td><button type="button" class="btn" data-variant="link" data-host="' . yourls_esc_attr( $host ) . '">' . yourls_esc_html( $host ) . '</button></td>'
                . '<td>' . yourls_esc_html( StatsI18n::t( $h['group'] ) ) . '</td><td class="ystats-num">' . self::num( $h['n'] ) . '</td><td class="ystats-num">' . self::pct( $h['n'] / max( 1, $rh['referred'] ) * 100 ) . '</td></tr>';
        }
        echo '<dialog id="ystats-referrers" class="dialog ystats-settings-dialog" aria-labelledby="ystats-referrers-title" onclick="if (event.target === this) this.close()"><div>';
        echo '<header><h2 id="ystats-referrers-title">' . $t( 'Alle Referrer-Websites' ) . '</h2><p>' . yourls_esc_html( self::referrer_note( $rh ) ) . '</p></header>';
        echo '<section class="ystats-ref">';
        echo '<div class="field"><input type="search" class="input" id="ystats-ref-search" placeholder="' . yourls_esc_attr( StatsI18n::t( 'Website oder Gruppe suchen …' ) ) . '" aria-label="' . yourls_esc_attr( StatsI18n::t( 'Website oder Gruppe suchen …' ) ) . '"></div>';
        echo '<div class="ystats-ref-list"><table class="table"><thead><tr><th>' . $t( 'Website' ) . '</th><th>' . $t( 'Gruppe' ) . '</th><th class="ystats-num">' . $t( 'Klicks' ) . '</th><th class="ystats-num">' . $t( 'Anteil' ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table>'
            . '<p class="ystats-empty" id="ystats-ref-none" hidden>' . $t( 'Keine Treffer.' ) . '</p></div>';
        echo '<p class="ystats-note">' . $t( 'Klick auf eine Website: Auswertung darauf filtern.' ) . '</p>';
        echo '</section>';
        echo '<footer><button type="button" class="btn" data-variant="outline" onclick="this.closest(\'dialog\').close()">' . $t( 'Schließen' ) . '</button></footer>';
        echo '<button type="button" class="btn" data-variant="ghost" data-size="icon-sm" aria-label="' . $t( 'Schließen' ) . '" onclick="this.closest(\'dialog\').close()">✕</button>';
        echo '</div></dialog>';
    }

    /**
     * Einstellungen (Bot-Liste, eigene Domains) als Basecoat-Dialog.
     *
     * @param  string[] $bots        Bot-Muster.
     * @param  string[] $own_hosts   Eigene Domains.
     * @param  string[] $exclude_ips Ausgeschlossene IP-Adressen.
     * @return void
     */
    private static function settings( array $bots, array $own_hosts, array $exclude_ips = [] ): void {
        $t     = static fn( string $de ): string => yourls_esc_html( StatsI18n::t( $de ) );
        $close = 'onclick="this.closest(\'dialog\').close()"';
        echo '<dialog id="ystats-settings" class="dialog ystats-settings-dialog" aria-labelledby="ystats-settings-title" onclick="if (event.target === this) this.close()"><div>';
        echo '<header><h2 id="ystats-settings-title">' . $t( 'Einstellungen' ) . '</h2></header>';
        echo '<section class="ystats-settings">';

        // Gruppe 1: Auswertung – wird auf dem Server gespeichert und gilt für alle Nutzer.
        echo '<form method="post" id="ystats-settings-form"><fieldset>';
        echo '<legend>' . $t( 'Auswertung' ) . '</legend><p class="ystats-note">' . $t( 'Gilt für alle Nutzer dieser Installation und wird auf dem Server gespeichert.' ) . '</p>';
        yourls_nonce_field( 'stats_settings' );
        echo '<div class="field"><label class="label" for="s-bots">' . $t( 'Bots und Link-Previews' ) . '</label>'
            . '<textarea class="textarea" id="s-bots" name="bot_patterns" rows="7" aria-describedby="s-bots-help">' . yourls_esc_html( implode( "\n", $bots ) ) . '</textarea>'
            . '<p class="ystats-note" id="s-bots-help">' . $t( 'Ein Muster pro Zeile. Ein Klick zählt als Bot, wenn sein User-Agent das Muster enthält (Groß-/Kleinschreibung egal).' ) . '</p>'
            . '<button type="button" class="btn" data-variant="ghost" data-size="sm" id="ystats-reset-bots" data-default="' . yourls_esc_attr( implode( "\n", StatsClassifier::DEFAULT_BOTS ) ) . '">' . $t( 'Standardliste wiederherstellen' ) . '</button></div>';
        echo '<div class="field"><label class="label" for="s-hosts">' . $t( 'Eigene Domains' ) . '</label>'
            . '<textarea class="textarea" id="s-hosts" name="own_hosts" rows="2" aria-describedby="s-hosts-help">' . yourls_esc_html( implode( "\n", $own_hosts ) ) . '</textarea>'
            . '<p class="ystats-note" id="s-hosts-help">' . $t( 'Eine Domain pro Zeile. Klicks von diesen Seiten erscheinen in der Referrer-Gruppe „Eigene Domains“.' ) . '</p></div>';
        echo '<div class="field"><label class="label" for="s-ips">' . $t( 'Eigene IP-Adressen ausschließen' ) . '</label>'
            . '<textarea class="textarea" id="s-ips" name="exclude_ips" rows="2" aria-describedby="s-ips-help">' . yourls_esc_html( implode( "\n", $exclude_ips ) ) . '</textarea>'
            . '<p class="ystats-note" id="s-ips-help">' . $t( 'Eine IP-Adresse pro Zeile (IPv4 oder IPv6, exakt). Klicks von diesen Adressen fließen in keine Auswertung ein, z. B. eigene Testklicks.' ) . '</p></div>';
        echo '<div class="ystats-settings-actions"><button type="submit" name="stats_settings" value="1" class="btn" data-variant="primary">' . $t( 'Speichern' ) . '</button></div>';
        echo '</fieldset></form>';

        // Gruppe 2: Dieser Browser – liegt nur im localStorage, daher eigener Knopf statt Formularfeld.
        echo '<fieldset><legend>' . $t( 'Gemerkte Ansicht' ) . '</legend><p class="ystats-note">' . $t( 'Diese Seite merkt sich in diesem Browser (nicht auf dem Server):' ) . '</p>'
            . '<ul class="ystats-note"><li>' . $t( 'Anordnung und Sichtbarkeit der Karten' ) . '</li><li>' . $t( 'Gewählte Ansicht je Diagramm (Balken, Torte …)' ) . '</li><li>' . $t( 'Zuletzt angewendete Filter' ) . '</li></ul>'
            . '<p class="ystats-note">' . $t( 'Zurücksetzen stellt für alles die Standardansicht wieder her; die Seite lädt dabei neu. Die Einstellungen oben sind davon nicht betroffen.' ) . '</p>'
            . '<div class="ystats-settings-actions"><button type="button" class="btn" data-variant="outline" id="ystats-reset-order">' . $t( 'Gemerkte Ansicht zurücksetzen' ) . '</button></div></fieldset>';
        echo '</section>';
        echo '<footer><button type="button" class="btn" data-variant="outline" ' . $close . '>' . $t( 'Schließen' ) . '</button></footer>';
        echo '<button type="button" class="btn" data-variant="ghost" data-size="icon-sm" aria-label="' . $t( 'Schließen' ) . '" ' . $close . '>✕</button>';
        echo '</div></dialog>';
    }

    /**
     * Link-Auswahl mit Suche (Basecoat-Combobox). Gesucht wird in Titel, Kurz-URL und Ziel-URL.
     *
     * Wert landet im versteckten Feld "keyword"; leer (✕) = alle Links. Ohne JavaScript bleibt nur das
     * versteckte Feld übrig, der Filter funktioniert dann wie zuvor über die URL.
     *
     * @param  array<string, array{name:string, url:string}> $links   Keyword => Name/Ziel, nach Name sortiert.
     * @param  string                                        $current Gewähltes Keyword.
     * @return string
     */
    private static function link_combobox( array $links, string $current ): string {
        $chevron = '<svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>';
        $cross   = '<svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';

        $options = '';
        foreach ( $links as $kw => $link ) {
            $options .= sprintf(
                '<div role="option" data-value="%s" data-label="%s" data-keywords="%s"%s>%s<small>%s</small></div>',
                yourls_esc_attr( (string) $kw ),
                yourls_esc_attr( $link['name'] ),
                yourls_esc_attr( $kw . ' ' . StatsClassifier::host( $link['url'] ) ),
                (string) $kw === $current ? ' aria-selected="true"' : '',
                yourls_esc_html( $link['name'] ),
                yourls_esc_html( (string) $kw )
            );
        }
        $value = isset( $links[ $current ] ) ? $current : '';
        $t     = static fn( string $de ): string => yourls_esc_attr( StatsI18n::t( $de ) );

        return '<div class="field ystats-link"><label class="label" for="f-keyword">Link</label>'
            . '<div id="f-link" class="combobox" data-auto-highlight="true">'
            . '<div class="input-group"><input type="text" id="f-keyword" role="combobox" placeholder="' . $t( 'Alle Links – suchen …' ) . '" title="' . $t( 'Suche in Titel, Kurz-URL und Domain' ) . '" autocomplete="off" autocorrect="off" spellcheck="false" aria-autocomplete="list" aria-expanded="false" aria-controls="f-link-listbox">'
            . '<span role="group" data-align="inline-end">'
            . '<button type="button" data-clear aria-label="' . $t( 'Auswahl löschen (alle Links)' ) . '">' . $cross . '</button>'
            . '<button type="button" class="btn" data-variant="ghost" data-size="icon-xs" aria-label="' . $t( 'Liste öffnen' ) . '" aria-haspopup="listbox" aria-expanded="false" aria-controls="f-link-listbox">' . $chevron . '</button>'
            . '</span></div>'
            . '<div id="f-link-popover" data-popover aria-hidden="true"><div role="listbox" id="f-link-listbox" aria-orientation="vertical" data-empty="' . $t( 'Kein Link gefunden.' ) . '">' . $options . '</div></div>'
            . '<input type="hidden" name="keyword" value="' . yourls_esc_attr( $value ) . '">'
            . '</div></div>';
    }

    /**
     * Optionen für die Link-Auswahl: Keyword => Name, nach Name sortiert.
     *
     * Gleiche Namen bekommen die Kurz-URL angehängt, damit die Einträge unterscheidbar bleiben.
     *
     * @param  array<string, array<string, mixed>> $links Alle Links nach Keyword.
     * @return array<string, array{name:string, url:string}>
     */
    private static function link_options( array $links ): array {
        $names = [];
        foreach ( array_keys( $links ) as $kw ) {
            $names[ (string) $kw ] = self::display_name( (string) $kw, $links );
        }
        $counts = array_count_values( $names );
        foreach ( $names as $kw => $name ) {
            if ( $counts[ $name ] > 1 ) {
                $names[ $kw ] = "$name · $kw";
            }
        }
        natcasesort( $names );
        $out = [];
        foreach ( $names as $kw => $name ) {
            $out[ (string) $kw ] = [ 'name' => $name, 'url' => (string) $links[ $kw ]['url'] ];
        }
        return $out;
    }

    /**
     * Lesbarer Name eines Links: Seitentitel, sonst Domain + Pfad des Ziels, sonst das Keyword.
     *
     * @param  string                              $kw    Keyword.
     * @param  array<string, array<string, mixed>> $links Links nach Keyword.
     * @return string
     */
    private static function display_name( string $kw, array $links ): string {
        $title = trim( (string) ( $links[ $kw ]['title'] ?? '' ) );
        $url   = (string) ( $links[ $kw ]['url'] ?? '' );
        if ( $title !== '' && $title !== $url ) {
            return $title;
        }
        $short = preg_replace( '#^[a-z][a-z0-9+.-]*://(www\.)?#i', '', $url ) ?? $url;
        return $short !== '' ? rtrim( $short, '/' ) : $kw;
    }

    /**
     * Link mit lesbarem Namen zur YOURLS-Infoseite; Ziel-URL und Kurz-URL im Tooltip.
     *
     * @param  string                              $kw    Keyword.
     * @param  array<string, array<string, mixed>> $links Links nach Keyword.
     * @return string
     */
    private static function link( string $kw, array $links ): string {
        $tip = ( $links[ $kw ]['url'] ?? '' ) . ' · ' . yourls_link( $kw );
        return '<a href="' . yourls_esc_attr( yourls_link( $kw ) . '+' ) . '" title="' . yourls_esc_attr( $tip ) . '">' . yourls_esc_html( self::display_name( $kw, $links ) ) . '</a>';
    }

    /**
     * Platzhalter für leere Datenmengen.
     *
     * @param  string $text Hinweis.
     * @return string
     */
    private static function empty( string $text = '' ): string {
        return '<p class="ystats-empty">' . yourls_esc_html( $text !== '' ? $text : StatsI18n::t( 'Keine Daten für diese Auswahl.' ) ) . '</p>';
    }

    /**
     * Zahl im Format der aktiven Sprache.
     *
     * @param  float|int $n        Zahl.
     * @param  int       $decimals Nachkommastellen.
     * @return string
     */
    private static function num( float|int $n, int $decimals = 0 ): string {
        return StatsI18n::num( $n, $decimals );
    }

    /**
     * Prozentwert.
     *
     * @param  float|null $n Prozent.
     * @return string
     */
    private static function pct( ?float $n ): string {
        return $n === null ? '—' : self::num( $n, 1 ) . StatsI18n::pct_suffix();
    }

    /**
     * Sekunden lesbar (min/h/Tage).
     *
     * @param  int|null $s Sekunden.
     * @return string
     */
    private static function duration( ?int $s ): string {
        return match ( true ) {
            $s === null    => '—',
            $s < 3600      => self::num( $s / 60, 0 ) . ' min',
            $s < 2 * 86400 => self::num( $s / 3600, 1 ) . ' h',
            default        => self::num( $s / 86400, 1 ) . ' ' . StatsI18n::t( 'Tage' ),
        };
    }
}
