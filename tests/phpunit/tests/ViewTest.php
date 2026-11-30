<?php
/**
 * Tests for the rendered page (StatsView through StatsPlugin::render()) against the real YOURLS data, read-only.
 */

use PHPUnit\Framework\TestCase;

final class ViewTest extends TestCase {

    protected function tearDown(): void {
        $_GET = [];
        StatsI18n::set( 'de' );
    }

    /**
     * Render the page for a filter set.
     *
     * @param array<string, string> $query Filter parameters like in the URL.
     * @param string                $lang  de or en.
     */
    private function page( array $query = [], string $lang = 'de' ): string {
        StatsI18n::set( $lang );
        $_GET = $query + [ 'range' => 'all', 'bots' => 'all' ];
        ob_start();
        StatsPlugin::render();
        return (string) ob_get_clean();
    }

    /**
     * Chart data block of a rendered page.
     *
     * @return array<string, mixed>
     */
    private function data_of( string $html ): array {
        $this->assertSame( 1, preg_match( '#<script type="application/json" id="ystats-data">(.*?)</script>#s', $html, $m ) );
        $data = json_decode( $m[1], true, 512, JSON_THROW_ON_ERROR );
        $this->assertIsArray( $data );
        return $data;
    }

    public function test_page_is_a_complete_document_with_chart_data(): void {
        $html = $this->page();
        $this->assertStringStartsWith( '<!doctype html>', $html );
        $this->assertStringContainsString( '<html lang="de">', $html );
        $this->assertStringContainsString( 'id="ystats-theme"', $html );
        $this->assertStringContainsString( 'id="ystats-lang"', $html );

        $data = $this->data_of( $html );
        foreach ( [ 'series', 'heatmap', 'decay', 'map', 'dist', 'pareto', 'cross', 'calendar', 'i18n', 'distMeta' ] as $key ) {
            $this->assertArrayHasKey( $key, $data );
        }
        $this->assertSame( 'de-DE', $data['i18n']['locale'] );
    }

    public function test_every_card_has_a_unique_id_and_a_known_group(): void {
        $html = $this->page();
        preg_match_all( '#data-card="([^"]+)" data-group="([a-z]+)"#', $html, $m );

        $this->assertNotEmpty( $m[1] );
        $this->assertSame( $m[1], array_values( array_unique( $m[1] ) ), 'card ids are unique' );
        $this->assertSame( [], array_diff( array_unique( $m[2] ), [ 'time', 'origin', 'links', 'tech' ] ) );
        $this->assertSame( count( $m[1] ), substr_count( $html, 'class="btn ystats-hide"' ), 'each card can be hidden' );
        $this->assertSame( count( $m[1] ), substr_count( $html, 'class="btn ystats-drag"' ), 'each card can be moved' );
    }

    public function test_page_is_translated(): void {
        $de = $this->page( [], 'de' );
        $en = $this->page( [], 'en' );
        $this->assertStringContainsString( 'Statistik &amp; Analyse', $de );
        $this->assertStringContainsString( 'Statistics &amp; Analytics', $en );
        $this->assertStringContainsString( '<html lang="en">', $en );
        $this->assertSame( 'en-US', $this->data_of( $en )['i18n']['locale'] );
    }

    public function test_drill_filters_show_as_chips_and_hidden_fields(): void {
        $html = $this->page( [ 'country' => 'DE', 'ref' => 'Social Media' ] );
        $this->assertSame( 2, substr_count( $html, 'ystats-chip"' ) );
        $this->assertStringContainsString( 'Land: Deutschland', $html );
        $this->assertStringContainsString( 'Referrer: Social Media', $html );
        $this->assertStringContainsString( '<input type="hidden" name="country" value="DE">', $html, 'filters survive "Apply"' );
        $this->assertStringContainsString( 'Alle Filter entfernen', $html );
        $this->assertStringContainsString( 'berücksichtigen diese Filter nicht', $html, 'lifetime cards do not react to click-level filters' );
    }

    public function test_page_without_filters_shows_the_tip(): void {
        $html = $this->page();
        $this->assertStringContainsString( 'ystats-tip', $html );
        $this->assertStringNotContainsString( 'ystats-chip"', $html );
    }

    public function test_filter_values_are_escaped(): void {
        $html = $this->page( [ 'country' => '<script>alert(1)</script>', 'ref' => 'x" onfocus="y', 'keyword' => '"><img src=x>' ] );
        $this->assertStringNotContainsString( '<script>alert(1)', $html );
        $this->assertStringNotContainsString( '<img src=x>', $html );
        $this->assertStringNotContainsString( 'value="x" onfocus', $html );
        $this->assertStringContainsString( '&lt;script&gt;', $html );
    }

    public function test_empty_selection_shows_empty_states_instead_of_charts(): void {
        $html = $this->page( [ 'range' => 'all', 'keyword' => 'no-such-link-keyword' ] );
        $this->assertStringNotContainsString( 'data-chart=', $html );
        $this->assertStringContainsString( 'Keine Daten für diese Auswahl.', $html );
    }

    public function test_chart_data_marks_bars_with_their_drill_filter(): void {
        $dist = $this->data_of( $this->page() )['dist'];
        $this->assertSame( 'ref', $dist['referrers'][0]['f'][0] );
        $this->assertSame( 'country', $dist['countries'][0]['f'][0] );
        $this->assertSame( 'keyword', $dist['top_range'][0]['f'][0] );
        $this->assertSame( 'refhost', $dist['ref_hosts'][0]['f'][0] );
        $this->assertSame( 'site', $dist['ref_hosts'][0]['hrefKind'] );
    }

    public function test_page_serves_the_settings_dialog_with_a_nonce(): void {
        $html = $this->page();
        $this->assertStringContainsString( 'id="ystats-settings"', $html );
        $this->assertStringContainsString( 'name="bot_patterns"', $html );
        $this->assertStringContainsString( 'name="nonce"', $html );
    }
}
