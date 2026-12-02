<?php
/**
 * Tests for StatsMetrics: key figures, filters, lifecycle, concentration, cross-tabs and referrer sites.
 */

use PHPUnit\Framework\TestCase;

final class MetricsTest extends TestCase {

    private const HUMAN  = 'Mozilla/5.0 (Windows NT 10.0) Chrome/141.0 Safari/537.36';
    private const MOBILE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';

    /** Fixed "now": 2026-11-15 12:00 UTC */
    private int $now;

    protected function setUp(): void {
        $this->now = gmmktime( 12, 0, 0, 11, 15, 2026 );
    }

    /**
     * Filter set for a 7-day period ending now (all traffic, no previous period).
     *
     * @param array<string, mixed> $extra Overrides.
     * @return array<string, mixed>
     */
    private function filters( array $extra = [] ): array {
        return $extra + [
            'from' => $this->now - 7 * 86400, 'to' => $this->now + 1, 'prev_from' => null, 'now' => $this->now,
            'offset' => 0, 'bots' => 'all', 'domain' => '', 'keyword' => '',
        ];
    }

    /**
     * One click row.
     *
     * @return array<string, mixed>
     */
    private function click( string $keyword, int $age, string $referrer = 'direct', string $ua = self::HUMAN, string $country = '', string $ip = '1' ): array {
        return [ 't' => $this->now - $age, 'keyword' => $keyword, 'referrer' => $referrer, 'ua' => $ua, 'ip' => $ip, 'country' => $country ];
    }

    /**
     * Run compute() and return the click count.
     *
     * @param array<int, array<string, mixed>> $links  Links.
     * @param array<int, array<string, mixed>> $clicks Clicks.
     * @param array<string, mixed>             $extra  Filter overrides.
     */
    private function clicks_of( array $links, array $clicks, array $extra = [] ): int {
        $result = StatsMetrics::compute( $links, $clicks, $this->filters( $extra ), StatsClassifier::DEFAULT_BOTS, [ 'sho.rt' ] );
        return (int) $result['kpis']['clicks']['value'];
    }

    public function test_trend_handles_division_by_zero(): void {
        $this->assertNull( StatsMetrics::trend( 5, 0 ) );
        $this->assertEqualsWithDelta( 50.0, StatsMetrics::trend( 15, 10 ), 1e-9 );
    }

    public function test_compute_with_no_data(): void {
        $f = $this->filters( [ 'prev_from' => $this->now - 14 * 86400 ] );
        $r = StatsMetrics::compute( [], [], $f, StatsClassifier::DEFAULT_BOTS, [] );
        $this->assertSame( 0, (int) $r['kpis']['clicks']['value'] );
        $this->assertNull( $r['kpis']['clicks']['trend'] );
        $this->assertNull( $r['decay']['half_life'] );
        $this->assertSame( [], $r['bursts'] );
        $this->assertSame( 0.0, (float) $r['kpis']['zero_share']['value'] );
    }

    /**
     * Links and clicks for the main compute() scenario: link a (6 human + 1 bot click today, 1 old click), link b (new, no clicks).
     *
     * @return array{0:array<int, array<string, mixed>>, 1:array<int, array<string, mixed>>}
     */
    private function scenario(): array {
        $links  = [
            [ 'keyword' => 'a', 'url' => 'https://x.de/?utm_source=nl', 'title' => 'A', 'created' => $this->now - 10 * 86400, 'clicks' => 20 ],
            [ 'keyword' => 'b', 'url' => 'https://y.de/', 'title' => 'B', 'created' => $this->now - 2 * 86400, 'clicks' => 0 ],
        ];
        $clicks = [];
        for ( $i = 0; $i < 6; $i++ ) {  // burst: 6 clicks within 24 h, none before
            $clicks[] = $this->click( 'a', 3600 * ( $i + 1 ), 'direct', self::HUMAN, 'DE', "1.1.1.$i" );
        }
        $clicks[] = $this->click( 'a', 3600, 'direct', 'Slackbot-LinkExpanding', '', '9.9.9.9' );
        $clicks[] = $this->click( 'a', 9 * 86400, 'https://google.com', self::HUMAN, '', '2.2.2.2' );  // previous period
        return [ $links, $clicks ];
    }

