# Changelog

## [Unreleased]

### Added

#### Major
- **[Major]** API-Aktion `analytics`: liefert dieselben Kennzahlen und Filter wie die Weboberfläche als sprachneutrales JSON/XML (21 wählbare Abschnitte über `sections`, feste Codes statt deutscher Kategorien, Fehler als HTTP 400); nur auf privaten Installationen, Anmeldung wie bei jeder YOURLS-API-Aktion; dokumentiert im README inkl. PowerShell-Beispiel (2026-11-30)
- **[Major]** Top-Referrer (Websites): einzelne Referrer-Domains statt nur Gruppen (Top 15, mit Gruppe im Tooltip), Klick filtert auf die Website, Strg+Klick öffnet sie; Klicks ohne Referrer werden separat ausgewiesen (2026-11-30)
- **[Major]** Drill-down: Ein Klick auf einen Balken (Referrer, Land, Gerät, Betriebssystem, Browser, Domain, UTM, Link), ein Land auf der Weltkarte, einen Balken der Zeitreihe oder einen Tag im Jahreskalender filtert die gesamte Auswertung; aktive Filter erscheinen als entfernbare Chips, Strg+Klick auf einen Link-Balken öffnet weiter die YOURLS-Infoseite (2026-11-30)
- **[Major]** Diagramme lassen sich per ✕ in der Karte oder über das Menü „Diagramme“ (gruppiert nach Zeit, Herkunft, Link-Auswertungen, Technik) aus- und einblenden; Auswahl wird im Browser gespeichert, ausgeblendete Diagramme werden nicht gezeichnet (2026-11-30)
- **[Major]** Diagramm-Karten per Drag-and-drop am Griff oder per Pfeiltasten verschiebbar; Anordnung wird im Browser gespeichert, Zurücksetzen in den Einstellungen (2026-11-30)
- **[Major]** Kreuzauswertungen „Gerät × Tageszeit“ (Matrix, Anteil je Gerätetyp und Stunde) und „Referrer × Gerät“ (100-%-Balken je Herkunft); Zeilen bzw. Balken mit weniger als 5 Klicks werden ausgegraut (2026-11-30)
- **[Major]** Jahreskalender: Klicks pro Tag als Kalender-Heatmap, umschaltbar zwischen den letzten 12 Monaten und jedem Kalenderjahr mit Klicks; folgt Traffic-, Domain- und Link-Filter (2026-11-30)
- **[Major]** Fediverse-Reichweite: erkennt Vorschau-Abrufe von Fediverse-Instanzen (Mastodon, Pleroma/Akkoma, Misskey & Ableger, GoToSocial, Friendica, Pixelfed, Lemmy u. a.) und zeigt Links nach Anzahl Instanzen, Top-Instanzen und Server-Software (2026-11-30)
- **[Major]** Lebenszyklus der Links über die gesamte Laufzeit: Zeit bis zum ersten Klick (mit Median), ruhende Links (seit 90 Tagen kein Klick) und Evergreens (Klicks in jedem der letzten 6 Monate) (2026-11-30)
- **[Major]** Statistik- und Analyse-Plugin für YOURLS: KPIs mit Trend zur Vorperiode (Kurzlinks, Klicks, geschätzte Unique Clicks, Anteil Links ohne Klick, Bot-Anteil), Filter nach Zeitraum, Traffic (Human/Bots/Alle), Ziel-Domain und Link (2026-11-30)
- **[Major]** Auswertungen: Zeitreihe Human/Bot, Heatmap Wochentag × Uhrzeit, Click-Decay mit Halbwertszeit, Top-Links, Trending-Erkennung (24 h ≥ 3× 7-Tage-Schnitt), Ziel-Domains, UTM-Parameter, Referrer-Gruppen, Länder, Gerätetyp, Betriebssystem, Browser, Link-Hygiene (2026-11-30)
- **[Major]** Dashboard als eigenständige Seite mit ECharts-Diagrammen und Basecoat UI; alle Bibliotheken lokal eingebunden, keine Anfragen an Dritt-Server (2026-11-30)
- **[Major]** Dark Mode mit Umschalter; folgt ohne gespeicherte Wahl der Systemeinstellung (2026-11-30)
- **[Major]** Weltkarte „Herkunft der Klicks“ mit Zoom, Farbskala und Ländernamen im Tooltip (2026-11-30)
- **[Major]** Zweisprachige Oberfläche Deutsch/Englisch; Sprache nach Browser-Einstellung, Fallback Englisch (2026-11-30)

