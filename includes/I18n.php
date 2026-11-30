<?php
/**
 * Zweisprachigkeit (Deutsch/Englisch) der Statistikseite. Sprache: per Dropdown erzwungen (Cookie "ystats_lang"),
 * sonst wählt der Browser (Accept-Language).
 *
 * Quelltexte sind deutsch; EN übersetzt sie. Fehlt eine Übersetzung, erscheint der deutsche Text.
 * Werte aus Metrics/Classifier (z. B. "Unbekannt", "Suchmaschinen") bleiben intern deutsch und werden
 * erst bei der Ausgabe übersetzt, damit Logik und Tests sprachunabhängig sind.
 */

/**
 * Zweisprachigkeit der Statistikseite (Deutsch/Englisch).
 */
final class StatsI18n {

    /** Unterstützte Sprachen; die erste ist der Fallback für alle anderen Browser-Sprachen. */
    public const LANGS = [ 'en', 'de' ];

    /** Cookie mit der erzwungenen Sprache (de|en); fehlt er, entscheidet der Browser. */
    public const COOKIE = 'ystats_lang';

    /**
     * Aktive Sprache, beim ersten Zugriff ermittelt.
     *
     * @var string|null
     */
    private static ?string $lang = null;

    private const EN = [
        // Seite & Kopf.
        'Statistik'                                        => 'Statistics',
        'Statistik – YOURLS'                               => 'Statistics – YOURLS',
        'Statistik & Analyse'                              => 'Statistics & Analytics',
        '← YOURLS-Admin'                                   => '← YOURLS admin',
        'Einstellungen'                                    => 'Settings',
        'Dunkles Design'                                   => 'Dark theme',
        'Helles Design'                                    => 'Light theme',
        'Einstellungen gespeichert.'                       => 'Settings saved.',
        'Sprache'                                          => 'Language',
        'Sprache des Browsers'                             => 'Browser language',
        // Filter.
        'Zeitraum'                                         => 'Period',
        'Heute'                                            => 'Today',
        'Letzte 7 Tage'                                    => 'Last 7 days',
        'Letzte 30 Tage'                                   => 'Last 30 days',
        'Gesamt'                                           => 'All time',
        'Benutzerdefiniert'                                => 'Custom',
        'Von'                                              => 'From',
        'Bis'                                              => 'To',
        'Human (bereinigt)'                                => 'Human (filtered)',
        'Bots/Link-Previewer'                              => 'Bots/link previews',
        'Alle'                                             => 'All',
        'Ziel-Domain'                                      => 'Target domain',
        'Anwenden'                                         => 'Apply',
        'Alle Links – suchen …'                            => 'All links – search …',
        'Suche in Titel, Kurz-URL und Domain'              => 'Searches title, short URL and domain',
        'Auswahl löschen (alle Links)'                     => 'Clear selection (all links)',
        'Liste öffnen'                                     => 'Open list',
        'Kein Link gefunden.'                              => 'No link found.',
        // KPIs.
        'Kennzahlen'                                       => 'Key figures',
        'Kurzlinks gesamt'                                 => 'Short links total',
        'Neue Kurzlinks'                                   => 'New short links',
        'Klicks'                                           => 'Clicks',
        'Unique Clicks (geschätzt)'                        => 'Unique clicks (estimated)',
        'Links mit 0 Klicks'                               => 'Links with 0 clicks',
        'Bot-Anteil'                                       => 'Bot share',
        'Kein Vergleich möglich (Gesamtzeitraum oder Vorperiode = 0)' => 'No comparison possible (all time, or previous period = 0)',
        'gegenüber Vorperiode'                             => 'vs. previous period',
        // Diagramme.
        'Diagramm: %s'                                     => 'Chart: %s',
        'Klicks pro Tag (Human & Bot, unabhängig vom Traffic-Filter)' => 'Clicks per day (human & bot, independent of the traffic filter)',
        'Klicks pro Woche (Human & Bot, unabhängig vom Traffic-Filter)' => 'Clicks per week (human & bot, independent of the traffic filter)',
        'Herkunft der Klicks'                              => 'Where clicks come from',
        'Mausrad/Ziehen zum Zoomen und Verschieben. Sehr kleine Staaten fehlen auf der Karte, stehen aber im Diagramm „Länder“.' => 'Scroll/drag to zoom and pan. Very small countries are missing from the map but appear in the “Countries” chart.',
        'Ohne Länderzuordnung: %s Klicks.'                 => 'Without a country: %s clicks.',
        'Wochentag × Uhrzeit'                              => 'Weekday × hour',
        'Jedes Feld = Klicks an diesem Wochentag in dieser Stunde (Ortszeit), summiert über den Zeitraum. Je dunkler, desto mehr.' => 'Each cell = clicks on that weekday in that hour (local time), summed over the period. Darker means more.',
        'Click-Decay (Anteil Klicks nach Link-Erstellung)' => 'Click decay (share of clicks after link creation)',
        'Halbwertszeit (Median)'                           => 'Half-life (median)',
        'Basis: %s Klicks'                                 => 'Based on %s clicks',
        'Trending (24 h ≥ %d× 7-Tage-Schnitt)'             => 'Trending (24 h ≥ %d× 7-day average)',
        'Aktuell keine Ausreißer.'                         => 'No outliers right now.',
        'Ø/Tag'                                            => 'Avg/day',
        'Faktor'                                           => 'Factor',
        'Top-Links im Zeitraum'                            => 'Top links in period',
        'Top-Links gesamt (Zähler)'                        => 'Top links overall (counter)',
        'Ziel-Domains'                                     => 'Target domains',
        'Länder'                                           => 'Countries',
        'Gerätetyp'                                        => 'Device type',
        'Betriebssystem'                                   => 'Operating system',
        'UTM-Parameter'                                    => 'UTM parameters',
        'Keine der geklickten Ziel-URLs enthält utm_source, utm_medium oder utm_campaign. Hänge sie beim Kürzen an die Ziel-URL an (z. B. ?utm_source=mastodon&utm_medium=social), dann erscheinen hier die Auswertungen nach Quelle, Kanal und Kampagne.' => 'None of the clicked target URLs contains utm_source, utm_medium or utm_campaign. Append them to the target URL when shortening (e.g. ?utm_source=mastodon&utm_medium=social) to see reports by source, medium and campaign here.',
        'Link-Hygiene'                                     => 'Link health',
        'Keine Statusdaten vorhanden. Ein Link-Checker kann sie über den Filter „stats_link_status“ liefern.' => 'No status data available. A link checker can provide it via the “stats_link_status” filter.',
        'Alle geprüften Ziele antworten mit 2xx.'          => 'All checked targets respond with 2xx.',
        'TLS/Verbindung'                                   => 'TLS/connection',
        'Nicht gefunden/Gelöscht'                          => 'Not found/gone',
        'Serverfehler'                                     => 'Server error',
        'Clientfehler'                                     => 'Client error',
        'Problem'                                          => 'Issue',
        'Keine Daten für diese Auswahl.'                   => 'No data for this selection.',
        'Tage'                                             => 'days',
        '≤ 7 Tage'                                         => '≤ 7 days',
        'keine Klicks'                                     => 'no clicks',
        'Kurz-URL'                                         => 'Short URL',
        'Kartendaten konnten nicht geladen werden.'        => 'Map data could not be loaded.',
        // Anordnung.
        '„%s“ verschieben (ziehen oder Pfeiltasten)'       => 'Move “%s” (drag or arrow keys)',
        'Anordnung der Diagramme'                          => 'Chart layout',
        'Karten lassen sich am Griff ⠿ verschieben und mit ✕ bzw. über „Diagramme“ ausblenden; beides wird in diesem Browser gespeichert.' => 'Drag cards by the ⠿ handle and hide them with ✕ or via “Charts”; both are stored in this browser.',
        'Anordnung & Sichtbarkeit zurücksetzen'            => 'Reset layout & visibility',
        // Schutz öffentlicher Installationen.
        'Nicht verfügbar'                                  => 'Unavailable',
        'Die Statistikseite ist nur auf privaten Installationen verfügbar (<code>YOURLS_PRIVATE</code> = <code>true</code>). Auf einer öffentlichen Installation könnte jeder die Link- und Klickdaten sehen und die Einstellungen ändern.' => 'The statistics page is only available on private installs (<code>YOURLS_PRIVATE</code> = <code>true</code>). On a public install anyone could see the link and click data and change the settings.',
        // Top-Referrer.
        'Top-Referrer (Websites)'                          => 'Top referrers (websites)',
        'Referrer-Website'                                 => 'Referrer website',
        'Gruppe: %s'                                       => 'Group: %s',
        'Klick: filtern · Strg+Klick: Website öffnen'      => 'Click: filter · Ctrl+click: open website',
        'Anteile beziehen sich auf Klicks mit Referrer.'   => 'Shares refer to clicks with a referrer.',
        '%s Klicks ohne Referrer (direkt) sind nicht enthalten.' => '%s clicks without a referrer (direct) are not included.',
        'Gezeigt: %1$d von %2$s Websites.'                 => 'Showing %1$d of %2$s websites.',
        // Drill-down.
        'Klick: darauf filtern'                            => 'Click to filter by this',
        'Klick: filtern · Strg+Klick: Infoseite'           => 'Click: filter · Ctrl+click: info page',
        'Klick: nur diesen Zeitraum zeigen'                => 'Click to show only this period',
        'Tipp: Ein Klick auf einen Balken, ein Land auf der Karte oder einen Tag im Kalender schränkt die gesamte Auswertung darauf ein.' => 'Tip: click a bar, a country on the map or a day in the calendar to narrow down the whole report.',
        'Aktive Filter'                                    => 'Active filters',
        'Filter entfernen: %s'                             => 'Remove filter: %s',
        'Alle Filter entfernen'                            => 'Remove all filters',
        'Jahreskalender und Lebenszyklus-Karten (gesamte Laufzeit) berücksichtigen diese Filter nicht.' => 'The year calendar and lifecycle cards (all time) do not take these filters into account.',
        'Land'                                             => 'Country',
        // Ein-/Ausblenden.
        'Diagramme'                                        => 'Charts',
        'Sichtbare Diagramme'                              => 'Visible charts',
        '„%s“ ausblenden'                                  => 'Hide “%s”',
        'Ausblenden'                                       => 'Hide',
        '%d ausgeblendet'                                  => '%d hidden',
        'Alle einblenden'                                  => 'Show all',
        'Alle ausblenden'                                  => 'Hide all',
        'Alle Diagramme ausgeblendet.'                     => 'All charts are hidden.',
        'Zeit'                                             => 'Time',
        'Herkunft'                                         => 'Origin',
        'Technik'                                          => 'Technology',
        'Link-Auswertungen'                                => 'Link analytics',
        // Kreuzauswertungen.
        'Gerät × Tageszeit'                                => 'Device × hour',
        'Referrer × Gerät'                                 => 'Referrer × device',
        'Anteil der Klicks je Gerätetyp nach Stunde (Ortszeit): Jede Zeile ergibt 100 %, so werden Unterschiede im Verhalten sichtbar – nicht nur, welches Gerät häufiger ist.' => 'Share of clicks per device type by hour (local time): each row adds up to 100%, so differences in behaviour become visible – not just which device is more common.',
        'Geräte-Mix je Herkunft: Jeder Balken ergibt 100 %.' => 'Device mix per source: each bar adds up to 100%.',
        'Grau = weniger als %d Klicks, zu wenig für eine Aussage.' => 'Grey = fewer than %d clicks, too few to draw conclusions.',
        'zu wenige Klicks für eine Aussage'                => 'too few clicks to draw conclusions',
        'der Klicks dieser Zeile'                          => 'of this row’s clicks',
        'gesamt'                                           => 'total',
        // Jahreskalender.
        'Jahreskalender'                                   => 'Year calendar',
        'Ansicht'                                          => 'View',
        'Letzte 12 Monate'                                 => 'Last 12 months',
        'Jedes Kästchen = ein Tag; je dunkler, desto mehr Klicks. Gilt für die gesamte Laufzeit, unabhängig vom gewählten Zeitraum oben.' => 'Each square = one day; darker means more clicks. Covers all time, independent of the period selected above.',
        'Keine Klicks in diesem Jahr.'                     => 'No clicks in this year.',
        // Konzentration & Lebenszyklus.
        'Konzentration der Klicks'                         => 'Click concentration',
        '%1$s der Links bringen 80 %% der Klicks; die Top 10 %% der Links bringen %2$s.' => '%1$s of links bring 80%% of clicks; the top 10%% of links bring %2$s.',
        '%1$s der Links bringen %2$s der Klicks'           => '%1$s of links bring %2$s of clicks',
        'Anteil der Links'                                 => 'Share of links',
        'Anteil der Klicks'                                => 'Share of clicks',
        'Gleichverteilung'                                 => 'Even distribution',
        '(gesamte Laufzeit)'                               => '(all time)',
        'Zeit bis zum ersten Klick'                        => 'Time to first click',
        'Median: %s'                                       => 'Median: %s',
        '1–7 Tage'                                         => '1–7 days',
        '> 7 Tage'                                         => '> 7 days',
        'Nie'                                              => 'Never',
        'Ruhende Links (seit %d Tagen kein Klick)'         => 'Dormant links (no click for %d days)',
        'Keine ruhenden Links – jeder Link mit Klicks wurde in diesem Zeitraum noch geklickt.' => 'No dormant links – every link with clicks was clicked within that time.',
        '%s Links ruhen. Balken = Klicks insgesamt, Tooltip = letzter Klick.' => '%s dormant links. Bar = total clicks, tooltip = last click.',
        'Letzter Klick: %s'                                => 'Last click: %s',
        'Evergreens (Klicks in jedem der letzten %d Monate)' => 'Evergreens (clicks in each of the last %d months)',
        'Kein Link wurde in jedem der letzten Monate geklickt.' => 'No link was clicked in every one of the last months.',
        '%s Evergreens. Balken = Klicks in diesen Monaten, Tooltip = Klicks je Monat.' => '%s evergreens. Bar = clicks in these months, tooltip = clicks per month.',
        // Fediverse.
        'Fediverse-Reichweite'                             => 'Fediverse reach',
        'Links nach Fediverse-Reichweite'                  => 'Links by Fediverse reach',
        'Top-Instanzen'                                    => 'Top instances',
        'Fediverse-Software'                               => 'Fediverse software',
        'Instanzen'                                        => 'instances',
        'Links'                                            => 'links',
        '%1$s Instanzen haben Vorschauen von %2$s Links abgerufen (%3$s Abrufe).' => '%1$s instances fetched previews of %2$s links (%3$s fetches).',
        'Anzahl Links, deren Vorschau die Instanz abgerufen hat.' => 'Number of links whose preview the instance fetched.',
        'Anzahl Instanzen je Server-Software.'             => 'Number of instances per server software.',
        'Keine Vorschau-Abrufe von Fediverse-Instanzen im Zeitraum. Wird ein Kurzlink z. B. auf Mastodon geteilt, ruft jede Instanz, die den Beitrag anzeigt, einmal die Vorschau ab – hier erscheint dann, wie weit sich der Link verbreitet hat.' => 'No preview fetches from Fediverse instances in this period. When a short link is shared on e.g. Mastodon, every instance that displays the post fetches the preview once – this section then shows how far the link has spread.',
        // Einstellungen.
        'Gelten für alle Auswertungen.'                    => 'Apply to all reports.',
        'Bot-/Previewer-Muster (eine pro Zeile, Teilstring im User-Agent)' => 'Bot/preview patterns (one per line, substring of the user agent)',
        'Eigene Domains (eine pro Zeile)'                  => 'Own domains (one per line)',
        'Abbrechen'                                        => 'Cancel',
        'Speichern'                                        => 'Save',
        'Schließen'                                        => 'Close',
        // Kategorien aus Metrics/Classifier.
        'Unbekannt'                                        => 'Unknown',
        'Suchmaschinen'                                    => 'Search engines',
        'Eigene Domains'                                   => 'Own domains',
        'Sonstige Websites'                                => 'Other websites',
        '(keine)'                                          => '(none)',
        '(ungültig)'                                       => '(invalid)',
        'Mobil'                                            => 'Mobile',
    ];

