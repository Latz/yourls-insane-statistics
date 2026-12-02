<?php
/**
 * Klassifizierung einzelner Werte: Bot-Erkennung, Referrer-Gruppen, Ziel-Domain, User-Agent.
 *
 * Reine Funktionen ohne YOURLS-Abhängigkeit, damit sie sich ohne Datenbank testen lassen (tests/phpunit/tests/ClassifierTest.php).
 */

/**
 * Klassifizierung einzelner Werte (Bots, Referrer, User-Agents, Fediverse).
 */
final class StatsClassifier {


    /**
     * Standardliste für Bots/Link-Previewer (Teilstrings, ohne Groß-/Kleinschreibung); im Admin änderbar.
     */
    public const DEFAULT_BOTS = [
        'bot', 'crawl', 'spider', 'slurp', 'facebookexternalhit', 'mastodon', 'pleroma', 'akkoma', 'misskey',
        'bluesky', 'cardyb', 'whatsapp', 'slack', 'telegram', 'discord', 'skypeuripreview', 'embedly', 'iframely',
        'preview', 'curl', 'wget', 'python-requests', 'go-http-client', 'headlesschrome', 'okhttp', 'java/',
        'gotosocial', 'friendica', 'pixelfed', 'lemmy', 'sharkey', 'firefish', 'iceshrimp', 'http.rb',
    ];

    /**
     * Fediverse-Server-Software, die beim Teilen eines Links eine Vorschau abruft (Name im User-Agent).
     * Reihenfolge: Forks vor ihrer Basis (Akkoma vor Pleroma, Sharkey vor Misskey), damit der genauere Name gewinnt.
     */
    public const FEDIVERSE = [
        'Akkoma', 'Pleroma', 'Sharkey', 'Iceshrimp', 'Firefish', 'Calckey', 'Foundkey', 'Misskey', 'GoToSocial',
        'Friendica', 'Hubzilla', 'Pixelfed', 'Lemmy', 'Mbin', 'Kbin', 'PeerTube', 'WriteFreely', 'BookWyrm',
        'Takahe', 'snac', 'honk', 'Mastodon',
    ];

    /**
     * Bot-Familien: Familie => Teilstrings im User-Agent (klein geschrieben). Reihenfolge = Priorität
     * (z. B. "applebot-extended" vor "applebot", "bingpreview" vor dem allgemeinen "preview").
     * Fediverse-Abrufe werden vorab über self::fediverse() erkannt.
     */
    public const BOT_FAMILIES = [
        'KI-Crawler'            => [ 'gptbot', 'chatgpt', 'oai-searchbot', 'claudebot', 'claude-web', 'claude-user', 'anthropic', 'perplexity', 'ccbot', 'bytespider', 'amazonbot', 'meta-externalagent', 'meta-externalfetcher', 'cohere', 'diffbot', 'youbot', 'mistralai', 'applebot-extended', 'google-extended' ],
        'Suchmaschinen-Crawler' => [ 'googlebot', 'google-inspectiontool', 'bingbot', 'bingpreview', 'msnbot', 'slurp', 'duckduckbot', 'yandex', 'baiduspider', 'applebot', 'petalbot', 'sogou', 'seznambot', 'qwantify' ],
        'SEO/Monitoring'        => [ 'ahrefs', 'semrush', 'mj12bot', 'dotbot', 'rogerbot', 'screaming frog', 'uptimerobot', 'pingdom', 'statuscake', 'datadog', 'zabbix', 'nagios', 'site24x7', 'betterstack', 'uptime-kuma', 'monitor' ],
        'Link-Vorschau'         => [ 'facebookexternalhit', 'facebot', 'whatsapp', 'slackbot', 'slack-imgproxy', 'telegrambot', 'discordbot', 'skypeuripreview', 'embedly', 'iframely', 'twitterbot', 'linkedinbot', 'bluesky', 'cardyb', 'pinterestbot', 'redditbot', 'vkshare', 'preview' ],
        'Skripte/Tools'         => [ 'curl', 'wget', 'python-requests', 'python-urllib', 'aiohttp', 'httpx', 'go-http-client', 'okhttp', 'java/', 'apache-httpclient', 'libwww', 'axios', 'node-fetch', 'undici', 'headlesschrome', 'phantomjs', 'puppeteer', 'playwright', 'postman', 'http.rb' ],
    ];

