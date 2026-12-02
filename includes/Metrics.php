<?php
/**
 * Metrik-Berechnung auf bereits geladenen Link- und Klickdaten.
 *
 * Reine Funktionen ohne YOURLS-Abhängigkeit. Alle Zeitstempel sind Unix-Sekunden (UTC);
 * $f['offset'] verschiebt nur die Einteilung in Tage/Stunden/Wochentage auf die lokale Zeit.
 */

/**
 * Kennzahlen aus Link- und Klickdaten.
 *
 * @phpstan-type Filters array{from:?int, to:int, prev_from:?int, now:int, offset:int, bots:string, domain:string, keyword:string, ref?:string, refhost?:string, country?:string, device?:string, os?:string, browser?:string}
 */
final class StatsMetrics {


    /**
     * Burst: Klicks der letzten 24h ≥ Faktor × Tagesdurchschnitt der letzten 7 Tage.
     */
    public const BURST_FACTOR = 3;

    /**
     * Burst: Mindestklicks in 24h, damit 1–2 Zufallsklicks nicht als "Trend" gelten.
     */
    public const BURST_MIN_CLICKS = 5;

    /**
     * Bis zu dieser Spannweite Tages-, darüber Wochenbalken.
     */
    public const MAX_DAILY_BUCKETS = 92;

    public const TOP_N = 10;

    /**
     * Kreuzauswertungen: Zellen/Zeilen mit weniger Klicks gelten als nicht aussagekräftig (ausgegraut).
     */
    public const CROSS_MIN_CLICKS = 5;

    /**
     * Link-Alter beim Klick: Klassenobergrenzen in Sekunden (darüber "> 90 Tage").
     */
    private const AGE_BUCKETS = [ '≤ 1 Tag' => 86400, '1–7 Tage' => 604800, '7–30 Tage' => 2592000, '30–90 Tage' => 7776000 ];

    /**
     * Feste Reihenfolge der Gerätetypen in Kreuzauswertungen.
     */
    private const DEVICE_ORDER = [ 'Desktop', 'Mobil', 'Tablet', 'Unbekannt' ];

    /**
     * Filter, die per Klick auf ein Diagramm gesetzt werden (Drill-down), neben Zeitraum/Traffic/Domain/Link.
     * Werte sind die internen (deutschen) Kategorien bzw. ISO-Ländercodes; "Unbekannt" bzw. "(keine)" = leerer Wert.
     * Alle filtern Klicks.
     */
    public const DRILL_FILTERS = [ 'ref', 'refhost', 'country', 'device', 'os', 'browser' ];

    /**
     * Anzahl einzelner Referrer-Websites im Detail-Diagramm.
     */
    public const REFERRER_HOSTS = 15;

    /**
     * Höchstzahl Referrer-Websites in der Liste (Popup).
     */
    public const REFERRER_ALL = 500;

    /**
     * Ruhend: seit so vielen Tagen kein Klick (Link hatte aber schon Klicks).
     */
    public const DORMANT_DAYS = 90;

    /**
     * Evergreen: Klicks in jedem der letzten so vielen abgeschlossenen Monate.
     */
    public const EVERGREEN_MONTHS = 6;

    /**
     * Grenzen für "Zeit bis zum ersten Klick" in Sekunden (Bucket-Obergrenzen; darüber "> 7 Tage").
     */
    private const FIRST_CLICK_BUCKETS = [ '≤ 1 h' => 3600, '1–24 h' => 86400, '1–7 Tage' => 604800 ];

