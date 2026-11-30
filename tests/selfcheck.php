<?php
/**
 * Selbsttest ohne Datenbank/Framework: php -d zend.assertions=1 tests/selfcheck.php
 */

require __DIR__ . '/../includes/I18n.php';
require __DIR__ . '/../includes/Classifier.php';
require __DIR__ . '/../includes/Metrics.php';
require __DIR__ . '/../includes/Api.php';

ini_set( 'assert.exception', '1' );

$C = 'StatsClassifier';
$B = StatsClassifier::DEFAULT_BOTS;

// Bots
assert( $C::is_bot( '', $B ) );
assert( $C::is_bot( 'Mozilla/5.0 (compatible; Googlebot/2.1)', $B ) );
assert( $C::is_bot( 'Mastodon/4.3.0 (http.rb/5.2.0; +https://chaos.social/)', $B ) );
assert( $C::is_bot( 'WhatsApp/2.23.20.0', $B ) );
assert( ! $C::is_bot( 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0 Safari/537.36', $B ) );

// Referrer
$own = [ 'sho.rt' ];
assert( $C::referrer_group( 'direct', $own ) === 'Direct / Dark Social' );
assert( $C::referrer_group( '', $own ) === 'Direct / Dark Social' );
assert( $C::referrer_group( 'https://www.google.de/', $own ) === 'Suchmaschinen' );
assert( $C::referrer_group( 'https://bsky.app/profile/x', $own ) === 'Bluesky' );
assert( $C::referrer_group( 'https://chaos.social/@x', $own ) === 'Fediverse/Mastodon' );
assert( $C::referrer_group( 'https://t.co/abc', $own ) === 'Social Media' );
assert( $C::referrer_group( 'https://www.reddit.com/r/x', $own ) === 'Social Media' );
assert( $C::referrer_group( 'https://blog.sho.rt/post', $own ) === 'Eigene Domains' );
assert( $C::referrer_group( 'https://example.org/', $own ) === 'Sonstige Websites' );
assert( $C::referrer_group( 'kaputt', $own ) === 'Unbekannt' );

// UTM / Host
assert( $C::utm( 'https://a.de/?utm_source=Mastodon&utm_medium=social' ) === [ 'utm_source' => 'mastodon', 'utm_medium' => 'social', 'utm_campaign' => '' ] );
assert( $C::utm( 'https://a.de/?utm_source[]=x' )['utm_source'] === '' );
assert( $C::host( 'https://WWW.Example.org/x' ) === 'example.org' );

// User-Agent
assert( $C::parse_ua( 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1' ) === [ 'device' => 'Mobil', 'os' => 'iOS', 'browser' => 'Safari' ] );
assert( $C::parse_ua( 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0 Safari/537.36 Edg/141.0' ) === [ 'device' => 'Desktop', 'os' => 'Windows', 'browser' => 'Edge' ] );
assert( $C::parse_ua( 'Mozilla/5.0 (Linux; Android 14; SM-X710) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0 Safari/537.36' )['device'] === 'Tablet' );
assert( $C::parse_ua( '' )['browser'] === 'Unbekannt' );
assert( $C::parse_ua( 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148' )['browser'] === 'In-App/WebView' );

// Fediverse-Vorschauen
assert( $C::fediverse( 'Mastodon/4.3.0 (http.rb/5.2.0; +https://chaos.social/) Bot' ) === [ 'software' => 'Mastodon', 'instance' => 'chaos.social' ] );
assert( $C::fediverse( 'http.rb/5.1.1 (Mastodon/4.1.2; +https://mastodon.social/)' )['instance'] === 'mastodon.social' );
assert( $C::fediverse( 'Akkoma 3.10.0; https://ak.example.org <admin@ak.example.org>' ) === [ 'software' => 'Akkoma', 'instance' => 'ak.example.org' ] );
assert( $C::fediverse( 'Misskey/2024.5.0 (https://misskey.io)' )['software'] === 'Misskey' );
assert( $C::fediverse( 'gotosocial (+https://gts.example.net) gotosocial/0.16.0' )['instance'] === 'gts.example.net' );
assert( $C::fediverse( 'Mastodon/4.3.0' ) === [ 'software' => 'Mastodon', 'instance' => '' ] );
assert( $C::fediverse( 'Mozilla/5.0 (Windows NT 10.0) Chrome/141.0 Safari/537.36' ) === null );
assert( $C::fediverse( 'Mozilla/5.0 (compatible; Bluesky Cardyb/1.1; +mailto:support@bsky.app)' ) === null );
assert( $C::fediverse( 'SnackBot/1.0' ) === null );                                 // "snac" nur als ganzes Wort
assert( $C::is_bot( 'gotosocial (+https://gts.example.net) gotosocial/0.16.0', $B ) );

$fedi = StatsMetrics::fediverse( [
    [ 'keyword' => 'a', 'ua' => 'Mastodon/4.3.0 (http.rb/5.2.0; +https://chaos.social/) Bot' ],
    [ 'keyword' => 'a', 'ua' => 'Mastodon/4.3.0 (http.rb/5.2.0; +https://chaos.social/) Bot' ],   // erneuter Abruf
    [ 'keyword' => 'a', 'ua' => 'Mastodon/4.3.0 (http.rb/5.2.0; +https://hachyderm.io/) Bot' ],
    [ 'keyword' => 'b', 'ua' => 'Akkoma 3.10.0; https://ak.example.org <a@ak.example.org>' ],
    [ 'keyword' => 'b', 'ua' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/141.0 Safari/537.36' ],
] );
assert( $fedi['instances'] === 3 && $fedi['links'] === 2 && $fedi['fetches'] === 4 );
assert( $fedi['by_link'] === [ 'a' => 2, 'b' => 1 ] );
assert( $fedi['software'] === [ 'Mastodon' => 2, 'Akkoma' => 1 ] );
assert( StatsMetrics::fediverse( [] )['instances'] === 0 );

// Pareto: 4 Links, Klicks 6/2/1/0 → Top-Link (25 % der Links) = 66,7 %, 80 % erst mit 2 Links (50 %)
$pl = [ 'a' => [ 'created' => 0 ], 'b' => [ 'created' => 0 ], 'c' => [ 'created' => 0 ], 'd' => [ 'created' => 0 ], 'neu' => [ 'created' => 999 ] ];
$pc = array_merge( array_fill( 0, 6, [ 'keyword' => 'a' ] ), array_fill( 0, 2, [ 'keyword' => 'b' ] ), [ [ 'keyword' => 'c' ] ] );
$pa = StatsMetrics::pareto( $pl, $pc, 100 );                                       // "neu" existiert erst nach Periodenende
assert( $pa['links'] === 4 && $pa['clicks'] === 9 && $pa['links_for_80'] == 50.0 );
assert( abs( $pa['top10_share'] - 600 / 9 ) < 1e-9 );                              // Top 10 % von 4 = 1 Link
assert( end( $pa['curve'] ) === [ 100.0, 100.0 ] && $pa['curve'][0] === [ 0.0, 0.0 ] );
assert( StatsMetrics::pareto( $pl, [], 100 )['links_for_80'] === null );          // keine Klicks → keine Division durch 0

// Lebenszyklus (now = 2026-11-15, Evergreen-Monate 2026-05 … 2026-10)
$now   = gmmktime( 12, 0, 0, 11, 15, 2026 );
$human = 'Mozilla/5.0 (Windows NT 10.0) Chrome/141.0 Safari/537.36';
$lrows = [];
foreach ( [ '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10' ] as $m ) {   // "ever": jeden Monat
    $t       = strtotime( "$m-10 UTC" );
    $lrows[] = [ 'keyword' => 'ever', 'ua' => $human, 'day' => "$m-10", 'first' => $t, 'last' => $t, 'n' => 3 ];
}
$t0      = gmmktime( 0, 0, 0, 1, 1, 2026 );
$lrows[] = [ 'keyword' => 'alt', 'ua' => $human, 'day' => '2026-01-01', 'first' => $t0 + 1800, 'last' => $t0 + 86400 * 20, 'n' => 50 ];
$lrows[] = [ 'keyword' => 'bot', 'ua' => 'curl/8', 'day' => '2026-11-15', 'first' => $now - 60, 'last' => $now - 60, 'n' => 9 ];
$llinks  = [
    'ever' => [ 'created' => strtotime( '2026-05-01 UTC' ) ],
    'alt'  => [ 'created' => $t0 ],
    'bot'  => [ 'created' => $t0 ],
    'nie'  => [ 'created' => $t0 ],
];
$lc = StatsMetrics::lifecycle( $lrows, $llinks, [ 'now' => $now, 'offset' => 0, 'bots' => 'human' ], $B );
assert( array_keys( $lc['dormant'] ) === [ 'alt' ] && $lc['dormant']['alt']['total'] === 50 );
assert( array_keys( $lc['evergreen'] ) === [ 'ever' ] && $lc['evergreen']['ever']['total'] === 18 );
assert( $lc['months'] === [ '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10' ] );
assert( $lc['first_click']['≤ 1 h'] === 1 && $lc['first_click']['> 7 Tage'] === 1 && $lc['first_click']['Nie'] === 2 );   // bot zählt bei "human" als nie geklickt
$lc = StatsMetrics::lifecycle( $lrows, $llinks, [ 'now' => $now, 'offset' => 0, 'bots' => 'all' ], $B );
assert( $lc['calendar']['days']['2026-11-15'] === 9 && $lc['calendar']['days']['2026-01-01'] === 50 && $lc['calendar']['max'] === 50 );
assert( $lc['calendar']['years'] === [ 2026 ] && array_key_first( $lc['calendar']['days'] ) === '2026-01-01' );
assert( $lc['first_click']['Nie'] === 1 && $lc['dormant_count'] === 1 );
assert( StatsMetrics::lifecycle( [], [], [ 'now' => $now, 'offset' => 0, 'bots' => 'all' ], $B )['first_click_median'] === null );

// Kreuzauswertungen (Offset 0: 10:00 und 21:00 UTC)
$desk = 'Mozilla/5.0 (Windows NT 10.0) Chrome/141.0 Safari/537.36';
$mob  = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';
$cx   = StatsMetrics::cross( [
    [ 't' => gmmktime( 21, 0, 0, 1, 5, 2026 ), 'ua' => $mob, 'referrer' => 'https://t.co/x' ],
    [ 't' => gmmktime( 21, 5, 0, 1, 5, 2026 ), 'ua' => $mob, 'referrer' => 'https://t.co/y' ],
    [ 't' => gmmktime( 10, 0, 0, 1, 5, 2026 ), 'ua' => $desk, 'referrer' => 'direct' ],
], 0, [] );
assert( $cx['devices'] === [ 'Desktop', 'Mobil' ] );                                 // feste Reihenfolge, nur vorkommende
assert( $cx['device_hour']['Mobil'][21] === 2 && $cx['device_hour']['Desktop'][10] === 1 && array_sum( $cx['device_hour']['Mobil'] ) === 2 );
assert( array_keys( $cx['referrer_device'] ) === [ 'Social Media', 'Direct / Dark Social' ] && $cx['referrer_device']['Social Media'] === [ 'Mobil' => 2 ] );
assert( StatsMetrics::cross( [], 0, [] ) === [ 'devices' => [], 'device_hour' => [], 'referrer_device' => [] ] );

// Drill-down-Filter (Land, Referrer-Gruppe, Gerät, UTM)
$dl = [
    [ 'keyword' => 'a', 'url' => 'https://x.de/?utm_source=nl', 'title' => 'A', 'created' => $now - 10 * 86400, 'clicks' => 0 ],
    [ 'keyword' => 'b', 'url' => 'https://y.de/', 'title' => 'B', 'created' => $now - 10 * 86400, 'clicks' => 0 ],
];
$mobua = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';
$dc = [
    [ 't' => $now - 100, 'keyword' => 'a', 'referrer' => 'https://t.co/x', 'ua' => $human, 'ip' => '1', 'country' => 'DE' ],
    [ 't' => $now - 200, 'keyword' => 'a', 'referrer' => 'direct', 'ua' => $mobua, 'ip' => '2', 'country' => 'US' ],
    [ 't' => $now - 300, 'keyword' => 'b', 'referrer' => 'direct', 'ua' => $human, 'ip' => '3', 'country' => '' ],
];
$df    = [ 'from' => $now - 7 * 86400, 'to' => $now + 1, 'prev_from' => null, 'now' => $now, 'offset' => 0, 'bots' => 'all', 'domain' => '', 'keyword' => '' ];
$clk   = static fn( array $extra ) => StatsMetrics::compute( $dl, $dc, $extra + $df, $B, $own )['kpis']['clicks']['value'];
assert( $clk( [] ) == 3 );
assert( $clk( [ 'country' => 'DE' ] ) == 1 && $clk( [ 'country' => 'Unbekannt' ] ) == 1 );
assert( $clk( [ 'ref' => 'Social Media' ] ) == 1 && $clk( [ 'ref' => 'Direct / Dark Social' ] ) == 2 );
assert( $clk( [ 'device' => 'Mobil' ] ) == 1 && $clk( [ 'os' => 'iOS', 'country' => 'US' ] ) == 1 && $clk( [ 'os' => 'iOS', 'country' => 'DE' ] ) == 0 );
assert( $clk( [ 'utm_source' => 'nl' ] ) == 2 && $clk( [ 'utm_source' => '(keine)' ] ) == 1 );    // UTM filtert Links
assert( $clk( [ 'browser' => 'Safari', 'ref' => 'Suchmaschinen' ] ) == 0 );
assert( $clk( [ 'device' => '' ] ) == 3 );
assert( $clk( [ 'refhost' => 't.co' ] ) == 1 && $clk( [ 'refhost' => 'T.CO' ] ) == 1 && $clk( [ 'refhost' => 'x.example' ] ) == 0 );   // Host, ohne Groß-/Kleinschreibung                                                          // leer = nicht gesetzt

// Top-Referrer (Websites)
$rh = StatsMetrics::referrer_hosts( [
    [ 'referrer' => 'https://www.google.com/search?q=x' ], [ 'referrer' => 'https://google.com/' ], [ 'referrer' => 'https://mastodon.social/@a' ],
    [ 'referrer' => 'https://mastodon.social/@b' ], [ 'referrer' => 'https://mastodon.social/@c' ], [ 'referrer' => 'direct' ], [ 'referrer' => '' ], [ 'referrer' => 'kaputt' ],
    [ 'referrer' => 'https://sho.rt/page' ],
], [ 'sho.rt' ] );
assert( array_keys( $rh['hosts'] ) === [ 'mastodon.social', 'google.com', 'sho.rt' ] );                  // "www." entfernt, google.com zusammengefasst
assert( $rh['hosts']['mastodon.social'] === [ 'n' => 3, 'group' => 'Fediverse/Mastodon' ] && $rh['hosts']['google.com']['n'] === 2 );
assert( $rh['hosts']['google.com']['group'] === 'Suchmaschinen' && $rh['hosts']['sho.rt']['group'] === 'Eigene Domains' );
assert( $rh['none'] === 3 && $rh['distinct'] === 3 && $rh['referred'] === 6 );                           // direct, leer, unlesbar
assert( StatsMetrics::referrer_hosts( [], [] ) === [ 'hosts' => [], 'none' => 0, 'distinct' => 0, 'referred' => 0 ] );

// Trend: Division durch 0
assert( StatsMetrics::trend( 5, 0 ) === null );
assert( StatsMetrics::trend( 15, 10 ) == 50.0 );

// compute(): leere Datenmenge darf nicht crashen
$now = 1_800_000_000;
$f   = [ 'from' => $now - 7 * 86400, 'to' => $now + 1, 'prev_from' => $now - 14 * 86400, 'now' => $now, 'offset' => 0, 'bots' => 'human', 'domain' => '', 'keyword' => '' ];
$r   = StatsMetrics::compute( [], [], $f, $B, $own );
assert( $r['kpis']['clicks']['value'] == 0 && $r['kpis']['clicks']['trend'] === null );
assert( $r['decay']['half_life'] === null && $r['bursts'] === [] && $r['kpis']['zero_share']['value'] == 0 );

// compute() mit Daten
$links  = [
    [ 'keyword' => 'a', 'url' => 'https://x.de/?utm_source=nl', 'title' => 'A', 'created' => $now - 10 * 86400, 'clicks' => 20 ],
    [ 'keyword' => 'b', 'url' => 'https://y.de/', 'title' => 'B', 'created' => $now - 2 * 86400, 'clicks' => 0 ],
];
$human  = 'Mozilla/5.0 (Windows NT 10.0) Chrome/141.0 Safari/537.36';
$clicks = [];
for ( $i = 0; $i < 6; $i++ ) {   // Burst: 6 Klicks in den letzten 24h, keine davor → Faktor 7
    $clicks[] = [ 't' => $now - 3600 * ( $i + 1 ), 'keyword' => 'a', 'referrer' => 'direct', 'ua' => $human, 'ip' => "1.1.1.$i", 'country' => 'DE' ];
}
$clicks[] = [ 't' => $now - 3600, 'keyword' => 'a', 'referrer' => 'direct', 'ua' => 'Slackbot-LinkExpanding', 'ip' => '9.9.9.9', 'country' => '' ];
$clicks[] = [ 't' => $now - 9 * 86400, 'keyword' => 'a', 'referrer' => 'https://google.com', 'ua' => $human, 'ip' => '2.2.2.2', 'country' => '' ];

$r = StatsMetrics::compute( $links, $clicks, $f, $B, $own );
assert( $r['kpis']['clicks']['value'] == 6 );
assert( abs( $r['kpis']['clicks']['trend'] - 500.0 ) < 1e-9 );          // 6 vs. 1
assert( $r['kpis']['unique']['value'] == 6 );
assert( abs( $r['kpis']['bot_share']['value'] - 100 / 7 ) < 1e-9 );     // 1 Bot von 7
assert( $r['kpis']['zero_share']['value'] == 50.0 );                    // b ohne Klick
assert( $r['kpis']['links']['value'] == 1 );                            // b neu im Zeitraum
assert( isset( $r['bursts']['a'] ) && $r['bursts']['a']['last24'] === 6 );
assert( $r['utm']['utm_source'] === [ 'nl' => 6 ] );
assert( array_sum( array_map( 'array_sum', $r['heatmap'] ) ) === 6 );
assert( $r['decay']['d7'] == 0.0 );                                     // Link ist 10 Tage alt
assert( array_sum( array_column( $r['series']['buckets'], 'human' ) ) === 6 );
assert( array_sum( array_column( $r['series']['buckets'], 'bot' ) ) === 1 );     // trotz Filter "human"

$r = StatsMetrics::compute( $links, $clicks, [ 'bots' => 'bots' ] + $f, $B, $own );
assert( $r['kpis']['clicks']['value'] == 1 && $r['countries'] === [ 'Unbekannt' => 1 ] );

$r = StatsMetrics::compute( $links, $clicks, [ 'domain' => 'y.de' ] + $f, $B, $own );
assert( $r['kpis']['clicks']['value'] == 0 && $r['kpis']['zero_share']['value'] == 100.0 );

// Gesamtzeitraum: kein Trend, Wochen/Tage-Buckets ohne Fehler
$r = StatsMetrics::compute( $links, $clicks, [ 'from' => null, 'prev_from' => null ] + $f, $B, $own );
assert( $r['kpis']['clicks']['value'] == 7 && $r['kpis']['clicks']['trend'] === null );

// Sprache aus Accept-Language
assert( StatsI18n::detect( 'de-DE,de;q=0.9,en;q=0.8' ) === 'de' );
assert( StatsI18n::detect( 'en-US,en;q=0.9,de;q=0.8' ) === 'en' );
assert( StatsI18n::detect( 'fr-FR,fr;q=0.9,de;q=0.7,en;q=0.5' ) === 'de' );   // erste unterstützte nach q
assert( StatsI18n::detect( 'fr,en;q=0.2,de;q=0.4' ) === 'de' );
assert( StatsI18n::detect( 'fr-FR' ) === 'en' );                                 // Fallback
assert( StatsI18n::detect( '' ) === 'en' );
assert( StatsI18n::detect( 'de;q=0,en' ) === 'en' );                            // q=0 = nicht gewünscht
StatsI18n::set( 'en' );
assert( StatsI18n::t( 'Klicks' ) === 'Clicks' && StatsI18n::t( 'Basis: %s Klicks', '1,234' ) === 'Based on 1,234 clicks' );
assert( StatsI18n::num( 1234.5, 1 ) === '1,234.5' && StatsI18n::t( 'gibt es nicht' ) === 'gibt es nicht' );
if ( class_exists( 'Locale' ) ) {
    assert( StatsI18n::country( 'DE' ) === 'Germany' && StatsI18n::country( 'Unbekannt' ) === 'Unknown' );
}
StatsI18n::set( 'de' );
if ( class_exists( 'Locale' ) ) {
    assert( StatsI18n::country( 'DE' ) === 'Deutschland' && StatsI18n::country( 'US' ) === 'Vereinigte Staaten' );
}
assert( StatsI18n::t( 'Klicks' ) === 'Klicks' && StatsI18n::num( 1234.5, 1 ) === '1.234,5' );

// API: Parameter übersetzen und prüfen (ohne range=custom, das braucht YOURLS)
[ $q, $secs ] = StatsApi::parse( [ 'range' => '7d', 'referrer_group' => 'search', 'device' => 'mobile', 'country' => 'unknown', 'os' => 'unknown', 'utm_source' => '(none)', 'link' => 'abc' ] );
assert( $q['ref'] === 'Suchmaschinen' && $q['device'] === 'Mobil' && $q['country'] === 'Unbekannt' && $q['os'] === 'Unbekannt' && $q['utm_source'] === '(keine)' && $q['keyword'] === 'abc' );
assert( ! in_array( 'calendar', $secs, true ) && in_array( 'kpis', $secs, true ) );                       // Kalender nur auf Wunsch
assert( in_array( 'calendar', StatsApi::parse( [ 'sections' => 'all' ] )[1], true ) );
assert( StatsApi::parse( [ 'sections' => 'kpis, series,kpis' ] )[1] === [ 'kpis', 'series' ] );
assert( is_string( StatsApi::parse( [ 'sections' => 'kpis,nope' ] ) ) && str_contains( StatsApi::parse( [ 'sections' => 'nope' ] ), 'nope' ) );
assert( is_string( StatsApi::parse( [ 'range' => 'yesterday' ] ) ) && is_string( StatsApi::parse( [ 'bots' => 'x' ] ) ) );
assert( is_string( StatsApi::parse( [ 'country' => [ 'DE' ] ] ) ) );                                         // Array statt Text → 400

// API: Antwort bauen (Codes statt deutscher Kategorien, JSON-tauglich, nur gewünschte Abschnitte)
$ar = StatsMetrics::compute( $dl, $dc, $df + [ 'range' => '7d', 'bots' => 'all' ], $B, $own );
$ar['lifecycle'] = StatsMetrics::lifecycle( $lrows, $llinks, [ 'now' => $now, 'offset' => 0, 'bots' => 'all' ], $B );
$rep  = [ 'filters' => $df + [ 'range' => '7d', 'country' => 'Unbekannt', 'device' => 'Mobil' ], 'result' => $ar, 'links' => $dl ];
$full = StatsApi::build( $rep, array_keys( StatsApi::SECTIONS ), static fn( $kw ) => "https://sho.rt/$kw" );
json_encode( $full, JSON_THROW_ON_ERROR );
assert( array_keys( $full ) === [ 'meta', ...array_keys( StatsApi::SECTIONS ) ] );
assert( $full['meta']['api_version'] === 1 && $full['meta']['filters'] === [ 'bots' => 'all', 'country' => 'unknown', 'device' => 'mobile' ] );
assert( $full['kpis']['clicks'] === [ 'value' => 3, 'trend_percent' => null ] );
assert( array_column( $full['referrer_groups'], 'group' ) === [ 'direct', 'social' ] || array_column( $full['referrer_groups'], 'group' ) === [ 'social', 'direct' ] );
assert( in_array( [ 'country' => null, 'clicks' => 1 ], $full['countries'], true ) );                        // "Unbekannt" → null
assert( array_column( $full['devices'], 'name' ) === [ 'desktop', 'mobile' ] );
assert( $full['top_links'][0]['short_url'] === 'https://sho.rt/a' && $full['top_links'][0]['clicks'] === 2 );
assert( array_column( $full['lifecycle']['first_click']['buckets'], 'bucket' ) === [ 'le_1h', 'h1_h24', 'd1_d7', 'gt_d7', 'never' ] );
assert( $full['calendar']['days'][0] === [ 'date' => '2026-01-01', 'clicks' => 50 ] );
$part = StatsApi::build( $rep, [ 'kpis', 'devices' ], static fn( $kw ) => $kw );
assert( array_keys( $part ) === [ 'meta', 'kpis', 'devices' ] );

echo "OK\n";