    private const WEEKDAYS = [
        'de' => [ 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So' ],
        'en' => [ 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ],
    ];

    /**
     * Wählt die Sprache aus einem Accept-Language-Header (mit q-Werten). Erste unterstützte gewinnt.
     *
     * @param string $header z. B. "de-DE,de;q=0.9,en;q=0.8".
     * @return string 'de' oder 'en' (Fallback).
     */
    public static function detect( string $header ): string {
        $prefs = [];
        foreach ( explode( ',', $header ) as $i => $part ) {
            if ( preg_match( '/^\s*([a-z]{1,8})(?:-[a-z0-9]{1,8})*\s*(?:;\s*q\s*=\s*([01](?:\.\d{0,3})?))?\s*$/i', $part, $m ) ) {
                // Bei gleichem q gewinnt die frühere Angabe (−$i/1000 als Tiebreaker).
                $prefs[ strtolower( $m[1] ) ] ??= (float) ( $m[2] ?? 1 ) - $i / 1000;
            }
        }
        arsort( $prefs );
        foreach ( $prefs as $lang => $q ) {
            if ( $q > 0 && in_array( $lang, self::LANGS, true ) ) {
                return $lang;
            }
        }
        return self::LANGS[0];
    }

    /**
     * Aktive Sprache: erzwungene (Cookie), sonst aus dem Browser-Header; beim ersten Aufruf ermittelt.
     *
     * @return string 'de' oder 'en'.
     */
    public static function lang(): string {
        if ( null === self::$lang ) {
            $forced     = self::forced();
            self::$lang = '' !== $forced ? $forced : self::detect( (string) ( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '' ) );
        }
        return self::$lang;
    }

    /**
     * Per Dropdown erzwungene Sprache.
     *
     * @return string 'de', 'en' oder '' (= Browser entscheidet).
     */
    public static function forced(): string {
        $value = $_COOKIE[ self::COOKIE ] ?? '';
        return is_string( $value ) && in_array( $value, self::LANGS, true ) ? $value : '';
    }

    /**
     * Sprache fest setzen (Tests).
     *
     * @param string $lang 'de' oder 'en'.
     * @return void
     */
    public static function set( string $lang ): void {
        self::$lang = in_array( $lang, self::LANGS, true ) ? $lang : self::LANGS[0];
    }

    /**
     * Übersetzt einen deutschen Quelltext; optionale sprintf-Argumente.
     *
     * @param string           $de   Deutscher Text (Schlüssel).
     * @param string|int|float ...$args Werte für %s/%d.
     * @return string
     */
    public static function t( string $de, string|int|float ...$args ): string {
        $text = self::lang() === 'en' ? ( self::EN[ $de ] ?? $de ) : $de;
        return $args ? sprintf( $text, ...$args ) : $text;
    }

    /**
     * Zahl im Format der aktiven Sprache (1.234,5 bzw. 1,234.5).
     *
     * @param float|int $n        Zahl.
     * @param int       $decimals Nachkommastellen.
     * @return string
     */
    public static function num( float|int $n, int $decimals = 0 ): string {
        return self::lang() === 'en'
            ? number_format( (float) $n, $decimals, '.', ',' )
            : number_format( (float) $n, $decimals, ',', '.' );
    }

    /**
     * Prozent-Suffix: Deutsch mit Leerzeichen ("12,5 %"), Englisch ohne ("12.5%").
     *
     * @return string
     */
    public static function pct_suffix(): string {
        return self::lang() === 'en' ? '%' : ' %';
    }

    /**
     * Ländername zum ISO-Code in der aktiven Sprache (PHP-Erweiterung intl), sonst der Code selbst.
     *
     * @param string $code ISO 3166-1 Alpha-2, z. B. "DE"; "Unbekannt" wird nur übersetzt.
     * @return string z. B. "Deutschland" bzw. "Germany".
     */
    public static function country( string $code ): string {
        if ( ! preg_match( '/^[A-Z]{2}$/', $code ) ) {
            return self::t( $code );
        }
        $name = class_exists( 'Locale' ) ? (string) Locale::getDisplayRegion( "-$code", self::lang() ) : '';
        return $name !== '' && $name !== $code ? $name : $code;
    }

    /**
     * Datum im Format der aktiven Sprache (Ortszeit laut YOURLS_HOURS_OFFSET, falls YOURLS geladen).
     *
     * @param int $ts Unix-Zeit (UTC).
     * @return string z. B. "30.11.2026" bzw. "2026-11-30".
     */
    public static function date( int $ts ): string {
        $offset = function_exists( 'yourls_get_time_offset' ) ? yourls_get_time_offset() * 3600 : 0;
        return gmdate( self::lang() === 'en' ? 'Y-m-d' : 'd.m.Y', $ts + $offset );
    }

    /**
     * Wochentagskürzel Mo–So.
     *
     * @return string[]
     */
    public static function weekdays(): array {
        return self::WEEKDAYS[ self::lang() ];
    }

    /**
     * Locale für Intl im Browser (Zahlenformat in stats.js).
     *
     * @return string
     */
    public static function locale(): string {
        return self::lang() === 'en' ? 'en-US' : 'de-DE';
    }
}