    /**
     * Berechnet alle Kennzahlen für die Statistikseite.
     *
     * @param         array<int, array{keyword:string, url:string, title:string, created:int, clicks:int}>            $links        Alle Links.
     * @param         array<int, array{t:int, keyword:string, referrer:string, ua:string, ip:string, country:string}> $clicks       Klicks; müssen den Zeitraum ab min(prev_from, now − 7 Tage) abdecken (für Trend und Burst).
     * @param         array<string, mixed>                                                                            $f            Filter; from = null bedeutet Gesamtzeitraum (dann kein Trend). Die Drill-down-Schlüssel (DRILL_FILTERS) sind optional.
     * @param         string[]                                                                                        $bot_patterns Teilstrings für StatsClassifier::is_bot().
     * @param         string[]                                                                                        $own_hosts    Eigene Domains für die Referrer-Gruppierung.
     * @phpstan-param Filters $f
     * @return        array<string, mixed>
     */
    public static function compute( array $links, array $clicks, array $f, array $bot_patterns, array $own_hosts ): array {
        // Gesetzte Drill-down-Filter (leere Werte = nicht gesetzt).
        $drill = [];
        foreach ( self::DRILL_FILTERS as $key ) {
            if ( ( $f[ $key ] ?? '' ) !== '' ) {
                $drill[ $key ] = $f[ $key ];
            }
        }

        // Links nach Domain/Keyword filtern und um die Domain anreichern.
        $link_by_kw = [];
        foreach ( $links as $link ) {
            $host           = StatsClassifier::host( $link['url'] );
            $link['domain'] = '' !== $host ? $host : '(ungültig)';
            if ( ( $f['domain'] !== '' && $link['domain'] !== $f['domain'] ) || ( $f['keyword'] !== '' && $link['keyword'] !== $f['keyword'] ) ) {
                continue;
            }
            $link_by_kw[ $link['keyword'] ] = $link;
        }

        // Klicks auf gefilterte Links beschränken und Bot-Flag setzen (UA-Cache: wenige verschiedene UAs, viele Klicks).
        $bot_cache  = [];
        $ua_cache   = [];
        $ref_cache  = [];
        $host_cache = [];
        $all        = [];
        foreach ( $clicks as $c ) {
            if ( ! isset( $link_by_kw[ $c['keyword'] ] ) ) {
                continue;
            }
            // Drill-down-Filter auf Klick-Ebene (nur berechnen, wenn gesetzt).
            if ( isset( $drill['country'] ) && ( $c['country'] !== '' ? strtoupper( $c['country'] ) : 'Unbekannt' ) !== $drill['country'] ) {
                continue;
            }
            if ( isset( $drill['ref'] ) ) {
                $ref_cache[ $c['referrer'] ] ??= StatsClassifier::referrer_group( $c['referrer'], $own_hosts );
                if ( $ref_cache[ $c['referrer'] ] !== $drill['ref'] ) {
                    continue;
                }
            }
            if ( isset( $drill['refhost'] ) ) {
                $host_cache[ $c['referrer'] ] ??= StatsClassifier::host( $c['referrer'] );
                if ( $host_cache[ $c['referrer'] ] !== strtolower( $drill['refhost'] ) ) {
                    continue;
                }
            }
            foreach ( [ 'device', 'os', 'browser' ] as $key ) {
                if ( isset( $drill[ $key ] ) ) {
                    $ua_cache[ $c['ua'] ] ??= StatsClassifier::parse_ua( $c['ua'] );
                    if ( $ua_cache[ $c['ua'] ][ $key ] !== $drill[ $key ] ) {
                        continue 2;
                    }
                }
            }
            $bot_cache[ $c['ua'] ] ??= StatsClassifier::is_bot( $c['ua'], $bot_patterns );
            $c['bot']                = $bot_cache[ $c['ua'] ];
            $all[]                   = $c;
        }

        $in_range  = static fn( int $t, ?int $from, int $to ): bool => ( $from === null || $t >= $from ) && $t < $to;
        $bot_match = static fn( array $c ): bool => match ( $f['bots'] ) {
            'human' => ! $c['bot'],
            'bots'  => $c['bot'],
            default => true,
        };

        $cur          = [];
        $prev         = [];
        $cur_any_bot  = [];
        $prev_any_bot = [];
        foreach ( $all as $c ) {
            if ( $in_range( $c['t'], $f['from'], $f['to'] ) ) {
                $cur_any_bot[] = $c;
                if ( $bot_match( $c ) ) {
                    $cur[] = $c;
                }
            } elseif ( $f['prev_from'] !== null && $in_range( $c['t'], $f['prev_from'], (int) $f['from'] ) ) {
                $prev_any_bot[] = $c;
                if ( $bot_match( $c ) ) {
                    $prev[] = $c;
                }
            }
        }

        $has_prev = $f['prev_from'] !== null;
        $kpi      = static fn( float $now, ?float $before ): array => [
            'value' => $now,
            'trend' => $has_prev ? self::trend( $now, (float) $before ) : null,
        ];

        return [
            'kpis'         => [
                'links'      => $kpi( self::count_links( $link_by_kw, $f['from'], $f['to'] ), $has_prev ? self::count_links( $link_by_kw, $f['prev_from'], (int) $f['from'] ) : null ),
                'clicks'     => $kpi( count( $cur ), count( $prev ) ),
                'unique'     => $kpi( self::unique( $cur, $f['offset'] ), self::unique( $prev, $f['offset'] ) ),
                'zero_share' => $kpi( self::zero_share( $link_by_kw, $cur, $f['to'] ), $has_prev ? self::zero_share( $link_by_kw, $prev, (int) $f['from'] ) : null ),
                'bot_share'  => $kpi( self::bot_share( $cur_any_bot ), self::bot_share( $prev_any_bot ) ),
            ],
            // Zeitreihe bewusst ohne Bot-Filter: Human und Bot gestapelt (Legende blendet einzeln aus).
            'series'       => self::series( $cur_any_bot, $f ),
            'heatmap'      => self::heatmap( $cur, $f['offset'] ),
            'decay'        => self::decay( $cur, $link_by_kw ),
            'top_all'      => self::top_all( $link_by_kw ),
            'top_range'    => self::top_counts( array_column( $cur, 'keyword' ) ),
            'bursts'       => self::bursts( array_filter( $all, $bot_match ), $f['now'] ),
            'domains'      => self::top_counts( array_map( static fn( $c ) => $link_by_kw[ $c['keyword'] ]['domain'], $cur ), PHP_INT_MAX ),
            'referrers'    => self::top_counts( array_map( static fn( $c ) => StatsClassifier::referrer_group( $c['referrer'], $own_hosts ), $cur ), PHP_INT_MAX ),
            'ref_hosts'    => self::referrer_hosts( $cur, $own_hosts ),
            // Alle Länder (Weltkarte); das Balkendiagramm kürzt selbst auf die Top 20.
            'countries'    => self::top_counts( array_map( static fn( $c ) => $c['country'] !== '' ? strtoupper( $c['country'] ) : 'Unbekannt', $cur ), PHP_INT_MAX ),
            'clients'      => self::clients( $cur ),
            // Fediverse-Vorschauen sind per Definition Bots → bewusst ohne Traffic-Filter ausgewertet.
            'fediverse'    => self::fediverse( $cur_any_bot ),
            'pareto'       => self::pareto( $link_by_kw, $cur, $f['to'] ),
            'cross'        => self::cross( $cur, $f['offset'], $own_hosts ),
            'visitors'     => self::visitors( $cur, $prev, $f['offset'] ),
            // Veränderung je Link braucht eine Vorperiode (Gesamtzeitraum: keine).
            'movers'       => $has_prev ? self::movers( $cur, $prev ) : null,
            'link_age'     => self::link_age( $cur, $link_by_kw ),
            'peaks'        => self::peak_days( $cur, $f['offset'] ),
            // Wie Fediverse bewusst ohne Traffic-Filter: Bots sind hier das Thema.
            'bot_families' => self::bot_families( $cur_any_bot ),
            'link_by_kw'   => $link_by_kw,
        ];
    }