#### Minor
- Datenaufbereitung für Seite und API in der gemeinsamen Funktion `StatsPlugin::report()` zusammengeführt; `tests/guard.php` prüft den Schutz öffentlicher Installationen jetzt auch für die API (2026-11-30)
- README (englisch) und MIT-Lizenzdatei; Prüfskript `tests/guard.php` für den Schutz öffentlicher Installationen (2026-11-30)
- Klick-Log für Lebenszyklus und Jahreskalender wird in einer gemeinsamen SQL-Abfrage pro Tag verdichtet (2026-11-30)
- Konzentrationskurve (Pareto): Anteil der Links → Anteil der Klicks, mit Kennzahlen „x % der Links bringen 80 % der Klicks“ und Anteil der Top 10 % (2026-11-30)
- Hinweiskarte, solange es keine Fediverse-Abrufe bzw. keine ruhenden Links oder Evergreens gibt (2026-11-30)
- Standard-Bot-Liste um GoToSocial, Friendica, Pixelfed, Lemmy, Sharkey, Firefish, Iceshrimp und `http.rb` erweitert (2026-11-30)
- Sprachauswahl Auto/DE/EN in der Kopfzeile, gespeichert im Cookie `ystats_lang` (2026-11-30)
- Länder-Diagramm zeigt Ländernamen in der Seitensprache statt ISO-Codes, Code im Tooltip (2026-11-30)
- Link-Filter als Suchfeld mit Trefferliste (Suche in Titel, Kurz-URL und Domain) (2026-11-30)
- Diagramme und Tabellen zeigen Seitentitel bzw. Ziel statt Kurz-URL; Ziel-URL und Kurz-URL im Tooltip (2026-11-30)
- Hinweiskarte statt leerer UTM-Diagramme, solange keine Ziel-URL UTM-Parameter enthält (2026-11-30)
- Legende und Erklärtext für die Heatmap Wochentag × Uhrzeit (2026-11-30)
- Einstellungsdialog für Bot-/Previewer-Muster und eigene Domains (2026-11-30)
- Filter `stats_link_status`, über den ein Link-Checker HTTP-Status für die Link-Hygiene liefern kann (2026-11-30)
- Erkennung von In-App-Browsern (iOS-WebView) bei der Browser-Auswertung (2026-11-30)
- Skript `tools/build-world.cjs` zum Neuerzeugen der Kartendaten (2026-11-30)
- Automatische Prüfung wie bei `api-click-log`: PHPUnit-Tests (`make test`, Abdeckung `make coverage`), PHPCS mit angepasstem WordPress-Regelwerk und PHPStan Level 8 (`make lint`), alles zusammen mit Berichten über `make check` / `check-all.sh`; ersetzt den früheren Selbsttest `tests/selfcheck.php` (2026-11-30)

### Fixed

#### Minor
- Sicherheit: Auf öffentlichen YOURLS-Installationen (`YOURLS_PRIVATE = false` oder Filter `is_private`) verweigert die Statistikseite jetzt mit HTTP 403, da der Admin-Bereich dort keine Anmeldung verlangt; auch das Speichern der Einstellungen ist gesperrt (2026-11-30)
- Menü „Diagramme“ ist im geschlossenen Zustand nicht mehr als leere Karte über der Filterleiste sichtbar (2026-11-30)
- Zeitreihe zeigt Bot-Klicks jetzt unabhängig vom Traffic-Filter (2026-11-30)
- „Anwenden“-Button steht bei breitem Fenster in der Filterzeile; schmale Fenster brechen ohne seitlichen Überlauf um (2026-11-30)
- Link-Suche blendet nicht passende Einträge aus, Trefferliste wird nicht mehr von der Filterkarte abgeschnitten (2026-11-30)
- Keine Streifen mehr auf der Weltkarte bei Ländern an der Datumsgrenze (Russland, Fidschi, Alaska) (2026-11-30)
- Lange Beschriftungen in Balkendiagrammen werden nicht mehr am linken Rand abgeschnitten (2026-11-30)

### Removed

#### Deletions
- Tabellen mit Anteilsbalken für Verteilungen, ersetzt durch Balkendiagramme (2026-11-30)
- Freitextfeld „Keyword“ im Filter, ersetzt durch die Link-Suche (2026-11-30)
