<?php
/**
 * Tests for StatsClassifier: bots, referrer groups, user agents and Fediverse previews.
 */

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ClassifierTest extends TestCase {

    private const DESKTOP_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0 Safari/537.36';
    private const IPHONE_UA  = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';

    /**
     * @return array<string, array{0:string, 1:bool}>
     */
    public static function bot_provider(): array {
        return [
            'empty user agent'  => [ '', true ],
            'Googlebot'         => [ 'Mozilla/5.0 (compatible; Googlebot/2.1)', true ],
            'Mastodon preview'  => [ 'Mastodon/4.3.0 (http.rb/5.2.0; +https://chaos.social/)', true ],
            'WhatsApp preview'  => [ 'WhatsApp/2.23.20.0', true ],
            'GoToSocial'        => [ 'gotosocial (+https://gts.example.net) gotosocial/0.16.0', true ],
            'desktop browser'   => [ self::DESKTOP_UA, false ],
        ];
    }

    #[DataProvider( 'bot_provider' )]
    public function test_is_bot( string $user_agent, bool $expected ): void {
        $this->assertSame( $expected, StatsClassifier::is_bot( $user_agent, StatsClassifier::DEFAULT_BOTS ) );
    }

    public function test_is_bot_ignores_empty_patterns(): void {
        $this->assertFalse( StatsClassifier::is_bot( self::DESKTOP_UA, [ '' ] ) );
    }

    /**
     * @return array<string, array{0:string, 1:string}>
     */
    public static function referrer_provider(): array {
        return [
            'direct'            => [ 'direct', 'Direct / Dark Social' ],
            'empty'             => [ '', 'Direct / Dark Social' ],
            'search engine'     => [ 'https://www.google.de/', 'Suchmaschinen' ],
            'Bluesky'           => [ 'https://bsky.app/profile/x', 'Bluesky' ],
            'Fediverse'         => [ 'https://chaos.social/@x', 'Fediverse/Mastodon' ],
            'short link host'   => [ 'https://t.co/abc', 'Social Media' ],
            'reddit'            => [ 'https://www.reddit.com/r/x', 'Social Media' ],
            'own subdomain'     => [ 'https://blog.sho.rt/post', 'Eigene Domains' ],
            'other website'     => [ 'https://example.org/', 'Sonstige Websites' ],
            'not a URL'         => [ 'kaputt', 'Unbekannt' ],
        ];
    }

    #[DataProvider( 'referrer_provider' )]
    public function test_referrer_group( string $referrer, string $expected ): void {
        $this->assertSame( $expected, StatsClassifier::referrer_group( $referrer, [ 'sho.rt' ] ) );
    }

    public function test_host(): void {
        $this->assertSame( 'example.org', StatsClassifier::host( 'https://WWW.Example.org/x' ) );
        $this->assertSame( '', StatsClassifier::host( 'kaputt' ) );
    }

    /**
     * @return array<string, array{0:string, 1:array<string, string>}>
     */
    public static function user_agent_provider(): array {
        return [
            'iPhone Safari'  => [ self::IPHONE_UA, [ 'device' => 'Mobil', 'os' => 'iOS', 'browser' => 'Safari' ] ],
            'Edge on Windows' => [ self::DESKTOP_UA . ' Edg/141.0', [ 'device' => 'Desktop', 'os' => 'Windows', 'browser' => 'Edge' ] ],
            'Android tablet' => [
                'Mozilla/5.0 (Linux; Android 14; SM-X710) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0 Safari/537.36',
                [ 'device' => 'Tablet', 'os' => 'Android', 'browser' => 'Chrome' ],
            ],
            'in-app WebView' => [
                'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148',
                [ 'device' => 'Mobil', 'os' => 'iOS', 'browser' => 'In-App/WebView' ],
            ],
            'empty'          => [ '', [ 'device' => 'Unbekannt', 'os' => 'Unbekannt', 'browser' => 'Unbekannt' ] ],
        ];
    }

    /**
     * @param array<string, string> $expected
     */
    #[DataProvider( 'user_agent_provider' )]
    public function test_parse_ua( string $user_agent, array $expected ): void {
        $this->assertSame( $expected, StatsClassifier::parse_ua( $user_agent ) );
    }

    /**
     * @return array<string, array{0:string, 1:array{software:string, instance:string}|null}>
     */
    public static function fediverse_provider(): array {
        return [
            'Mastodon'            => [ 'Mastodon/4.3.0 (http.rb/5.2.0; +https://chaos.social/) Bot', [ 'software' => 'Mastodon', 'instance' => 'chaos.social' ] ],
            'http.rb first'       => [ 'http.rb/5.1.1 (Mastodon/4.1.2; +https://mastodon.social/)', [ 'software' => 'Mastodon', 'instance' => 'mastodon.social' ] ],
            'Akkoma, mail ignored' => [ 'Akkoma 3.10.0; https://ak.example.org <admin@ak.example.org>', [ 'software' => 'Akkoma', 'instance' => 'ak.example.org' ] ],
            'Misskey'             => [ 'Misskey/2024.5.0 (https://misskey.io)', [ 'software' => 'Misskey', 'instance' => 'misskey.io' ] ],
            'GoToSocial'          => [ 'gotosocial (+https://gts.example.net) gotosocial/0.16.0', [ 'software' => 'GoToSocial', 'instance' => 'gts.example.net' ] ],
            'no instance in UA'   => [ 'Mastodon/4.3.0', [ 'software' => 'Mastodon', 'instance' => '' ] ],
            'browser'             => [ self::DESKTOP_UA, null ],
            'Bluesky is not Fediverse' => [ 'Mozilla/5.0 (compatible; Bluesky Cardyb/1.1; +mailto:support@bsky.app)', null ],
            'whole word only'     => [ 'SnackBot/1.0', null ],
        ];
    }

    /**
     * @param array{software:string, instance:string}|null $expected
     */
    #[DataProvider( 'fediverse_provider' )]
    public function test_fediverse( string $user_agent, ?array $expected ): void {
        $this->assertSame( $expected, StatsClassifier::fediverse( $user_agent ) );
    }

    public function test_bot_family(): void {
        $this->assertSame( 'KI-Crawler', StatsClassifier::bot_family( 'Mozilla/5.0 (compatible; ClaudeBot/1.0)' ) );
        $this->assertSame( 'KI-Crawler', StatsClassifier::bot_family( 'Applebot-Extended/0.1' ), 'before plain Applebot' );
        $this->assertSame( 'Suchmaschinen-Crawler', StatsClassifier::bot_family( 'Mozilla/5.0 (compatible; bingbot/2.0)' ) );
        $this->assertSame( 'Link-Vorschau', StatsClassifier::bot_family( 'WhatsApp/2.23' ) );
        $this->assertSame( 'Fediverse', StatsClassifier::bot_family( 'Misskey/2024.5.0 (https://misskey.io)' ) );
        $this->assertSame( 'Skripte/Tools', StatsClassifier::bot_family( 'python-requests/2.31' ) );
        $this->assertSame( 'Unbekannt', StatsClassifier::bot_family( '  ' ) );
        $this->assertSame( 'Sonstige Bots', StatsClassifier::bot_family( 'SomethingNew/1.0 bot' ) );
    }
}