    /**
     * Prozentuale Veränderung gegenüber der Vorperiode.
     *
     * @param  float $now    Wert aktuelle Periode.
     * @param  float $before Wert Vorperiode.
     * @return float|null null, wenn die Vorperiode 0 ist (Division durch Null; Anzeige "neu" bzw. "—").
     */
    public static function trend( float $now, float $before ): ?float {
        return 0.0 === $before ? null : ( $now - $before ) / $before * 100;
    }

    /**
     * Links, die im Zeitraum angelegt wurden (Gesamtzeitraum: alle).
     *
     * @param  array<string, array<string, mixed>> $links Gefilterte Links.
     * @param  int|null                            $from  Beginn oder null.
     * @param  int                                 $to    Ende (exklusiv).
     * @return int
     */
    private static function count_links( array $links, ?int $from, int $to ): int {
        return count( array_filter( $links, static fn( $l ) => ( $from === null || $l['created'] >= $from ) && $l['created'] < $to ) );
    }

    /**
     * Geschätzte Unique Clicks: eindeutige Kombination aus Link, IP, User-Agent und lokalem Tag.
     *
     * YOURLS speichert keine Session-/Visitor-Hashes, daher IP+UA als Näherung (NAT unterschätzt, IP-Wechsel überschätzt).
     *
     * @param  array<int, array<string, mixed>> $clicks Klicks.
     * @param  int                              $offset Zeitzonen-Offset in Sekunden.
     * @return int
     */
    public static function unique( array $clicks, int $offset ): int {
        $seen = [];
        foreach ( $clicks as $c ) {
            $seen[ $c['keyword'] . "\0" . $c['ip'] . "\0" . $c['ua'] . "\0" . intdiv( $c['t'] + $offset, 86400 ) ] = true;
        }
        return count( $seen );
    }

    /**
     * Anteil (%) der bis $to existierenden Links ohne Klick in $clicks.
     *
     * @param  array<string, array<string, mixed>> $links  Gefilterte Links.
     * @param  array<int, array<string, mixed>>    $clicks Klicks der Periode.
     * @param  int                                 $to     Periodenende.
     * @return float 0 bei leerer Linkmenge.
     */
    private static function zero_share( array $links, array $clicks, int $to ): float {
        $existing = array_filter( $links, static fn( $l ) => $l['created'] < $to );
        if ( ! $existing ) {
            return 0.0;
        }
        $clicked = array_intersect_key( $existing, array_flip( array_column( $clicks, 'keyword' ) ) );
        return ( count( $existing ) - count( $clicked ) ) / count( $existing ) * 100;
    }

    /**
     * Bot-Anteil (%) unabhängig vom Bot-Filter.
     *
     * @param  array<int, array<string, mixed>> $clicks Klicks inkl. Bots.
     * @return float 0 bei leerer Menge.
     */
    private static function bot_share( array $clicks ): float {
        return $clicks ? count( array_filter( array_column( $clicks, 'bot' ) ) ) / count( $clicks ) * 100 : 0.0;
    }

    /**
     * Zeitreihe Human/Bot pro Tag oder (bei langen Zeiträumen) pro Woche, Lücken mit 0 gefüllt.
     *
     * @param         array<int, array<string, mixed>> $clicks Klicks der Periode.
     * @param         array<string, mixed>             $f      Filter (from, to, offset).
     * @phpstan-param Filters $f
     * @return        array{unit:string, buckets:array<string, array{human:int, bot:int}>}
     */
    public static function series( array $clicks, array $f ): array {
        $offset = $f['offset'];
        $times  = array_column( $clicks, 't' );
        $from   = $f['from'] ?? ( $times ? min( $times ) : $f['to'] - 86400 );
        $days   = ( $f['to'] - $from ) / 86400;
        $unit   = $days > self::MAX_DAILY_BUCKETS ? 'week' : 'day';

        // Schlüssel: lokales Datum (Tag) bzw. Montag der Woche.
        $key = static function ( int $t ) use ( $offset, $unit ): string {
            $local = $t + $offset;
            if ( $unit === 'week' ) {
                $local -= ( (int) gmdate( 'N', $local ) - 1 ) * 86400;
            }
            return gmdate( 'Y-m-d', $local );
        };

        $buckets = [];
        for ( $t = $from; $t < $f['to']; $t += $unit === 'week' ? 7 * 86400 : 86400 ) {
            $buckets[ $key( $t ) ] = [ 'human' => 0, 'bot' => 0 ];
        }
        $buckets[ $key( $f['to'] - 1 ) ] ??= [ 'human' => 0, 'bot' => 0 ];

        foreach ( $clicks as $c ) {
            $k               = $key( $c['t'] );
            $buckets[ $k ] ??= [ 'human' => 0, 'bot' => 0 ];
            ++$buckets[ $k ][ $c['bot'] ? 'bot' : 'human' ];
        }
        ksort( $buckets );
        return [ 'unit' => $unit, 'buckets' => $buckets ];
    }