    public function test_compute_key_figures_and_trend(): void {
        [ $links, $clicks ] = $this->scenario();
        $f = $this->filters( [ 'prev_from' => $this->now - 14 * 86400, 'bots' => 'human' ] );
        $r = StatsMetrics::compute( $links, $clicks, $f, StatsClassifier::DEFAULT_BOTS, [] );

        $this->assertSame( 6, (int) $r['kpis']['clicks']['value'] );
        $this->assertEqualsWithDelta( 500.0, $r['kpis']['clicks']['trend'], 1e-9, '6 clicks against 1 in the previous period' );
        $this->assertSame( 6, (int) $r['kpis']['unique']['value'] );
        $this->assertEqualsWithDelta( 100 / 7, $r['kpis']['bot_share']['value'], 1e-9, '1 bot click of 7' );
        $this->assertSame( 50.0, (float) $r['kpis']['zero_share']['value'], 'link b has no click' );
        $this->assertSame( 1, (int) $r['kpis']['links']['value'], 'link b is new in the period' );
        $this->assertSame( 6, $r['bursts']['a']['last24'] );
        $this->assertSame( [ 0, 0, 0, 0, 0, 0, 6 ], $r['bursts']['a']['spark'], 'daily clicks of the last 7 days, oldest first' );
        $this->assertSame( 6, array_sum( array_map( 'array_sum', $r['heatmap'] ) ) );
        $this->assertEquals( 0.0, $r['decay']['d7'], 'the link is 10 days old' );
        $this->assertSame( 6, array_sum( array_column( $r['series']['buckets'], 'human' ) ) );
        $this->assertSame( 1, array_sum( array_column( $r['series']['buckets'], 'bot' ) ), 'the time series ignores the traffic filter' );
    }

    public function test_compute_traffic_domain_and_all_time_filters(): void {
        [ $links, $clicks ] = $this->scenario();
        $f = $this->filters( [ 'prev_from' => $this->now - 14 * 86400 ] );

        $r = StatsMetrics::compute( $links, $clicks, [ 'bots' => 'bots' ] + $f, StatsClassifier::DEFAULT_BOTS, [] );
        $this->assertSame( 1, (int) $r['kpis']['clicks']['value'] );
        $this->assertSame( [ 'Unbekannt' => 1 ], $r['countries'] );

        $r = StatsMetrics::compute( $links, $clicks, [ 'domain' => 'y.de' ] + $f, StatsClassifier::DEFAULT_BOTS, [] );
        $this->assertSame( 0, (int) $r['kpis']['clicks']['value'] );
        $this->assertSame( 100.0, (float) $r['kpis']['zero_share']['value'] );

        $r = StatsMetrics::compute( $links, $clicks, [ 'from' => null, 'prev_from' => null, 'bots' => 'human' ] + $f, StatsClassifier::DEFAULT_BOTS, [] );
        $this->assertSame( 7, (int) $r['kpis']['clicks']['value'], '6 + 1 human clicks, the bot click is excluded' );
        $this->assertNull( $r['kpis']['clicks']['trend'], 'no trend for all time' );
    }

    public function test_drill_down_filters(): void {
        $links  = [
            [ 'keyword' => 'a', 'url' => 'https://x.de/?utm_source=nl', 'title' => 'A', 'created' => $this->now - 10 * 86400, 'clicks' => 0 ],
            [ 'keyword' => 'b', 'url' => 'https://y.de/', 'title' => 'B', 'created' => $this->now - 10 * 86400, 'clicks' => 0 ],
        ];
        $clicks = [
            $this->click( 'a', 100, 'https://t.co/x', self::HUMAN, 'DE', '1' ),
            $this->click( 'a', 200, 'direct', self::MOBILE, 'US', '2' ),
            $this->click( 'b', 300, 'direct', self::HUMAN, '', '3' ),
        ];
        $n = fn( array $extra ): int => $this->clicks_of( $links, $clicks, $extra );

        $this->assertSame( 3, $n( [] ) );
        $this->assertSame( 1, $n( [ 'country' => 'DE' ] ) );
        $this->assertSame( 1, $n( [ 'country' => 'Unbekannt' ] ), 'unknown = empty country code' );
        $this->assertSame( 1, $n( [ 'ref' => 'Social Media' ] ) );
        $this->assertSame( 2, $n( [ 'ref' => 'Direct / Dark Social' ] ) );
        $this->assertSame( 1, $n( [ 'device' => 'Mobil' ] ) );
        $this->assertSame( 1, $n( [ 'os' => 'iOS', 'country' => 'US' ] ), 'filters combine with AND' );
        $this->assertSame( 0, $n( [ 'os' => 'iOS', 'country' => 'DE' ] ) );
        $this->assertSame( 0, $n( [ 'browser' => 'Safari', 'ref' => 'Suchmaschinen' ] ) );
        $this->assertSame( 3, $n( [ 'device' => '' ] ), 'empty value = not set' );
        $this->assertSame( 1, $n( [ 'refhost' => 't.co' ] ) );
        $this->assertSame( 1, $n( [ 'refhost' => 'T.CO' ] ), 'host matching ignores case' );
        $this->assertSame( 0, $n( [ 'refhost' => 'x.example' ] ) );
    }

