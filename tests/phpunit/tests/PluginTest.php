<?php
/**
 * Tests for StatsPlugin: reading filters, the shared report and the protection of public installs.
 */

use PHPUnit\Framework\TestCase;

final class PluginTest extends TestCase {

    /** 2026-11-15 12:00 UTC */
    private int $now;

    protected function setUp(): void {
        $this->now = gmmktime( 12, 0, 0, 11, 15, 2026 );
    }

    public function test_filters_defaults(): void {
        $f = StatsPlugin::filters( [], $this->now, 0 );
        $this->assertSame( '30d', $f['range'] );
        $this->assertSame( 'human', $f['bots'] );
        $this->assertSame( $this->now - 30 * 86400, $f['from'] );
        $this->assertSame( $this->now + 1, $f['to'] );
        $this->assertSame( $f['from'] - 30 * 86400 - 1, $f['prev_from'], 'previous period of the same length directly before' );
        $this->assertSame( '', $f['keyword'] );
        $this->assertSame( '', $f['country'] );
    }

    public function test_filters_ignore_invalid_values(): void {
        $f = StatsPlugin::filters( [ 'range' => 'forever', 'bots' => 'x', 'domain' => [ 'a' ], 'country' => [ 'DE' ] ], $this->now, 0 );
        $this->assertSame( '30d', $f['range'] );
        $this->assertSame( 'human', $f['bots'] );
        $this->assertSame( '', $f['domain'] );
        $this->assertSame( '', $f['country'], 'array values are ignored' );
    }

    public function test_filters_periods(): void {
        $today = StatsPlugin::filters( [ 'range' => 'today' ], $this->now, 0 );
        $this->assertSame( gmmktime( 0, 0, 0, 11, 15, 2026 ), $today['from'] );

        $local = StatsPlugin::filters( [ 'range' => 'today' ], $this->now, 2 * 3600 );
        $this->assertSame( gmmktime( 22, 0, 0, 11, 14, 2026 ), $local['from'], 'local midnight at UTC+2' );

        $all = StatsPlugin::filters( [ 'range' => 'all' ], $this->now, 0 );
        $this->assertNull( $all['from'] );
        $this->assertNull( $all['prev_from'], 'no previous period for all time' );
        $this->assertNull( StatsPlugin::load_from( $all ), 'all time loads the whole log' );
    }

    public function test_filters_custom_range(): void {
        $f = StatsPlugin::filters( [ 'range' => 'custom', 'start' => '2026-11-01', 'end' => '2026-11-15' ], $this->now, 0 );
        $this->assertSame( 'custom', $f['range'] );
        $this->assertSame( gmmktime( 0, 0, 0, 11, 1, 2026 ), $f['from'] );
        $this->assertSame( gmmktime( 0, 0, 0, 11, 16, 2026 ), $f['to'], 'the end day is included' );
        $this->assertSame( gmmktime( 0, 0, 0, 10, 17, 2026 ), $f['prev_from'] );
    }

    public function test_filters_fall_back_for_invalid_custom_range(): void {
        foreach ( [ [ '2026-13-01', '2026-01-02' ], [ '2026-02-01', '2026-01-02' ], [ '', '' ] ] as [ $start, $end ] ) {
            $f = StatsPlugin::filters( [ 'range' => 'custom', 'start' => $start, 'end' => $end ], $this->now, 0 );
            $this->assertSame( '30d', $f['range'] );
        }
    }

    public function test_filters_normalise_and_limit_drill_values(): void {
        $f = StatsPlugin::filters( [ 'domain' => ' Example.ORG ', 'keyword' => ' abc ', 'ref' => 'Suchmaschinen', 'country' => str_repeat( 'x', 300 ) ], $this->now, 0 );
        $this->assertSame( 'example.org', $f['domain'] );
        $this->assertSame( 'abc', $f['keyword'] );
        $this->assertSame( 'Suchmaschinen', $f['ref'] );
        $this->assertSame( 100, strlen( $f['country'] ), 'values are limited in length' );
    }

    public function test_load_from_covers_previous_period_and_burst_window(): void {
        $f = StatsPlugin::filters( [ 'range' => 'today' ], $this->now, 0 );
        $this->assertSame( $this->now - 7 * 86400, StatsPlugin::load_from( $f ), 'the 7-day burst window is older than the previous day' );
    }

    public function test_report_has_all_parts(): void {
        $report = StatsPlugin::report( [ 'range' => '7d' ] );
        $this->assertSame( [ 'filters', 'result', 'links', 'bots', 'own_hosts' ], array_keys( $report ) );
        $this->assertSame( '7d', $report['filters']['range'] );
        $this->assertArrayHasKey( 'lifecycle', $report['result'] );
        $this->assertContains( 'bot', StatsClassifier::DEFAULT_BOTS );
        $this->assertNotSame( [], $report['bots'] );
    }

    public function test_report_can_skip_the_lifecycle_query(): void {
        $report = StatsPlugin::report( [ 'range' => '7d' ], false );
        $this->assertArrayNotHasKey( 'lifecycle', $report['result'] );
        $this->assertArrayHasKey( 'kpis', $report['result'] );
    }

    public function test_public_install_is_refused(): void {
        $script = dirname( __DIR__, 2 ) . '/guard.php';
        exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $script ) . ' 2>&1', $output, $status );
        $this->assertSame( 0, $status, implode( "\n", $output ) );
        $this->assertSame( 'OK', trim( implode( "\n", $output ) ) );
    }
}