    /**
     * 7×24-Matrix (Mo=0 … So=6, Stunde 0–23) in lokaler Zeit.
     *
     * @param  array<int, array<string, mixed>> $clicks Klicks.
     * @param  int                              $offset Zeitzonen-Offset in Sekunden.
     * @return int[][]
     */
    public static function heatmap( array $clicks, int $offset ): array {
        $grid = array_fill( 0, 7, array_fill( 0, 24, 0 ) );
        foreach ( $clicks as $c ) {
            $local = $c['t'] + $offset;
            ++$grid[ (int) gmdate( 'N', $local ) - 1 ][ (int) gmdate( 'G', $local ) ];
        }
        return $grid;
    }

    /**
     * Click-Decay: Anteil der Klicks innerhalb 1h/24h/7d nach Link-Erstellung, plus Halbwertszeit (Median-Abstand).
     *
     * @param  array<int, array<string, mixed>>    $clicks Klicks.
     * @param  array<string, array<string, mixed>> $links  Links nach Keyword.
     * @return array{n:int, h1:?float, h24:?float, d7:?float, half_life:?int} null-Werte bei 0 Klicks.
     */
    public static function decay( array $clicks, array $links ): array {
        // Klicks vor Erstellung (Uhren-/Importfehler) zählen als Abstand 0.
        $ages = array_map( static fn( $c ) => max( 0, $c['t'] - $links[ $c['keyword'] ]['created'] ), $clicks );
        $n    = count( $ages );
        if ( $n === 0 ) {
            return [ 'n' => 0, 'h1' => null, 'h24' => null, 'd7' => null, 'half_life' => null ];
        }
        sort( $ages );
        $share = static fn( int $limit ) => count( array_filter( $ages, static fn( $a ) => $a <= $limit ) ) / $n * 100;
        return [
            'n'         => $n,
            'h1'        => $share( 3600 ),
            'h24'       => $share( 86400 ),
            'd7'        => $share( 7 * 86400 ),
            'half_life' => $ages[ intdiv( $n - 1, 2 ) ],
        ];
    }

    /**
     * Top-Links gesamt nach YOURLS-Klickzähler (enthält auch Klicks, die vor Aktivierung des Logs entstanden).
     *
     * @param  array<string, array<string, mixed>> $links Links.
     * @return array<string, int> keyword => Klicks.
     */
    private static function top_all( array $links ): array {
        $counts = array_column( $links, 'clicks', 'keyword' );
        arsort( $counts );
        return array_slice( $counts, 0, self::TOP_N, true );
    }

    /**
     * Häufigkeiten zählen, absteigend sortiert.
     *
     * @param  array<int, string|int> $values Werte.
     * @param  int                    $limit  Maximale Anzahl Einträge.
     * @return array<string, int>
     */
    public static function top_counts( array $values, int $limit = self::TOP_N ): array {
        $counts = array_count_values( array_map( 'strval', $values ) );
        arsort( $counts );
        return array_slice( $counts, 0, $limit, true );
    }

    /**
     * Burst-Erkennung relativ zu "jetzt" (unabhängig vom gewählten Zeitraum).
     *
     * @param  array<int, array<string, mixed>> $clicks Bot-gefilterte Klicks (mind. letzte 7 Tage).
     * @param  int                              $now    Jetzt.
     * @return array<string, array{last24:int, avg:float, ratio:float, spark:int[]}> Nach Ratio absteigend; spark = Klicks je Tag der letzten 7 Tage, ältester zuerst.
     */
    public static function bursts( array $clicks, int $now ): array {
        $last24 = [];
        $week   = [];
        $daily  = [];
        foreach ( $clicks as $c ) {
            if ( $c['t'] >= $now - 7 * 86400 && $c['t'] < $now ) {
                $week[ $c['keyword'] ]    = ( $week[ $c['keyword'] ] ?? 0 ) + 1;
                $daily[ $c['keyword'] ] ??= array_fill( 0, 7, 0 );
                ++$daily[ $c['keyword'] ][ min( 6, intdiv( $now - $c['t'], 86400 ) ) ];
                if ( $c['t'] >= $now - 86400 ) {
                    $last24[ $c['keyword'] ] = ( $last24[ $c['keyword'] ] ?? 0 ) + 1;
                }
            }
        }
        $out = [];
        foreach ( $last24 as $kw => $n ) {
            // $week[$kw] ≥ $n ≥ 1, also kein Teilen durch 0.
            $avg   = $week[ $kw ] / 7;
            $ratio = $n / $avg;
            if ( $n >= self::BURST_MIN_CLICKS && $ratio >= self::BURST_FACTOR ) {
                $out[ $kw ] = [ 'last24' => $n, 'avg' => $avg, 'ratio' => $ratio, 'spark' => array_reverse( $daily[ $kw ] ) ];
            }
        }
        uasort( $out, static fn( $a, $b ) => $b['ratio'] <=> $a['ratio'] );
        return $out;
    }