    public function test_pareto(): void {
        $links  = [ 'a' => [ 'created' => 0 ], 'b' => [ 'created' => 0 ], 'c' => [ 'created' => 0 ], 'd' => [ 'created' => 0 ], 'neu' => [ 'created' => 999 ] ];
        $clicks = array_merge( array_fill( 0, 6, [ 'keyword' => 'a' ] ), array_fill( 0, 2, [ 'keyword' => 'b' ] ), [ [ 'keyword' => 'c' ] ] );
        $p      = StatsMetrics::pareto( $links, $clicks, 100 );   // "neu" only exists after the period

        $this->assertSame( 4, $p['links'] );
        $this->assertSame( 9, $p['clicks'] );
        $this->assertEquals( 50.0, $p['links_for_80'] );
        $this->assertEqualsWithDelta( 600 / 9, $p['top10_share'], 1e-9, 'top 10 % of 4 links = 1 link' );
        $this->assertSame( [ 0.0, 0.0 ], $p['curve'][0] );
        $this->assertSame( [ 100.0, 100.0 ], end( $p['curve'] ) );
        $this->assertNull( StatsMetrics::pareto( $links, [], 100 )['links_for_80'], 'no clicks, no division by zero' );
    }

    /**
     * Lifetime fixtures: link "ever" clicked every month, "alt" long dormant, "bot" only by a bot, "nie" never.
     *
     * @return array{0:array<int, array<string, mixed>>, 1:array<string, array{created:int}>}
     */
    private function lifetime(): array {
        $rows = [];
        foreach ( [ '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10' ] as $month ) {
            $t      = (int) strtotime( "$month-10 UTC" );
            $rows[] = [ 'keyword' => 'ever', 'ua' => self::HUMAN, 'day' => "$month-10", 'first' => $t, 'last' => $t, 'n' => 3 ];
        }
        $t0     = gmmktime( 0, 0, 0, 1, 1, 2026 );
        $rows[] = [ 'keyword' => 'alt', 'ua' => self::HUMAN, 'day' => '2026-01-01', 'first' => $t0 + 1800, 'last' => $t0 + 86400 * 20, 'n' => 50 ];
        $rows[] = [ 'keyword' => 'bot', 'ua' => 'curl/8', 'day' => '2026-11-15', 'first' => $this->now - 60, 'last' => $this->now - 60, 'n' => 9 ];
        $links  = [
            'ever' => [ 'created' => (int) strtotime( '2026-05-01 UTC' ) ],
            'alt'  => [ 'created' => $t0 ],
            'bot'  => [ 'created' => $t0 ],
            'nie'  => [ 'created' => $t0 ],
        ];
        return [ $rows, $links ];
    }

    public function test_lifecycle_for_human_traffic(): void {
        [ $rows, $links ] = $this->lifetime();
        $lc               = StatsMetrics::lifecycle( $rows, $links, [ 'now' => $this->now, 'offset' => 0, 'bots' => 'human' ], StatsClassifier::DEFAULT_BOTS );

        $this->assertSame( [ 'alt' ], array_keys( $lc['dormant'] ) );
        $this->assertSame( 50, $lc['dormant']['alt']['total'] );
        $this->assertSame( [ 'ever' ], array_keys( $lc['evergreen'] ) );
        $this->assertSame( 18, $lc['evergreen']['ever']['total'] );
        $this->assertSame( [ '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10' ], $lc['months'] );
        $this->assertSame( 1, $lc['first_click']['≤ 1 h'] );
        $this->assertSame( 1, $lc['first_click']['> 7 Tage'] );
        $this->assertSame( 2, $lc['first_click']['Nie'], 'a bot-only link counts as never clicked for human traffic' );
    }

    public function test_lifecycle_calendar_and_all_traffic(): void {
        [ $rows, $links ] = $this->lifetime();
        $lc               = StatsMetrics::lifecycle( $rows, $links, [ 'now' => $this->now, 'offset' => 0, 'bots' => 'all' ], StatsClassifier::DEFAULT_BOTS );

        $this->assertSame( 9, $lc['calendar']['days']['2026-11-15'] );
        $this->assertSame( 50, $lc['calendar']['days']['2026-01-01'] );
        $this->assertSame( 50, $lc['calendar']['max'] );
        $this->assertSame( [ 2026 ], $lc['calendar']['years'] );
        $this->assertSame( '2026-01-01', array_key_first( $lc['calendar']['days'] ) );
        $this->assertSame( 1, $lc['first_click']['Nie'] );
        $this->assertSame( 1, $lc['dormant_count'] );
    }

