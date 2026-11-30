<?php
/**
 * Tests for the API action "analytics": parameter parsing, response building and the action itself.
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ApiTest extends TestCase {

    private const HUMAN  = 'Mozilla/5.0 (Windows NT 10.0) Chrome/141.0 Safari/537.36';
    private const MOBILE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';

    protected function tearDown(): void {
        yourls_remove_all_filters( 'is_private' );
        $_REQUEST = [];
    }

    public function test_register_action_adds_analytics(): void {
        $this->assertSame( 'StatsApi::api_action', StatsApi::register_action( [ 'other' => 'x' ] )['analytics'] );
        $this->assertArrayHasKey( 'analytics', yourls_apply_filter( 'api_actions', [] ), 'the plugin hooks into api_actions' );
    }

    public function test_parse_translates_api_codes_to_page_filters(): void {
        $parsed = StatsApi::parse( [
            'range' => '7d', 'referrer_group' => 'search', 'device' => 'mobile', 'country' => 'unknown', 'os' => 'unknown',
            'utm_source' => '(none)', 'link' => 'abc', 'referrer_site' => 'mastodon.social',
        ] );
        $this->assertIsArray( $parsed );
        [ $query, $sections ] = $parsed;

        $this->assertSame( 'Suchmaschinen', $query['ref'] );
        $this->assertSame( 'Mobil', $query['device'] );
        $this->assertSame( 'Unbekannt', $query['country'] );
        $this->assertSame( 'Unbekannt', $query['os'] );
        $this->assertSame( '(keine)', $query['utm_source'] );
        $this->assertSame( 'abc', $query['keyword'] );
        $this->assertSame( 'mastodon.social', $query['refhost'] );
        $this->assertContains( 'kpis', $sections );
        $this->assertNotContains( 'calendar', $sections, 'the calendar is large, only on request' );
    }

    /**
     * Sections of a successfully parsed request.
     *
     * @return string[]
     */
    private function sections_of( string $sections ): array {
        $parsed = StatsApi::parse( [ 'sections' => $sections ] );
        $this->assertIsArray( $parsed );
        return $parsed[1];
    }

    public function test_parse_sections(): void {
        $this->assertContains( 'calendar', $this->sections_of( 'all' ) );
        $this->assertSame( [ 'kpis', 'series' ], $this->sections_of( 'kpis, series,kpis' ), 'trimmed and de-duplicated' );
    }

    /**
     * @return array<string, array{0:array<string, mixed>, 1:string}>
     */
    public static function invalid_provider(): array {
        return [
            'unknown section'       => [ [ 'sections' => 'kpis,nope' ], 'nope' ],
            'only unknown section'  => [ [ 'sections' => 'nope' ], 'nope' ],
            'invalid range'         => [ [ 'range' => 'yesterday' ], 'range' ],
            'invalid bots'          => [ [ 'bots' => 'x' ], 'bots' ],
            'array instead of text' => [ [ 'country' => [ 'DE' ] ], 'country' ],
            'invalid date'          => [ [ 'range' => 'custom', 'start' => '2026-13-01', 'end' => '2026-01-02' ], 'start' ],
            'end before start'      => [ [ 'range' => 'custom', 'start' => '2026-02-01', 'end' => '2026-01-02' ], 'start' ],
            'custom without dates'  => [ [ 'range' => 'custom' ], 'start' ],
        ];
    }

    /**
     * @param array<string, mixed> $request
     */
    #[DataProvider( 'invalid_provider' )]
    public function test_parse_rejects_invalid_parameters( array $request, string $needle ): void {
        $result = StatsApi::parse( $request );
        $this->assertIsString( $result );
        $this->assertStringContainsString( $needle, $result );
    }

    public function test_parse_accepts_valid_custom_range(): void {
        $parsed = StatsApi::parse( [ 'range' => 'custom', 'start' => '2026-11-01', 'end' => '2026-11-15' ] );
        $this->assertIsArray( $parsed );
        $this->assertSame( 'custom', $parsed[0]['range'] );
    }

    /**
     * A report like StatsPlugin::report() returns it, built from fixed data.
     *
     * @return array{filters:array<string, mixed>, result:array<string, mixed>, links:array<int, array<string, mixed>>}
     */
    private function report(): array {
        $now    = gmmktime( 12, 0, 0, 11, 15, 2026 );
        $links  = [
            [ 'keyword' => 'a', 'url' => 'https://x.de/?utm_source=nl', 'title' => 'A', 'created' => $now - 10 * 86400, 'clicks' => 0 ],
            [ 'keyword' => 'b', 'url' => 'https://y.de/', 'title' => 'B', 'created' => $now - 10 * 86400, 'clicks' => 0 ],
        ];
        $click  = static fn( string $kw, int $age, string $ref, string $ua, string $cc ): array => [
            't' => $now - $age, 'keyword' => $kw, 'referrer' => $ref, 'ua' => $ua, 'ip' => (string) $age, 'country' => $cc,
        ];
        $clicks = [
            $click( 'a', 100, 'https://t.co/x', self::HUMAN, 'DE' ),
            $click( 'a', 200, 'direct', self::MOBILE, 'US' ),
            $click( 'b', 300, 'direct', self::HUMAN, '' ),
        ];
        $f      = [
            'range' => '7d', 'from' => $now - 7 * 86400, 'to' => $now + 1, 'prev_from' => null, 'now' => $now, 'offset' => 0,
            'bots' => 'all', 'domain' => '', 'keyword' => '',
        ];
        $result = StatsMetrics::compute( $links, $clicks, $f, StatsClassifier::DEFAULT_BOTS, [] );
        // Drill-down filters only appear in meta.filters here; computing with them would leave no click in this tiny data set.
        $f     += [ 'country' => 'Unbekannt', 'device' => 'Mobil' ];

        $t0                  = gmmktime( 0, 0, 0, 1, 1, 2026 );
        $result['lifecycle'] = StatsMetrics::lifecycle(
            [ [ 'keyword' => 'alt', 'ua' => self::HUMAN, 'day' => '2026-01-01', 'first' => $t0 + 1800, 'last' => $t0 + 86400 * 20, 'n' => 50 ] ],
            [ 'alt' => [ 'created' => $t0 ], 'nie' => [ 'created' => $t0 ] ],
            [ 'now' => $now, 'offset' => 0, 'bots' => 'all' ],
            StatsClassifier::DEFAULT_BOTS
        );
        return [ 'filters' => $f, 'result' => $result, 'links' => $links ];
    }

    public function test_build_returns_language_neutral_json(): void {
        $data = StatsApi::build( $this->report(), array_keys( StatsApi::SECTIONS ), static fn( string $kw ): string => "https://sho.rt/$kw" );
        json_encode( $data, JSON_THROW_ON_ERROR );   // must be encodable

        $this->assertSame( [ 'meta', ...array_keys( StatsApi::SECTIONS ) ], array_keys( $data ) );
        $this->assertSame( 1, $data['meta']['api_version'] );
        $this->assertSame( [ 'bots' => 'all', 'country' => 'unknown', 'device' => 'mobile' ], $data['meta']['filters'] );
        $this->assertSame( [ 'value' => 3, 'trend_percent' => null ], $data['kpis']['clicks'] );
        $this->assertEqualsCanonicalizing( [ 'direct', 'social' ], array_column( $data['referrer_groups'], 'group' ) );
        $this->assertContains( [ 'country' => null, 'clicks' => 1 ], $data['countries'], 'unknown country is null' );
        $this->assertSame( [ 'desktop', 'mobile' ], array_column( $data['devices'], 'name' ) );
        $this->assertSame( 'https://sho.rt/a', $data['top_links'][0]['short_url'] );
        $this->assertSame( 2, $data['top_links'][0]['clicks'] );
        $this->assertSame( [ 'le_1h', 'h1_h24', 'd1_d7', 'gt_d7', 'never' ], array_column( $data['lifecycle']['first_click']['buckets'], 'bucket' ) );
        $this->assertSame( [ 'date' => '2026-01-01', 'clicks' => 50 ], $data['calendar']['days'][0] );
    }

    public function test_build_includes_only_requested_sections(): void {
        $data = StatsApi::build( $this->report(), [ 'kpis', 'devices' ], static fn( string $kw ): string => $kw );
        $this->assertSame( [ 'meta', 'kpis', 'devices' ], array_keys( $data ) );
    }

    public function test_build_rejects_unknown_section(): void {
        $this->expectException( InvalidArgumentException::class );
        StatsApi::build( $this->report(), [ 'nope' ], static fn( string $kw ): string => $kw );
    }

    public function test_action_returns_data_on_private_install(): void {
        $_REQUEST = [ 'range' => '7d', 'sections' => 'kpis,devices' ];
        $response = StatsApi::api_action();

        $this->assertSame( '200', $response['statusCode'] );
        $this->assertSame( [ 'meta', 'kpis', 'devices' ], array_keys( $response['analytics'] ) );
        $this->assertSame( '7d', $response['analytics']['meta']['period']['range'] );
    }

    public function test_action_defaults_skip_the_calendar(): void {
        $_REQUEST = [];
        $response = StatsApi::api_action();
        $this->assertArrayHasKey( 'lifecycle', $response['analytics'] );
        $this->assertArrayNotHasKey( 'calendar', $response['analytics'] );
    }

    public function test_action_answers_400_for_invalid_parameters(): void {
        $_REQUEST = [ 'range' => 'yesterday' ];
        $response = StatsApi::api_action();
        $this->assertSame( '400', $response['errorCode'] );
        $this->assertArrayNotHasKey( 'analytics', $response );
    }

    public function test_action_refuses_on_public_install(): void {
        yourls_add_filter( 'is_private', static fn() => false );
        $response = StatsApi::api_action();
        $this->assertSame( '403', $response['errorCode'] );
        $this->assertArrayNotHasKey( 'analytics', $response );
    }
}