    /**
     * Kreuzauswertungen: Gerät × Stunde (Ortszeit) und Referrer-Gruppe × Gerät.
     *
     * Absolute Zahlen; Anteile je Zeile berechnet die Anzeige (sonst dominiert immer die größte Gruppe).
     *
     * @param  array<int, array<string, mixed>> $clicks    Klicks der Periode (Bot-gefiltert).
     * @param  int                              $offset    Zeitzonen-Offset in Sekunden.
     * @param  string[]                         $own_hosts Eigene Domains (Referrer-Gruppe).
     * @return array{devices:string[], device_hour:array<string, int[]>, referrer_device:array<string, array<string, int>>}
     *         devices = vorkommende Gerätetypen in fester Reihenfolge; referrer_device nach Klicks absteigend.
     */
    public static function cross( array $clicks, int $offset, array $own_hosts ): array {
        $ua_cache        = [];
        $ref_cache       = [];
        $device_hour     = [];
        $referrer_device = [];
        foreach ( $clicks as $c ) {
            $device                   = ( $ua_cache[ $c['ua'] ] ??= StatsClassifier::parse_ua( $c['ua'] ) )['device'];
            $group                    = $ref_cache[ $c['referrer'] ] ??= StatsClassifier::referrer_group( $c['referrer'], $own_hosts );
            $device_hour[ $device ] ??= array_fill( 0, 24, 0 );
            ++$device_hour[ $device ][ (int) gmdate( 'G', $c['t'] + $offset ) ];
            $referrer_device[ $group ][ $device ] = ( $referrer_device[ $group ][ $device ] ?? 0 ) + 1;
        }
        $devices = array_values( array_intersect( self::DEVICE_ORDER, array_keys( $device_hour ) ) );
        uasort( $referrer_device, static fn( $a, $b ) => array_sum( $b ) <=> array_sum( $a ) );
        // Gerätezeilen in fester Reihenfolge ($devices), nicht in der Reihenfolge des ersten Auftretens.
        $ordered = [];
        foreach ( $devices as $device ) {
            $ordered[ $device ] = $device_hour[ $device ];
        }
        return [
            'devices'         => $devices,
            'device_hour'     => $ordered,
            'referrer_device' => $referrer_device,
        ];
    }

    /**
     * Neue vs. wiederkehrende Besucher (Näherung: IP + User-Agent, siehe unique()).
     *
     * Wiederkehrend = Klicks an mindestens zwei verschiedenen (lokalen) Tagen im Zeitraum
     * oder schon in der Vorperiode; alle übrigen gelten als neu.
     *
     * @param  array<int, array<string, mixed>> $cur    Klicks der Periode (Bot-gefiltert).
     * @param  array<int, array<string, mixed>> $prev   Klicks der Vorperiode (leer ohne Vorperiode).
     * @param  int                              $offset Zeitzonen-Offset in Sekunden.
     * @return array{new:int, returning:int}
     */
    public static function visitors( array $cur, array $prev, int $offset ): array {
        $days = [];
        foreach ( $cur as $c ) {
            $days[ $c['ip'] . "\0" . $c['ua'] ][ intdiv( $c['t'] + $offset, 86400 ) ] = true;
        }
        $before = [];
        foreach ( $prev as $c ) {
            $before[ $c['ip'] . "\0" . $c['ua'] ] = true;
        }
        $returning = 0;
        foreach ( $days as $id => $seen_days ) {
            if ( count( $seen_days ) > 1 || isset( $before[ $id ] ) ) {
                ++$returning;
            }
        }
        return [ 'new' => count( $days ) - $returning, 'returning' => $returning ];
    }

    /**
     * Größte Gewinner und Verlierer: Klickveränderung je Link gegenüber der Vorperiode.
     *
     * @param  array<int, array<string, mixed>> $cur  Klicks der Periode (Bot-gefiltert).
     * @param  array<int, array<string, mixed>> $prev Klicks der Vorperiode (Bot-gefiltert).
     * @return array{up:array<string, array{now:int, before:int, delta:int}>, down:array<string, array{now:int, before:int, delta:int}>}
     *         Je höchstens TOP_N Links; up = größter Zuwachs zuerst, down = größter Rückgang zuerst (delta negativ).
     */
    public static function movers( array $cur, array $prev ): array {
        $now    = array_count_values( array_column( $cur, 'keyword' ) );
        $before = array_count_values( array_column( $prev, 'keyword' ) );
        $rows   = [];
        foreach ( array_keys( $now + $before ) as $kw ) {
            $delta = ( $now[ $kw ] ?? 0 ) - ( $before[ $kw ] ?? 0 );
            if ( 0 !== $delta ) {
                $rows[ (string) $kw ] = [ 'now' => $now[ $kw ] ?? 0, 'before' => $before[ $kw ] ?? 0, 'delta' => $delta ];
            }
        }
        $up   = array_filter( $rows, static fn( $r ) => $r['delta'] > 0 );
        $down = array_filter( $rows, static fn( $r ) => $r['delta'] < 0 );
        uasort( $up, static fn( $a, $b ) => $b['delta'] <=> $a['delta'] );
        uasort( $down, static fn( $a, $b ) => $a['delta'] <=> $b['delta'] );
        return [ 'up' => array_slice( $up, 0, self::TOP_N, true ), 'down' => array_slice( $down, 0, self::TOP_N, true ) ];
    }