    public function test_lifecycle_with_no_data(): void {
        $lc = StatsMetrics::lifecycle( [], [], [ 'now' => $this->now, 'offset' => 0, 'bots' => 'all' ], StatsClassifier::DEFAULT_BOTS );
        $this->assertNull( $lc['first_click_median'] );
        $this->assertSame( [], $lc['calendar']['days'] );
        $this->assertSame( 0, $lc['calendar']['max'] );
    }

    public function test_cross_tabs(): void {
        $cx = StatsMetrics::cross( [
            [ 't' => gmmktime( 21, 0, 0, 1, 5, 2026 ), 'ua' => self::MOBILE, 'referrer' => 'https://t.co/x' ],
            [ 't' => gmmktime( 21, 5, 0, 1, 5, 2026 ), 'ua' => self::MOBILE, 'referrer' => 'https://t.co/y' ],
            [ 't' => gmmktime( 10, 0, 0, 1, 5, 2026 ), 'ua' => self::HUMAN, 'referrer' => 'direct' ],
        ], 0, [] );

        $this->assertSame( [ 'Desktop', 'Mobil' ], $cx['devices'], 'fixed order, only devices that occur' );
        $this->assertSame( 2, $cx['device_hour']['Mobil'][21] );
        $this->assertSame( 1, $cx['device_hour']['Desktop'][10] );
        $this->assertSame( [ 'Social Media', 'Direct / Dark Social' ], array_keys( $cx['referrer_device'] ) );
        $this->assertSame( [ 'Mobil' => 2 ], $cx['referrer_device']['Social Media'] );
        $this->assertSame( [ 'devices' => [], 'device_hour' => [], 'referrer_device' => [] ], StatsMetrics::cross( [], 0, [] ) );
    }

    public function test_cross_tabs_respect_timezone_offset(): void {
        $cx = StatsMetrics::cross( [ [ 't' => gmmktime( 23, 0, 0, 1, 5, 2026 ), 'ua' => self::HUMAN, 'referrer' => 'direct' ] ], 2 * 3600, [] );
        $this->assertSame( 1, $cx['device_hour']['Desktop'][1], '23:00 UTC is 01:00 at UTC+2' );
    }

    public function test_referrer_hosts(): void {
        $rh = StatsMetrics::referrer_hosts( [
            [ 'referrer' => 'https://www.google.com/search?q=x' ], [ 'referrer' => 'https://google.com/' ],
            [ 'referrer' => 'https://mastodon.social/@a' ], [ 'referrer' => 'https://mastodon.social/@b' ], [ 'referrer' => 'https://mastodon.social/@c' ],
            [ 'referrer' => 'direct' ], [ 'referrer' => '' ], [ 'referrer' => 'kaputt' ],
            [ 'referrer' => 'https://sho.rt/page' ],
        ], [ 'sho.rt' ] );

        $this->assertSame( [ 'mastodon.social', 'google.com', 'sho.rt' ], array_keys( $rh['hosts'] ), 'www. removed, google.com merged' );
        $this->assertSame( [ 'n' => 3, 'group' => 'Fediverse/Mastodon' ], $rh['hosts']['mastodon.social'] );
        $this->assertSame( 2, $rh['hosts']['google.com']['n'] );
        $this->assertSame( 'Suchmaschinen', $rh['hosts']['google.com']['group'] );
        $this->assertSame( 'Eigene Domains', $rh['hosts']['sho.rt']['group'] );
        $this->assertSame( 3, $rh['none'], 'direct, empty and unreadable referrers have no host' );
        $this->assertSame( 3, $rh['distinct'] );
        $this->assertSame( 6, $rh['referred'] );
        $this->assertSame( array_keys( $rh['hosts'] ), array_keys( $rh['all'] ), 'few hosts: the list holds the same sites' );
        $this->assertSame( [ 'hosts' => [], 'all' => [], 'none' => 0, 'distinct' => 0, 'referred' => 0 ], StatsMetrics::referrer_hosts( [], [] ) );
    }

