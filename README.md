# Insane Statistics

**All the statistics you never knew you wanted.**

YOURLS plugin that adds an analytics dashboard to the admin area: key figures with trends, time series, a world map, a year calendar, link performance, referrers, devices and more. Everything is computed from the data YOURLS already stores (the `url` and `log` tables). The plugin does not collect anything itself and does not change your database.

The interface is available in German and English. The language follows the browser.

## Features

| Area | What you get |
|---|---|
| **Key figures** | Short links, clicks, estimated unique clicks, share of links without clicks, bot share. Each with the trend against the previous period |
| **Time** | Clicks per day or week (human and bot stacked), year calendar, weekday × hour heatmap, click decay (share of clicks in the first hour / day / week after creation, half-life), time to first click, peak days, clicks by link age |
| **Origin** | World map, countries, referrer groups, top referrer websites, Fediverse reach (instances, software) |
| **Links** | Top links in the period and overall, trending links (last 24 h ≥ 3× the 7-day average), click concentration (Pareto curve), dormant links, evergreens, biggest winners and losers against the previous period |
| **Audience** | Device type, operating system, browser, device × hour, referrer × device, new vs. returning visitors, bot families (AI crawlers, search engines, link previews, …) |
| **Health** | Link health table (HTTP status), see [Link health](#link-health) |

## Requirements

- YOURLS 1.10 (tested with 1.10.7-dev), PHP 8.1+ with the `intl` extension (optional: without it, country codes are shown instead of country names)
- A current browser (the dashboard uses native `popover`, `dialog`, CSS nesting and `Map.groupBy`)
- A private install (`YOURLS_PRIVATE` set to `true`). On a public install the page refuses to run, see [Privacy](#privacy)

## Installation

1. Copy the folder into `user/plugins/`, for example `user/plugins/insane-statistics/`.
2. Activate the plugin in the admin area under *Manage Plugins*.
3. Open it from the plugin menu entry **Insane Statistics** (`admin/plugins.php?page=insane-statistics`).

No configuration is needed. The page works on the existing click log right away.

## Using the dashboard

### Filters

The filter bar applies to all figures, charts and tables:

- **Period:** today, last 7 days, last 30 days, all time, or a custom date range. Trends compare with the period of the same length directly before it (not available for *All time*).
- **Traffic:** *Human (filtered)*, *Bots/link previews* or *All*. Which user agents count as bots is configurable, see [Settings](#settings).
- **Target domain** and **Link:** restrict everything to one target website or one short link. The link field is a searchable list (title, short URL and domain).

Some views deliberately ignore the period: the time series always shows human and bot clicks together, and the year calendar, dormant links, evergreens and time to first click always cover the whole lifetime of your links. Their cards say so.

### Drill-down

Click a bar, a country on the map, a bar in the time series or a day in the year calendar to narrow the whole report down to it. Active filters appear as chips below the filter bar; click a chip to remove it.

- On link bars, **Ctrl/Cmd/Shift + click** opens the YOURLS info page instead; on referrer websites it opens the website.
- Filters live in the URL, so a view can be bookmarked, shared with other admins and reached with the back button.
- The year calendar and the lifetime cards (see above) only react to link, domain and traffic filters, not to country, referrer, device, OS or browser.

### Layout, theme and language

- **Move cards:** drag a card by its ⠿ handle, or focus the handle and use the arrow keys.
- **Hide cards:** use ✕ on a card or the **Charts** menu in the header. Hidden charts are not even drawn.
- **Dark mode:** the sun/moon button switches themes. Without a choice, the system setting applies.
- **Language:** the dropdown next to it forces **DE** or **EN**; **Auto** follows the browser (German if preferred, English otherwise).

Layout, hidden cards and theme are stored in the browser (`localStorage` keys `ystats-order`, `ystats-hidden`, `ystats-theme`), the forced language in a cookie (`ystats_lang`). They are per browser, not per user. *Settings → Reset layout & visibility* clears the first two.

### Settings

The **Settings** dialog stores two lists as YOURLS options:

| Option | Meaning | Default |
|---|---|---|
| `stats_bot_patterns` | One substring per line; a click counts as bot if its user agent contains one of them (case-insensitive). An empty user agent always counts as bot | Built-in list: crawlers, link previews of Mastodon, Bluesky, WhatsApp, Slack, Telegram, Discord and others, plus `curl`, `wget`, `python-requests` … |
| `stats_own_hosts` | Your own domains, for the referrer group *Own domains* | The host of your YOURLS site |
| `stats_exclude_ips` | IP addresses (exact, one per entry) whose clicks are left out of every analysis | none |

Once you save the bot list, it replaces the built-in list. Entries added to the built-in list in later plugin versions then have to be added by hand.

## How the numbers are derived

- **Unique clicks (estimated):** YOURLS stores no visitor ID, so the plugin counts distinct combinations of link, IP address, user agent and day. Shared IPs (NAT, offices) lead to underestimates, changing IPs to overestimates.
- **Referrer groups:** *Direct / Dark Social* (YOURLS stores `direct` when the browser sends no referrer, typical for apps, messengers and mail), *Search engines*, *Fediverse/Mastodon*, *Bluesky*, *Social Media*, *Own domains*, *Other websites*.
- **Fediverse reach:** when a short link is shared, every instance that displays the post fetches a preview once. The user agent names the instance (`Mastodon/4.3.0 (http.rb/5.2.0; +https://chaos.social/)`), so distinct instances per link show how far it spread, even if few people click. These fetches are bots by definition, so this section ignores the traffic filter.
- **Device, OS, browser:** simple substring heuristics on the user agent. Good for the big browsers, no replacement for a full user-agent parser.
- **Small samples:** cells and bars with fewer than 5 clicks in the cross-tabs are greyed out so noise does not look like a pattern.
- **Time zone:** the log stores UTC. Days and hours are shown in local time using `YOURLS_HOURS_OFFSET`.

### Link health

YOURLS stores no HTTP status of the target pages, so the card is empty by default. A link checker plugin can feed it through the filter `stats_link_status`:

```php
yourls_add_filter( 'stats_link_status', function ( $status ) {
    // keyword => HTTP status code, or 'tls' for connection/certificate problems
    return [ 'abc' => 404, 'def' => 301, 'ghi' => 'tls' ] + $status;
} );
```

Links with 3xx, 4xx or 5xx status or a connection problem are listed, sorted by clicks. The plugin itself never contacts your target pages.

## API

The plugin adds the YOURLS API action `analytics`, which returns the same figures as the dashboard, computed by the same code and filtered the same way. It is meant for other tools, for example a desktop app.

Endpoint: `https://sho.rt/yourls-api.php` (GET or POST)

| Parameter | Default | Description |
|---|---|---|
| `action` | – | Must be `analytics` |
| `format` | `xml` | `json`, `jsonp` or `xml`. Use `json` |
| `range` | `30d` | `today`, `7d`, `30d`, `all` or `custom` |
| `start`, `end` | – | With `range=custom`: first and last day, `YYYY-MM-DD` (local time), `start` ≤ `end` |
| `bots` | `human` | `human`, `bots` or `all` |
| `domain` | – | Target domain, e.g. `example.org` |
| `link` | – | Keyword of one short link |
| `referrer_group` | – | `direct`, `search`, `fediverse`, `bluesky`, `social`, `own`, `other`, `unknown` |
| `referrer_site` | – | Referrer website, e.g. `mastodon.social` |
| `country` | – | ISO code (`DE`) or `unknown` |
| `device` | – | `desktop`, `mobile`, `tablet`, `unknown` |
| `os`, `browser` | – | Name as returned by the API (`iOS`, `Firefox` …) or `unknown` |
| `sections` | all except `calendar` | Comma-separated list of sections to include, or `all` |

Sections: `kpis`, `series`, `heatmap`, `decay`, `top_links`, `top_links_all`, `trending`, `domains`, `referrer_groups`, `referrer_sites`, `countries`, `devices`, `os`, `browsers`, `fediverse`, `concentration`, `device_hour`, `referrer_device`, `visitors`, `movers`, `link_age`, `peak_days`, `bot_families`, `lifecycle`, `calendar`. Ask only for what you need: the lifecycle and calendar sections require an extra query over the whole log, and `calendar` (one entry per day with clicks) is large, so it is only included on request.

The response is language-neutral: categories are fixed codes (`social`, `mobile`, `le_1h` …), unknown countries are `null`, times are ISO 8601 in UTC. Days and hours are in local time (`YOURLS_HOURS_OFFSET`, given in `meta.timezone_offset_hours`). Invalid parameters answer HTTP 400 with a message instead of silently falling back.

### Authentication

Same as every YOURLS API action, one of:

- `signature=<token>`: permanent token (see *Tools* in the admin area)
- `signature=<hash>&timestamp=<unix time>`: time-limited signature, `hash = sha256(timestamp . token)`
- `username=<name>&password=<password>`

Without valid credentials: `{"message":"Please log in","errorCode":"403"}`. Like the dashboard, the action refuses on public installs (HTTP 403).

### Example

```
curl "https://sho.rt/yourls-api.php?action=analytics&format=json&signature=TOKEN&range=7d&country=DE&sections=kpis,referrer_groups,top_links"
```

```json
{
  "analytics": {
    "meta": {
      "api_version": 1,
      "generated_at": "2026-11-30T21:45:30Z",
      "timezone_offset_hours": 0,
      "period": { "range": "7d", "from": "2026-11-23T21:45:30Z", "to": "2026-11-30T21:45:30Z", "previous_from": "2026-11-16T21:45:29Z" },
      "filters": { "bots": "human", "country": "DE" },
      "sections": ["kpis", "referrer_groups", "top_links"]
    },
    "kpis": {
      "short_links": { "value": 3, "trend_percent": -57.14 },
      "clicks": { "value": 235, "trend_percent": -10.39 },
      "unique_clicks_estimated": { "value": 235, "trend_percent": -10.39 },
      "links_without_clicks_percent": { "value": 28, "trend_percent": -6.34 },
      "bot_share_percent": { "value": 18.38, "trend_percent": 6.89 }
    },
    "referrer_groups": [ { "group": "social", "clicks": 82 }, { "group": "search", "clicks": 71 } ],
    "top_links": [ { "keyword": "abc", "title": "Example", "url": "https://example.org/", "short_url": "https://sho.rt/abc", "clicks": 24 } ]
  },
  "statusCode": "200",
  "message": "success"
}
```

`trend_percent` is `null` when there is no comparison (period `all`, or the previous period had no data).

PowerShell:

```powershell
$r = Invoke-RestMethod "https://sho.rt/yourls-api.php" -Body @{
  action = 'analytics'; format = 'json'; signature = $token
  range = '30d'; sections = 'kpis,series,top_links'
}
$r.analytics.kpis.clicks.value
```

## Privacy

- The page shows **no IP addresses**, but it exposes link data, referrers and click statistics, and its settings can be changed. On a **public** install (`YOURLS_PRIVATE = false`) the YOURLS admin area needs no login, so the plugin **refuses to run there**: the page answers HTTP 403 with the notice *The statistics page is only available on private installs*, and settings cannot be saved. This also applies when another plugin makes the install public through the `is_private` filter. On a private install the normal YOURLS login protects the page.
- All libraries (ECharts, Basecoat UI) and the map data are bundled in `assets/vendor/`. The dashboard makes **no requests to third-party servers**. Only when you Ctrl+click a referrer website does your browser open that website.
- Nothing is written to the click log or the link table. The only things stored on the server are the two options above.

## Performance

The selected period is loaded and calculated in PHP on every page view. Lifetime views use one aggregating SQL query (link × user agent × day). With the 12,000 clicks and 100 links of the development data a full page takes a few hundred milliseconds. For logs with millions of rows, use a short period; the places to optimise (SQL aggregation, caching) are marked with `ponytail:` comments in `plugin.php`.

## Development

The plugin is checked with PHPUnit, PHPCS (WordPress standards adapted to the YOURLS core style, see `phpcs.xml.dist`) and PHPStan (level 8). One-time setup: `composer install` in `tests/phpunit`, and `phpcs` with the WordPress standards in your `PATH`.

```
make test       # PHPUnit
make coverage   # PHPUnit with a line coverage summary (needs PCOV)
make lint       # PHPCS + PHPStan
make check      # everything, with one Markdown report per check in reports/
```

The pure parts (classifier, metrics, API response, translations) are tested without any data. Tests for filters, the shared report, the API action and the rendered page run against your YOURLS install and only read from it. The check that public installs are refused also runs as a script (it simulates a public install and an attempt to save settings, and prints `OK`):

```
php tests/guard.php
```

Structure:

```
plugin.php               hooks, reading filters, loading data, saving settings
includes/Classifier.php  bot, referrer, user-agent and Fediverse classification (pure functions)
includes/Metrics.php     all key figures and aggregations (pure functions)
includes/View.php        HTML output and chart data (JSON)
includes/Api.php         API action "analytics" (parameters in, language-neutral JSON out)
includes/I18n.php        German/English texts, language detection, number formats
assets/stats.js          charts (ECharts), drill-down, layout, theme
assets/stats.css         layout and small additions on top of Basecoat
assets/vendor/           ECharts, Basecoat UI, world map data (see below)
tools/build-world.cjs    regenerates assets/vendor/world.json
tests/phpunit/          PHPUnit tests and Composer setup (PHPUnit, PHPStan)
tests/guard.php          protection of public installs (needs a YOURLS install)
phpcs.xml.dist           coding standard rules
phpstan.neon             static analysis configuration
Makefile, check-all.sh   run the checks
```

Texts are written in German in the source and translated through the table in `includes/I18n.php`; a missing translation falls back to the German text.

### Bundled third-party files

| File | Source | License |
|---|---|---|
| `echarts.min.js` | Apache ECharts 6.1.0 | Apache-2.0 |
| `basecoat.cdn.min.css`, `basecoat.min.js`, `combobox.min.js` | basecoat-css 1.3.0 | MIT |
| `world.json` | Natural Earth 1:110m via world-atlas 2.0.2; country codes and names from i18n-iso-countries 7.14.0 | Public domain / ISC / MIT |

The header of `tools/build-world.cjs` explains how to rebuild the map data.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

MIT, see [LICENSE](LICENSE).