    /**
     * Klicks nach Alter des Links zum Klickzeitpunkt.
     *
     * @param  array<int, array<string, mixed>>    $clicks Klicks der Periode.
     * @param  array<string, array<string, mixed>> $links  Links nach Keyword.
     * @return array<string, int> Klasse => Klicks, feste Reihenfolge, alle Klassen enthalten.
     */
    public static function link_age( array $clicks, array $links ): array {
        $out = array_fill_keys( [ ...array_keys( self::AGE_BUCKETS ), '> 90 Tage' ], 0 );
        foreach ( $clicks as $c ) {
            // Klicks vor Erstellung (Uhren-/Importfehler) zählen als Alter 0.
            $age    = max( 0, $c['t'] - $links[ $c['keyword'] ]['created'] );
            $bucket = '> 90 Tage';
            foreach ( self::AGE_BUCKETS as $label => $limit ) {
                if ( $age <= $limit ) {
                    $bucket = $label;
                    break;
                }
            }
            ++$out[ $bucket ];
        }
        return $out;
    }

    /**
     * Die klickstärksten Tage (lokale Zeit) mit dem Link, der an diesem Tag am meisten geklickt wurde.
     *
     * @param  array<int, array<string, mixed>> $clicks Klicks der Periode.
     * @param  int                              $offset Zeitzonen-Offset in Sekunden.
     * @param  int                              $limit  Anzahl Tage.
     * @return array<string, array{n:int, keyword:string, keyword_n:int}> Datum => Werte, stärkster Tag zuerst (bei Gleichstand der ältere).
     */
    public static function peak_days( array $clicks, int $offset, int $limit = 5 ): array {
        $days = [];
        foreach ( $clicks as $c ) {
            $day                           = gmdate( 'Y-m-d', $c['t'] + $offset );
            $days[ $day ][ $c['keyword'] ] = ( $days[ $day ][ $c['keyword'] ] ?? 0 ) + 1;
        }
        ksort( $days );
        $out = [];
        foreach ( $days as $day => $by_kw ) {
            arsort( $by_kw );
            $out[ $day ] = [ 'n' => array_sum( $by_kw ), 'keyword' => (string) array_key_first( $by_kw ), 'keyword_n' => (int) reset( $by_kw ) ];
        }
        uasort( $out, static fn( $a, $b ) => $b['n'] <=> $a['n'] );
        return array_slice( $out, 0, $limit, true );
    }

    /**
     * Bot-Klicks nach Familie (KI-Crawler, Suchmaschinen, Link-Vorschau …).
     *
     * @param  array<int, array<string, mixed>> $clicks Klicks inkl. Bots mit Flag "bot".
     * @return array<string, int> Familie => Klicks, absteigend.
     */
    public static function bot_families( array $clicks ): array {
        $cache = [];
        $out   = [];
        foreach ( $clicks as $c ) {
            if ( $c['bot'] ) {
                $out[] = $cache[ $c['ua'] ] ??= StatsClassifier::bot_family( $c['ua'] );
            }
        }
        return self::top_counts( $out, PHP_INT_MAX );
    }

    /**
     * Einzelne Referrer-Websites (Host ohne "www.") mit Klicks und Referrer-Gruppe.
     *
     * Klicks ohne Referrer ("direct", leer, nicht lesbar) haben keinen Host und werden nur gezählt (none).
     *
     * @param  array<int, array<string, mixed>> $clicks    Klicks der Periode (Bot-gefiltert).
     * @param  string[]                         $own_hosts Eigene Domains (für die Gruppe).
     * @return array{hosts:array<string, array{n:int, group:string}>, all:array<string, array{n:int, group:string}>, none:int, distinct:int, referred:int}
     *         hosts = Top REFERRER_HOSTS nach Klicks; all = Top REFERRER_ALL (Liste im Popup); distinct = alle verschiedenen Hosts; referred = Klicks mit Host.
     */
    public static function referrer_hosts( array $clicks, array $own_hosts ): array {
        $host_cache = [];
        $counts     = [];
        $groups     = [];
        $none       = 0;
        foreach ( $clicks as $c ) {
            $host = $host_cache[ $c['referrer'] ] ??= ( $c['referrer'] === 'direct' ? '' : StatsClassifier::host( $c['referrer'] ) );
            if ( $host === '' ) {
                ++$none;
                continue;
            }
            $counts[ $host ]   = ( $counts[ $host ] ?? 0 ) + 1;
            $groups[ $host ] ??= StatsClassifier::referrer_group( $c['referrer'], $own_hosts );
        }
        arsort( $counts );
        $all = [];
        foreach ( array_slice( $counts, 0, self::REFERRER_ALL, true ) as $host => $n ) {
            $all[ (string) $host ] = [ 'n' => $n, 'group' => $groups[ $host ] ];
        }
        return [ 'hosts' => array_slice( $all, 0, self::REFERRER_HOSTS, true ), 'all' => $all, 'none' => $none, 'distinct' => count( $counts ), 'referred' => array_sum( $counts ) ];
    }

    /**
     * Passt ein Bot-Flag zum Traffic-Filter?
     *
     * @param  bool   $is_bot Ob der Zugriff ein Bot ist.
     * @param  string $mode   human | bots | all.
     * @return bool
     */
    public static function bot_filter( bool $is_bot, string $mode ): bool {
        return match ( $mode ) {
            'human' => ! $is_bot,
            'bots'  => $is_bot,
            default => true,
        };
    }