    public function test_fediverse_reach_counts_distinct_instances(): void {
        $mastodon = static fn( string $kw, string $host ): array => [ 'keyword' => $kw, 'ua' => "Mastodon/4.3.0 (http.rb/5.2.0; +https://$host/) Bot" ];
        $fedi     = StatsMetrics::fediverse( [
            $mastodon( 'a', 'chaos.social' ),
            $mastodon( 'a', 'chaos.social' ),   // repeated fetch of the same instance
            $mastodon( 'a', 'hachyderm.io' ),
            [ 'keyword' => 'b', 'ua' => 'Akkoma 3.10.0; https://ak.example.org <a@ak.example.org>' ],
            [ 'keyword' => 'b', 'ua' => self::HUMAN ],
        ] );

        $this->assertSame( 3, $fedi['instances'] );
        $this->assertSame( 2, $fedi['links'] );
        $this->assertSame( 4, $fedi['fetches'] );
        $this->assertSame( [ 'a' => 2, 'b' => 1 ], $fedi['by_link'] );
        $this->assertSame( [ 'Mastodon' => 2, 'Akkoma' => 1 ], $fedi['software'] );
        $this->assertSame( 0, StatsMetrics::fediverse( [] )['instances'] );
    }

    public function test_visitors_new_vs_returning(): void {
        $day    = 86400;
        $cur    = [
            $this->click( 'a', 0, ip: '1' ),
            $this->click( 'a', 2 * $day, ip: '1' ),   // same visitor, second day → returning
            $this->click( 'a', 0, ip: '2' ),          // seen in previous period → returning
            $this->click( 'a', 0, ip: '3' ),          // new
            $this->click( 'a', 60, ip: '3' ),         // same day → still new
        ];
        $prev   = [ $this->click( 'a', 10 * $day, ip: '2' ) ];
        $this->assertSame( [ 'new' => 1, 'returning' => 2 ], StatsMetrics::visitors( $cur, $prev, 0 ) );
        $this->assertSame( [ 'new' => 0, 'returning' => 0 ], StatsMetrics::visitors( [], [], 0 ) );
    }

    public function test_movers(): void {
        $cur  = [ ...array_fill( 0, 5, $this->click( 'up', 0 ) ), $this->click( 'same', 0 ), $this->click( 'down', 0 ) ];
        $prev = [ ...array_fill( 0, 1, $this->click( 'up', 0 ) ), $this->click( 'same', 0 ), ...array_fill( 0, 4, $this->click( 'down', 0 ) ), $this->click( 'gone', 0 ) ];
        $m    = StatsMetrics::movers( $cur, $prev );
        $this->assertSame( [ 'up' => [ 'now' => 5, 'before' => 1, 'delta' => 4 ] ], $m['up'] );
        $this->assertSame( [ 'down', 'gone' ], array_keys( $m['down'] ), 'largest drop first, links without any click now included' );
        $this->assertSame( -3, $m['down']['down']['delta'] );
    }

    public function test_link_age_buckets_and_peak_days(): void {
        $links  = [ 'a' => [ 'created' => $this->now - 40 * 86400 ] ];
        $clicks = [ $this->click( 'a', 0 ), $this->click( 'a', 86400 * 38 ), $this->click( 'a', 86400 * 39 + 1 ) ];
        $age    = StatsMetrics::link_age( $clicks, $links );
        $this->assertSame( [ '≤ 1 Tag', '1–7 Tage', '7–30 Tage', '30–90 Tage', '> 90 Tage' ], array_keys( $age ) );
        $this->assertSame( [ 1, 1, 0, 1, 0 ], array_values( $age ) );   // link age 1 d − 1 s, 2 d, 40 d

        $peaks = StatsMetrics::peak_days( [ $this->click( 'a', 0 ), $this->click( 'b', 60 ), $this->click( 'b', 120 ), $this->click( 'a', 86400 ) ], 0, 1 );
        $this->assertSame( [ '2026-11-15' => [ 'n' => 3, 'keyword' => 'b', 'keyword_n' => 2 ] ], $peaks );
    }

    public function test_bot_families(): void {
        $bots = [
            [ 'ua' => 'Mozilla/5.0 (compatible; GPTBot/1.2)', 'bot' => true ],
            [ 'ua' => 'Mozilla/5.0 (compatible; Googlebot/2.1)', 'bot' => true ],
            [ 'ua' => 'Mastodon/4.3.0 (http.rb/5.2.0; +https://chaos.social/) Bot', 'bot' => true ],
            [ 'ua' => 'curl/8.0', 'bot' => true ],
            [ 'ua' => self::HUMAN, 'bot' => false ],
        ];
        $this->assertSame(
            [ 'KI-Crawler' => 1, 'Suchmaschinen-Crawler' => 1, 'Fediverse' => 1, 'Skripte/Tools' => 1 ],
            StatsMetrics::bot_families( $bots )
        );
    }
}
