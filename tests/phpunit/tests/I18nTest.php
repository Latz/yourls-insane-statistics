<?php
/**
 * Tests for StatsI18n: language detection, translation, number and country formats.
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class I18nTest extends TestCase {

    protected function tearDown(): void {
        StatsI18n::set( 'de' );
    }

    /**
     * @return array<string, array{0:string, 1:string}>
     */
    public static function accept_language_provider(): array {
        return [
            'German first'          => [ 'de-DE,de;q=0.9,en;q=0.8', 'de' ],
            'English first'         => [ 'en-US,en;q=0.9,de;q=0.8', 'en' ],
            'first supported by q'  => [ 'fr-FR,fr;q=0.9,de;q=0.7,en;q=0.5', 'de' ],
            'q decides over order'  => [ 'fr,en;q=0.2,de;q=0.4', 'de' ],
            'unsupported falls back' => [ 'fr-FR', 'en' ],
            'empty falls back'      => [ '', 'en' ],
            'q=0 means unwanted'    => [ 'de;q=0,en', 'en' ],
        ];
    }

    #[DataProvider( 'accept_language_provider' )]
    public function test_detect( string $header, string $expected ): void {
        $this->assertSame( $expected, StatsI18n::detect( $header ) );
    }

    public function test_translation_and_formats_in_english(): void {
        StatsI18n::set( 'en' );
        $this->assertSame( 'Clicks', StatsI18n::t( 'Klicks' ) );
        $this->assertSame( 'Based on 1,234 clicks', StatsI18n::t( 'Basis: %s Klicks', '1,234' ) );
        $this->assertSame( 'gibt es nicht', StatsI18n::t( 'gibt es nicht' ), 'missing translation falls back to German' );
        $this->assertSame( '1,234.5', StatsI18n::num( 1234.5, 1 ) );
        $this->assertSame( '%', StatsI18n::pct_suffix() );
        $this->assertSame( 'Mon', StatsI18n::weekdays()[0] );
    }

    public function test_formats_in_german(): void {
        StatsI18n::set( 'de' );
        $this->assertSame( 'Klicks', StatsI18n::t( 'Klicks' ) );
        $this->assertSame( '1.234,5', StatsI18n::num( 1234.5, 1 ) );
        $this->assertSame( ' %', StatsI18n::pct_suffix() );
        $this->assertSame( 'Mo', StatsI18n::weekdays()[0] );
    }

    public function test_unsupported_language_falls_back(): void {
        StatsI18n::set( 'xx' );
        $this->assertSame( StatsI18n::LANGS[0], StatsI18n::lang() );
    }

    public function test_country_names(): void {
        if ( ! class_exists( 'Locale' ) ) {
            $this->markTestSkipped( 'PHP extension intl missing' );
        }
        StatsI18n::set( 'en' );
        $this->assertSame( 'Germany', StatsI18n::country( 'DE' ) );
        $this->assertSame( 'Unknown', StatsI18n::country( 'Unbekannt' ) );
        StatsI18n::set( 'de' );
        $this->assertSame( 'Deutschland', StatsI18n::country( 'DE' ) );
        $this->assertSame( 'Vereinigte Staaten', StatsI18n::country( 'US' ) );
    }
}