    /**
     * Konzentration der Klicks (Pareto): Anteil der Links → Anteil der Klicks, absteigend nach Klicks sortiert.
     *
     * Grundmenge: alle (gefilterten) Links, die bis Periodenende existierten – auch die ohne Klick.
     *
     * @param  array<string, array<string, mixed>> $links  Gefilterte Links nach Keyword.
     * @param  array<int, array<string, mixed>>    $clicks Klicks der Periode (Bot-gefiltert).
     * @param  int                                 $to     Periodenende.
     * @return array{links:int, clicks:int, curve:array<int, array{0:float, 1:float}>, links_for_80:?float, top10_share:?float}
     *         Kurve als [% Links, % Klicks], höchstens ~200 Punkte; Kennzahlen null ohne Klicks.
     */
    public static function pareto( array $links, array $clicks, int $to ): array {
        $counts = array_fill_keys( array_keys( array_filter( $links, static fn( $l ) => $l['created'] < $to ) ), 0 );
        foreach ( $clicks as $c ) {
            if ( isset( $counts[ $c['keyword'] ] ) ) {
                ++$counts[ $c['keyword'] ];
            }
        }
        rsort( $counts );
        $n     = count( $counts );
        $total = array_sum( $counts );
        if ( $n === 0 || $total === 0 ) {
            return [ 'links' => $n, 'clicks' => $total, 'curve' => [], 'links_for_80' => null, 'top10_share' => null ];
        }

        $curve        = [ [ 0.0, 0.0 ] ];
        $step         = max( 1, intdiv( $n, 200 ) );
        $cum          = 0;
        $links_for_80 = null;
        foreach ( $counts as $i => $c ) {
            $cum           += $c;
            $x              = ( $i + 1 ) / $n * 100;
            $y              = $cum / $total * 100;
            $links_for_80 ??= $y >= 80 ? $x : null;
            if ( ( $i + 1 ) % $step === 0 || $i === $n - 1 ) {
                $curve[] = [ round( $x, 2 ), round( $y, 2 ) ];
            }
        }
        // Top 10 % der Links (mindestens einer).
        $top10 = array_sum( array_slice( $counts, 0, max( 1, (int) round( $n * 0.1 ) ) ) ) / $total * 100;

        return [ 'links' => $n, 'clicks' => $total, 'curve' => $curve, 'links_for_80' => $links_for_80, 'top10_share' => $top10 ];
    }

    /**
     * Lebenszyklus über die gesamte Laufzeit: ruhende Links, Evergreens, Zeit bis zum ersten Klick.
     *
     * Eingabe ist das per SQL verdichtete Log (Link × User-Agent × Monat), damit nicht jeder Klick geladen werden muss;
     * der Bot-Filter wird hier über den User-Agent angewendet. Der gewählte Zeitraum gilt bewusst nicht.
     *
     * @param  array<int, array{keyword:string, ua:string, day:string, first:int, last:int, n:int}> $rows         Verdichtetes Log (Link × User-Agent × Tag).
     * @param  array<string, array{created:int}>                                                    $links        Gefilterte Links nach Keyword (Domain/Link-Filter).
     * @param  Filters|array{now:int, offset:int, bots:string}                                      $f            Filter (now, offset, bots).
     * @param  string[]                                                                             $bot_patterns Bot-Muster.
     * @return array{dormant:array<string, array{total:int, last:int}>, dormant_count:int,
     *               evergreen:array<string, array{total:int, months:array<string, int>}>, evergreen_count:int,
     *               first_click:array<string, int>, first_click_median:?int, months:string[],
     *               calendar:array{days:array<string, int>, years:int[], max:int}}
     */
    public static function lifecycle( array $rows, array $links, array $f, array $bot_patterns ): array {
        // Letzte N abgeschlossene Monate (lokale Zeit), älteste zuerst.
        $months = [];
        $cursor = new DateTimeImmutable( '@' . ( $f['now'] + $f['offset'] ) );
        $cursor = $cursor->modify( 'first day of this month' );
        for ( $i = self::EVERGREEN_MONTHS; $i >= 1; $i-- ) {
            $months[] = $cursor->modify( "-$i month" )->format( 'Y-m' );
        }

        $bot_cache = [];
        $per       = [];
        $days      = [];
        foreach ( $rows as $row ) {
            if ( ! isset( $links[ $row['keyword'] ] ) ) {
                continue;
            }
            $is_bot = $bot_cache[ $row['ua'] ] ??= StatsClassifier::is_bot( $row['ua'], $bot_patterns );
            if ( ! self::bot_filter( $is_bot, $f['bots'] ) ) {
                continue;
            }
            $kw                             = $row['keyword'];
            $month                          = substr( $row['day'], 0, 7 );
            $per[ $kw ]                   ??= [ 'total' => 0, 'first' => PHP_INT_MAX, 'last' => 0, 'months' => [] ];
            $per[ $kw ]['total']           += $row['n'];
            $per[ $kw ]['first']            = min( $per[ $kw ]['first'], $row['first'] );
            $per[ $kw ]['last']             = max( $per[ $kw ]['last'], $row['last'] );
            $per[ $kw ]['months'][ $month ] = ( $per[ $kw ]['months'][ $month ] ?? 0 ) + $row['n'];
            // Jahreskalender: Klicks pro Tag über alle (gefilterten) Links.
            $days[ $row['day'] ] = ( $days[ $row['day'] ] ?? 0 ) + $row['n'];
        }
        ksort( $days );
        // Jahre mit Klicks, neueste zuerst (Auswahl im Kalender).
        $years = array_values( array_unique( array_map( static fn( $d ) => (int) substr( $d, 0, 4 ), array_keys( $days ) ) ) );
        rsort( $years );

        // Ruhend: hatte Klicks, aber keinen in den letzten DORMANT_DAYS.
        $dormant = [];
        foreach ( $per as $kw => $p ) {
            if ( $p['last'] < $f['now'] - self::DORMANT_DAYS * 86400 ) {
                $dormant[ $kw ] = [ 'total' => $p['total'], 'last' => $p['last'] ];
            }
        }
        uasort( $dormant, static fn( $a, $b ) => $b['total'] <=> $a['total'] );

        // Evergreen: in jedem der letzten Monate mindestens ein Klick; sortiert nach Summe dieser Monate.
        $evergreen = [];
        foreach ( $per as $kw => $p ) {
            $series = array_map( static fn( $m ) => $p['months'][ $m ] ?? 0, $months );
            if ( min( $series ) > 0 ) {
                $evergreen[ $kw ] = [ 'total' => array_sum( $series ), 'months' => array_combine( $months, $series ) ];
            }
        }
        uasort( $evergreen, static fn( $a, $b ) => $b['total'] <=> $a['total'] );

        // Zeit bis zum ersten Klick; Links ohne Klick → "Nie".
        $buckets = array_fill_keys( [ ...array_keys( self::FIRST_CLICK_BUCKETS ), '> 7 Tage', 'Nie' ], 0 );
        $delays  = [];
        foreach ( $links as $kw => $l ) {
            if ( ! isset( $per[ $kw ] ) ) {
                ++$buckets['Nie'];
                continue;
            }
            $delay    = max( 0, $per[ $kw ]['first'] - $l['created'] );
            $delays[] = $delay;
            $bucket   = '> 7 Tage';
            foreach ( self::FIRST_CLICK_BUCKETS as $label => $limit ) {
                if ( $delay <= $limit ) {
                    $bucket = $label;
                    break;
                }
            }
            ++$buckets[ $bucket ];
        }
        sort( $delays );

        return [
            'dormant'            => array_slice( $dormant, 0, self::TOP_N, true ),
            'dormant_count'      => count( $dormant ),
            'evergreen'          => array_slice( $evergreen, 0, self::TOP_N, true ),
            'evergreen_count'    => count( $evergreen ),
            'first_click'        => $buckets,
            'first_click_median' => $delays ? $delays[ intdiv( count( $delays ) - 1, 2 ) ] : null,
            'months'             => $months,
            'calendar'           => [ 'days' => $days, 'years' => $years, 'max' => $days ? max( $days ) : 0 ],
        ];
    }