    /**
     * Referrer-Gruppen: Gruppe => Host-Teilstrings. Reihenfolge = Priorität.
     */
    public const REFERRER_GROUPS = [
        'Suchmaschinen'      => [ 'google.', 'bing.', 'duckduckgo.', 'yahoo.', 'yandex.', 'baidu.', 'ecosia.', 'startpage.', 'qwant.', 'search.brave.', 'kagi.' ],
        'Bluesky'            => [ 'bsky.app', 'bsky.social' ],
        'Fediverse/Mastodon' => [ 'mastodon', 'mstdn', 'fosstodon.', 'chaos.social', 'hachyderm.', 'infosec.exchange', 'troet.', 'norden.social', 'pixelfed', 'misskey', 'lemmy', 'kbin', 'pleroma', 'akkoma', 'friendica' ],
        'Social Media'       => [ 'facebook.', 'fb.', 'instagram.', 't.co', 'twitter.', 'x.com', 'linkedin.', 'lnkd.in', 'reddit.', 'youtube.', 'tiktok.', 'pinterest.', 'threads.', 'xing.' ],
    ];

    /**
     * Ist der User-Agent ein Bot bzw. Link-Previewer? Leerer User-Agent gilt als Bot.
     *
     * @param  string   $user_agent User-Agent aus dem Log.
     * @param  string[] $patterns   Teilstrings (klein geschrieben).
     * @return bool
     */
    public static function is_bot( string $user_agent, array $patterns ): bool {
        $ua = strtolower( trim( $user_agent ) );
        if ( $ua === '' ) {
            return true;
        }
        foreach ( $patterns as $pattern ) {
            if ( $pattern !== '' && str_contains( $ua, $pattern ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Ordnet einen (als Bot erkannten) User-Agent einer Familie zu.
     *
     * Grenze – ponytail: Teilstring-Liste, neue Bots landen in "Sonstige Bots"; Liste in BOT_FAMILIES erweitern.
     *
     * @param  string $ua User-Agent.
     * @return string Familienname (intern deutsch): Fediverse, eine der BOT_FAMILIES, "Unbekannt" (leerer UA) oder "Sonstige Bots".
     */
    public static function bot_family( string $ua ): string {
        $lower = strtolower( trim( $ua ) );
        if ( $lower === '' ) {
            return 'Unbekannt';
        }
        if ( self::fediverse( $ua ) !== null ) {
            return 'Fediverse';
        }
        foreach ( self::BOT_FAMILIES as $family => $needles ) {
            foreach ( $needles as $needle ) {
                if ( str_contains( $lower, $needle ) ) {
                    return $family;
                }
            }
        }
        return 'Sonstige Bots';
    }

    /**
     * Erkennt Vorschau-Abrufe von Fediverse-Instanzen und liest die Instanz aus dem User-Agent.
     *
     * Beispiele: "Mastodon/4.3.0 (http.rb/5.2.0; +https://chaos.social/) Bot",
     * "http.rb/5.1.1 (Mastodon/4.1.2; +https://mastodon.social/)", "Akkoma 3.10.0; https://ak.example <admin@ak.example>",
     * "Misskey/2024.5.0 (https://misskey.io)", "gotosocial (+https://gts.example) gotosocial/0.16.0".
     *
     * @param  string $ua User-Agent.
     * @return array{software:string, instance:string}|null null = kein Fediverse-Abruf; instance '' = nicht im UA.
     */
    public static function fediverse( string $ua ): ?array {
        foreach ( self::FEDIVERSE as $software ) {
            // Wortgrenze, damit z. B. "honk" nicht in "Shonky" oder "snac" nicht in "snack" trifft.
            if ( preg_match( '/(?<![a-z])' . preg_quote( $software, '/' ) . '(?![a-z])/i', $ua ) ) {
                // Erste URL im UA ist die Instanz; mailto:/E-Mail-Adressen werden so ausgelassen.
                $instance = preg_match( '#https?://([a-z0-9.-]+\.[a-z]{2,})#i', $ua, $m ) ? strtolower( $m[1] ) : '';
                return [ 'software' => $software, 'instance' => str_starts_with( $instance, 'www.' ) ? substr( $instance, 4 ) : $instance ];
            }
        }
        return null;
    }

    /**
     * Host einer URL, klein geschrieben, ohne "www.". Leerstring, wenn nicht parsebar.
     *
     * @param  string $url Beliebige URL.
     * @return string
     */
    public static function host( string $url ): string {
        $host = strtolower( (string) parse_url( $url, PHP_URL_HOST ) );
        return str_starts_with( $host, 'www.' ) ? substr( $host, 4 ) : $host;
    }

    /**
     * Ordnet einen Referrer einer Gruppe zu.
     *
     * YOURLS speichert "direct", wenn der Browser keinen Referrer sendet; das ist zugleich Dark Social
     * (Messenger, Mail, Apps).
     *
     * @param  string   $referrer  Referrer aus dem Log.
     * @param  string[] $own_hosts Eigene Domains (ohne "www.").
     * @return string Gruppenname.
     */
    public static function referrer_group( string $referrer, array $own_hosts ): string {
        $referrer = trim( $referrer );
        if ( $referrer === '' || $referrer === 'direct' ) {
            return 'Direct / Dark Social';
        }
        $host = self::host( $referrer );
        if ( $host === '' ) {
            return 'Unbekannt';
        }
        foreach ( $own_hosts as $own ) {
            if ( $own !== '' && ( $host === $own || str_ends_with( $host, '.' . $own ) ) ) {
                return 'Eigene Domains';
            }
        }
        foreach ( self::REFERRER_GROUPS as $group => $needles ) {
            foreach ( $needles as $needle ) {
                // t.co / x.com / fb. nur am Host-Anfang bzw. als ganzer Host, sonst matcht "t.co" z. B. "reddit.com".
                if ( $host === $needle || str_starts_with( $host, $needle ) || str_contains( $host, '.' . $needle ) ) {
                    return $group;
                }
            }
        }
        return 'Sonstige Websites';
    }

    /**
     * Gerätetyp, OS und Browser aus dem User-Agent.
     *
     * Grenze – ponytail: Heuristik per Teilstring, deckt die großen Browser ab; für Detailtiefe eine UA-Parser-Bibliothek nehmen.
     *
     * @param  string $ua User-Agent.
     * @return array{device:string, os:string, browser:string}
     */
    public static function parse_ua( string $ua ): array {
        if ( trim( $ua ) === '' ) {
            return [ 'device' => 'Unbekannt', 'os' => 'Unbekannt', 'browser' => 'Unbekannt' ];
        }

        $device = match ( true ) {
            (bool) preg_match( '/iPad|Tablet|Android(?!.*Mobile)/i', $ua ) => 'Tablet',
            (bool) preg_match( '/Mobi|iPhone|iPod|Android/i', $ua )        => 'Mobil',
            (bool) preg_match( '/Windows|Macintosh|X11|CrOS/i', $ua )       => 'Desktop',
            default                                                          => 'Unbekannt',
        };

        // iOS vor macOS (iPad/iPhone enthalten "like Mac OS X"), Android vor Linux.
        $os = match ( true ) {
            str_contains( $ua, 'Windows' )                        => 'Windows',
            (bool) preg_match( '/iPhone|iPad|iPod/', $ua )        => 'iOS',
            str_contains( $ua, 'Mac OS X' ) || str_contains( $ua, 'Macintosh' ) => 'macOS',
            str_contains( $ua, 'Android' )                        => 'Android',
            str_contains( $ua, 'CrOS' )                           => 'ChromeOS',
            str_contains( $ua, 'Linux' )                          => 'Linux',
            default                                               => 'Unbekannt',
        };

        // Reihenfolge wichtig: Edge/Opera/Samsung enthalten auch "Chrome", Chrome enthält auch "Safari".
        $browser = match ( true ) {
            str_contains( $ua, 'Edg' )                                  => 'Edge',
            str_contains( $ua, 'OPR/' ) || str_contains( $ua, 'Opera' ) => 'Opera',
            str_contains( $ua, 'SamsungBrowser' )                       => 'Samsung Internet',
            str_contains( $ua, 'Firefox/' ) || str_contains( $ua, 'FxiOS' ) => 'Firefox',
            str_contains( $ua, 'Chrome/' ) || str_contains( $ua, 'CriOS' )  => 'Chrome',
            str_contains( $ua, 'Safari/' ) && str_contains( $ua, 'Version/' ) => 'Safari',
            // In-App-Browser (Mastodon-/Bluesky-App u. a.): WebKit ohne Safari-Kennung.
            str_contains( $ua, 'AppleWebKit/' ) && ! str_contains( $ua, 'Safari/' ) => 'In-App/WebView',
            default                                                     => 'Unbekannt',
        };

        return [ 'device' => $device, 'os' => $os, 'browser' => $browser ];
    }
}