    /**
     * Fediverse-Reichweite: welche Instanzen Vorschauen welcher Links abgerufen haben.
     *
     * Jede Instanz, die einen Beitrag mit dem Link anzeigt, holt die Vorschau einmal (ggf. später erneut).
     * Gezählt werden daher verschiedene Instanzen, nicht Abrufe.
     *
     * @param  array<int, array<string, mixed>> $clicks Klicks inkl. Bots.
     * @return array{instances:int, links:int, fetches:int, by_link:array<string, int>, top_instances:array<string, int>, software:array<string, int>}
     */
    public static function fediverse( array $clicks ): array {
        $cache        = [];
        $pairs        = [];
        $per_instance = [];
        $software     = [];
        $fetches      = 0;
        foreach ( $clicks as $c ) {
            $hit = $cache[ $c['ua'] ] ??= ( StatsClassifier::fediverse( $c['ua'] ) ?? false );
            if ( $hit === false ) {
                continue;
            }
            ++$fetches;
            // Ohne Instanz im UA bleibt nur die Software als Unterscheidung (zählt als eine Instanz).
            $instance                                   = $hit['instance'] !== '' ? $hit['instance'] : '(' . $hit['software'] . ')';
            $pairs[ $c['keyword'] ][ $instance ]        = true;
            $per_instance[ $instance ][ $c['keyword'] ] = true;
            $software[ $instance ]                      = $hit['software'];
        }

        $by_link = array_map( 'count', $pairs );
        arsort( $by_link );
        $top_instances = array_map( 'count', $per_instance );
        arsort( $top_instances );

        return [
            'instances'     => count( $per_instance ),
            'links'         => count( $pairs ),
            'fetches'       => $fetches,
            // Link => Anzahl Instanzen.
            'by_link'       => array_slice( $by_link, 0, self::TOP_N, true ),
            // Instanz => Anzahl Links.
            'top_instances' => array_slice( $top_instances, 0, 15, true ),
            // Software => Anzahl Instanzen.
            'software'      => self::top_counts( array_values( $software ), PHP_INT_MAX ),
        ];
    }

    /**
     * Gerätetyp/OS/Browser-Verteilung.
     *
     * @param  array<int, array<string, mixed>> $clicks Klicks.
     * @return array<string, array<string, int>> device|os|browser => Wert => Klicks.
     */
    private static function clients( array $clicks ): array {
        $cache  = [];
        $parsed = array_map(
            static function ( $c ) use ( &$cache ) {
                return $cache[ $c['ua'] ] ??= StatsClassifier::parse_ua( $c['ua'] );
            },
            $clicks
        );
        return [
            'device'  => self::top_counts( array_column( $parsed, 'device' ) ),
            'os'      => self::top_counts( array_column( $parsed, 'os' ) ),
            'browser' => self::top_counts( array_column( $parsed, 'browser' ) ),
        ];
    }
}
