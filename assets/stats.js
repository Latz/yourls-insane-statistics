/**
 * Diagramme der Statistikseite (ECharts) und Light/Dark-Umschalter.
 *
 * Daten kommen aus dem JSON-Block #ystats-data (StatsView::chart_data()).
 * Jeder Container .ystats-chart[data-chart] wird anhand seines Schlüssels gezeichnet.
 */

const THEME_KEY = 'ystats-theme';
const FILTER_KEY = 'ystats-filter';
const data = JSON.parse(document.getElementById('ystats-data').textContent);
// Sprache/Zahlenformat bestimmt der Server (Accept-Language des Browsers), siehe StatsI18n.
const { locale, pctSuffix, s: T, lang } = data.i18n;
const fmt = new Intl.NumberFormat(locale);
const fmtPct = new Intl.NumberFormat(locale, { maximumFractionDigits: 1 });
/**
 * Prozentwert im Format der Seitensprache ("12,5 %" bzw. "12.5%").
 *
 * @param {number} v Prozent.
 * @returns {string}
 */
const pct = (v) => `${fmtPct.format(v)}${pctSuffix}`;
const { encodeHTML } = echarts.format;

// Weltkarte nur laden, wenn die Seite eine Karte zeigt. names.de/names.en: ISO-Alpha-2 → Ländername.
const mapEl = document.querySelector('.ystats-chart[data-chart="map"]');
const world = mapEl ? await fetch(mapEl.dataset.src).then((res) => res.json()).catch(() => null) : null;
if (world) echarts.registerMap('world', world.geo);

/** @type {Map<HTMLElement, echarts.ECharts>} */
const charts = new Map();

/**
 * Löst eine CSS-Farbe (auch var()/oklch()) in rgb() auf, das ECharts sicher versteht.
 *
 * @param {string} cssColor Farbwert oder var(--…).
 * @returns {string} rgb(a)-String.
 */
const resolveColor = (cssColor) => {
  const probe = document.createElement('span');
  probe.style.color = cssColor;
  document.body.append(probe);
  const computed = getComputedStyle(probe).color;
  probe.remove();
  // Canvas normalisiert auch oklch()/color() auf sRGB-Pixel.
  const ctx = Object.assign(document.createElement('canvas'), { width: 1, height: 1 }).getContext('2d');
  ctx.fillStyle = computed;
  ctx.fillRect(0, 0, 1, 1);
  const [r, g, b, a] = ctx.getImageData(0, 0, 1, 1).data;
  return `rgba(${r}, ${g}, ${b}, ${(a / 255).toFixed(2)})`;
};

/**
 * Aktuelle Theme-Farben aus den Basecoat-Variablen.
 *
 * @returns {{primary: string, chart: string[], muted: string, fg: string, mutedFg: string, border: string, bot: string, dark: boolean}}
 */
const palette = () => {
  const dark = document.documentElement.classList.contains('dark');
  return {
    dark,
    primary: resolveColor('var(--primary)'),
    chart: [1, 2, 3, 4, 5].map((i) => resolveColor(`var(--chart-${i})`)),
    muted: resolveColor('var(--muted)'),
    fg: resolveColor('var(--foreground)'),
    mutedFg: resolveColor('var(--muted-foreground)'),
    border: resolveColor('var(--border)'),
    bot: dark ? '#fbbf24' : '#d97706',
  };
};

/**
 * Gemeinsame Grundoptionen (transparenter Hintergrund, Schrift, Tooltip).
 *
 * @param {ReturnType<typeof palette>} p Farben.
 * @returns {object} ECharts-Option.
 */
const base = (p) => ({
  backgroundColor: 'transparent',
  textStyle: { fontFamily: 'inherit', color: p.mutedFg },
  tooltip: { confine: true },
  animationDuration: 800,
});

/**
 * Achsen-Styling passend zum Theme.
 *
 * @param {ReturnType<typeof palette>} p Farben.
 * @returns {object} Teiloption für Achsen.
 */
const axisStyle = (p) => ({
  axisLine: { lineStyle: { color: p.border } },
  axisTick: { show: false },
  splitLine: { lineStyle: { color: p.border, type: 'dashed' } },
  axisLabel: { color: p.mutedFg },
});

/** Verteilungen mit wenigen Kategorien, die zusammen das Ganze ergeben: Ring statt Balken. */
const DONUTS = new Set(['device', 'fedi_software']);

const MODE_KEY = 'ystats-mode';

/** Länge der Linie vom Segment zur Beschriftung (px). */
const PIE_LINE = 18;

/**
 * Wählbare Darstellungen je Verteilung; die erste ist der Standard. Fehlt ein Eintrag, gilt Balken ↔ Torte
 * (bei DONUTS Torte zuerst) – aber nur für Verteilungen mit Prozentangaben.
 *
 * @type {Record<string, string[]>}
 */
const MODES = {
  first_click: ['column', 'bar', 'pie'],
  link_age: ['column', 'bar', 'pie'],
  movers: ['diverge', 'bar'],
  evergreen: ['heatmap', 'bar'],
  dormant: ['scatter', 'bar'],
  peaks: ['bar', 'timeline', 'pie'],
  visitors: ['stack', 'pie', 'bar'],
};

/**
 * Darstellungen einer Verteilung.
 *
 * @param {string} key Schlüssel in data.dist.
 * @returns {string[]|null} null = keine Auswahl (keine Prozentangaben).
 */
const modesOf = (key) => MODES[key] ?? (data.distMeta?.[key]?.share === false ? null : (DONUTS.has(key) ? ['pie', 'bar'] : ['bar', 'pie']));

/**
 * Vom Nutzer gewählte Darstellung je Karte (Schlüssel → Modus).
 *
 * @returns {Record<string, string>}
 */
const savedModes = () => {
  try {
    const saved = JSON.parse(localStorage.getItem(MODE_KEY) ?? '{}');
    return saved && typeof saved === 'object' && !Array.isArray(saved) ? saved : {};
  } catch {
    return {};
  }
};

/**
 * Aktuelle Darstellung einer Verteilung: gespeicherte Wahl, sonst Standard.
 *
 * @param {string} key Schlüssel in data.dist.
 * @returns {string}
 */
const modeOf = (key) => {
  const list = modesOf(key);
  const saved = savedModes()[key];
  return list?.includes(saved) ? saved : (list?.[0] ?? 'bar');
};

/**
 * Darstellung am Container setzen (Marker für die CSS-Höhe; Tortenhöhe je nach Zahl der Segmente).
 *
 * @param {HTMLElement} el   Container .ystats-chart.
 * @param {string}      key  Schlüssel in data.dist.
 * @param {string}      mode Darstellung.
 * @returns {void}
 */
const setMode = (el, key, mode) => {
  el.dataset.mode = mode;
  // Mehr Segmente → mehr Beschriftungen → höhere Karte (20 rem bis 26 rem).
  el.style.setProperty('--pie-h', `${20 + Math.min(6, Math.max(0, (data.dist[key].length - 6) * 0.5))}rem`);
};

/** Vorzeichen-Format für Veränderungen ("+12", "−3"). */
const fmtSigned = new Intl.NumberFormat(locale, { signDisplay: 'exceptZero' });

/**
 * Farben für Zunahme/Abnahme.
 *
 * @param {ReturnType<typeof palette>} p Farben.
 * @returns {{good: string, bad: string}}
 */
const trendColors = (p) => ({ good: p.dark ? '#4ade80' : '#15803d', bad: p.dark ? '#f87171' : '#b91c1c' });

/**
 * Alternative Darstellungen für Verteilungen (neben Balken und Torte in builders.dist).
 * Jede Funktion erhält { p, key, items, total, tooltip, labelWidth } und liefert eine ECharts-Option.
 *
 * @type {Record<string, (ctx: {p: ReturnType<typeof palette>, key: string, items: object[], total: number, tooltip: object, labelWidth: number}) => object>}
 */
const ALT_VIEWS = {
  // Senkrechte Säulen: geordnete Klassen (Zeit bis zum ersten Klick, Link-Alter) als Verteilung lesbar.
  column: ({ p, key, items, total, tooltip }) => ({
    ...base(p),
    tooltip,
    grid: { left: 8, right: 8, top: 24, bottom: 8, containLabel: true },
    xAxis: { type: 'category', data: items.map(({ name }) => name), ...axisStyle(p), splitLine: { show: false }, axisLabel: { color: p.fg, interval: 0, width: 80, overflow: 'truncate' } },
    yAxis: { type: 'value', minInterval: 1, ...axisStyle(p) },
    series: [{
      type: 'bar', data: items, barMaxWidth: 44, itemStyle: { color: p.chart[1], borderRadius: [4, 4, 0, 0] },
      label: { show: true, position: 'top', color: p.mutedFg, formatter: ({ value }) => (data.distMeta?.[key]?.share === false ? fmt.format(value) : pct((value / total) * 100)) },
    }],
  }),

  // Ein gestapelter 100-%-Balken für wenige Teile (neu/wiederkehrend).
  stack: ({ p, items, total, tooltip }) => ({
    ...base(p),
    tooltip,
    legend: { bottom: 0, itemGap: 28, textStyle: { color: p.fg } },
    grid: { left: 8, right: 8, top: 8, bottom: 44 },
    xAxis: { type: 'value', show: false, min: 0, max: total },
    yAxis: { type: 'category', data: [''], show: false },
    series: items.map((item, i) => ({
      name: item.name, type: 'bar', stack: 'all', barWidth: 48, data: [item],
      itemStyle: { color: p.chart[i * 2], borderRadius: i === 0 ? [4, 0, 0, 4] : (i === items.length - 1 ? [0, 4, 4, 0] : 0) },
      label: { show: true, color: i === 0 ? '#0f172a' : '#fff', fontWeight: 600, formatter: () => pct((item.value / total) * 100) },
    })),
  }),

  // Abweichungs-Balken: Zunahme nach rechts (grün), Abnahme nach links (rot), Nulllinie in der Mitte.
  diverge: ({ p, items, tooltip, labelWidth }) => {
    const { good, bad } = trendColors(p);
    const max = Math.max(1, ...items.map(({ value }) => Math.abs(value)));
    return {
      ...base(p),
      tooltip,
      grid: { left: labelWidth + 16, right: 24, top: 4, bottom: 4 },
      xAxis: { type: 'value', show: false, min: -max * 1.35, max: max * 1.35 },
      yAxis: {
        type: 'category', inverse: true, data: items.map(({ name }) => name),
        ...axisStyle(p), axisLine: { show: false },
        axisLabel: { color: p.fg, width: labelWidth, overflow: 'truncate' },
      },
      series: [{
        type: 'bar', barMaxWidth: 20, cursor: 'pointer',
        data: items.map((item) => ({
          ...item,
          itemStyle: { color: item.value >= 0 ? good : bad, borderRadius: item.value >= 0 ? [0, 4, 4, 0] : [4, 0, 0, 4] },
          label: { position: item.value >= 0 ? 'right' : 'left' },
        })),
        label: { show: true, color: p.mutedFg, formatter: ({ value }) => fmtSigned.format(value) },
        markLine: { silent: true, symbol: 'none', label: { show: false }, lineStyle: { color: p.border }, data: [{ xAxis: 0 }] },
      }],
    };
  },

  // Heatmap Link × Monat (Evergreens): gleichmäßig oder in Wellen?
  heatmap: ({ p, key, items, labelWidth }) => {
    const months = data.distMeta[key].months;
    const cells = items.flatMap((item, row) => item.series.map((n, col) => [col, row, n]));
    const max = Math.max(1, ...cells.map(([, , n]) => n));
    return {
      ...base(p),
      tooltip: {
        ...base(p).tooltip,
        formatter: ({ value: [col, row, n] }) => `<strong>${encodeHTML(items[row].name)}</strong><br>${months[col]}: ${fmt.format(n)} ${T.clicks}`,
      },
      grid: { left: labelWidth + 16, right: 8, top: 8, bottom: 72 },
      xAxis: { type: 'category', data: months, ...axisStyle(p), splitArea: { show: false }, axisLabel: { color: p.mutedFg, interval: 0, fontSize: 11, formatter: (m) => new Date(`${m}-01T00:00:00Z`).toLocaleDateString(locale, { month: 'short', timeZone: 'UTC' }) } },
      yAxis: {
        type: 'category', inverse: true, data: items.map(({ name }) => name), ...axisStyle(p),
        axisLabel: { color: p.fg, width: labelWidth, overflow: 'truncate' },
      },
      visualMap: {
        min: 0, max, calculable: false, orient: 'horizontal', left: 'center', bottom: 0,
        itemHeight: 160, itemWidth: 12,
        text: [`${fmt.format(max)} ${T.clicks}`, `0 ${T.clicks}`], textGap: 10,
        textStyle: { color: p.mutedFg },
        inRange: { color: [p.muted, p.chart[0], p.chart[2], p.chart[4]] },
      },
      series: [{
        type: 'heatmap', data: cells,
        itemStyle: { borderColor: p.dark ? 'rgba(0,0,0,.35)' : '#fff', borderWidth: 2, borderRadius: 3 },
        emphasis: { itemStyle: { borderColor: p.fg } },
      }],
    };
  },

  // Streudiagramm (Ruhende Links): letzter Klick (x) gegen Klicks gesamt (y, logarithmisch).
  scatter: ({ p, items, tooltip }) => ({
    ...base(p),
    tooltip,
    grid: { left: 8, right: 24, top: 16, bottom: 8, containLabel: true },
    xAxis: { type: 'time', ...axisStyle(p), splitLine: { show: false } },
    yAxis: { type: 'log', min: 1, ...axisStyle(p) },
    series: [{
      type: 'scatter', symbolSize: 12, cursor: 'pointer', itemStyle: { color: p.chart[1], opacity: 0.8 },
      data: items.map((item) => ({ ...item, value: [item.ts * 1000, item.value] })),
    }],
  }),

  // Zeitverlauf mit markierten Spitzen (Klickstärkste Tage): Gesamtklicks der Zeitreihe, Spitzen als Marker.
  timeline: ({ p, items }) => {
    const { labels, human, bot, unit: bucket } = data.series;
    const totals = labels.map((_, i) => human[i] + bot[i]);
    // Bei Wochenbalken gehört der Tag zur Woche, die am Montag beginnt.
    const bucketOf = (date) => {
      if (bucket !== 'week') return date;
      const d = new Date(`${date}T00:00:00Z`);
      d.setUTCDate(d.getUTCDate() - ((d.getUTCDay() + 6) % 7));
      return d.toISOString().slice(0, 10);
    };
    const marks = items.map(({ name }) => {
      const i = labels.indexOf(bucketOf(name));
      return i < 0 ? null : { name, coord: [labels[i], totals[i]], value: totals[i] };
    }).filter(Boolean);
    return {
      ...base(p),
      tooltip: {
        ...base(p).tooltip, trigger: 'axis',
        formatter: ([a]) => `<strong>${encodeHTML(a.axisValueLabel)}</strong><br>${fmt.format(a.value)} ${T.clicks}`,
      },
      grid: { left: 8, right: 16, top: 32, bottom: 8, containLabel: true },
      xAxis: { type: 'category', data: labels, ...axisStyle(p), splitLine: { show: false } },
      yAxis: { type: 'value', minInterval: 1, ...axisStyle(p) },
      series: [{
        type: 'line', data: totals, showSymbol: false, lineStyle: { width: 1.5, color: p.chart[1] },
        areaStyle: { opacity: 0.2, color: p.chart[1] }, itemStyle: { color: p.chart[1] },
        markPoint: { symbol: 'pin', symbolSize: 44, itemStyle: { color: p.chart[3] }, label: { color: '#fff', formatter: ({ value }) => fmt.format(value) }, data: marks },
      }],
    };
  },
};

/** Optionen je Diagrammtyp. */
const builders = {
  /**
   * Zeitreihe Human/Bot, gestapelt.
   *
   * @param {ReturnType<typeof palette>} p Farben.
   * @returns {object}
   */
  series: (p) => {
    const { labels, human, bot } = data.series;
    const zoom = labels.length > 60;
    // Lange Zeiträume: gestapelte Flächen statt hunderter schmaler Balken.
    const area = zoom;
    const line = (name, values, color) => ({
      name, type: 'line', stack: 'clicks', data: values, areaStyle: { opacity: 0.55 }, lineStyle: { width: 1.5 },
      // Unsichtbare Punkte bleiben klickbar (Drill-down auf den Tag) und erscheinen beim Überfahren.
      showSymbol: true, symbol: 'circle', symbolSize: 8, itemStyle: { color, opacity: 0 }, emphasis: { itemStyle: { opacity: 1 } },
    });
    return {
      ...base(p),
      tooltip: {
        ...base(p).tooltip, trigger: 'axis', axisPointer: { type: area ? 'line' : 'shadow' },
        formatter: (items) => [
          `<strong>${encodeHTML(items[0].axisValueLabel)}</strong>`,
          ...items.map(({ marker, seriesName, value }) => `${marker}${encodeHTML(seriesName)}: ${fmt.format(value)}`),
          T.drillDay,
        ].join('<br>'),
      },
      legend: { top: 0, textStyle: { color: p.fg } },
      grid: { left: 8, right: 8, top: 36, bottom: zoom ? 56 : 8, containLabel: true },
      xAxis: { type: 'category', data: labels, ...axisStyle(p), splitLine: { show: false } },
      yAxis: { type: 'value', minInterval: 1, ...axisStyle(p) },
      dataZoom: zoom ? [{ type: 'inside' }, { type: 'slider', height: 20, bottom: 8 }] : [],
      series: area
        ? [line('Human', human, p.chart[1]), line('Bot', bot, p.bot)]
        : [
          { name: 'Human', type: 'bar', stack: 'clicks', data: human, itemStyle: { color: p.chart[1] } },
          { name: 'Bot', type: 'bar', stack: 'clicks', data: bot, itemStyle: { color: p.bot, borderRadius: [3, 3, 0, 0] } },
        ],
    };
  },

  /**
   * Heatmap Wochentag × Stunde.
   *
   * @param {ReturnType<typeof palette>} p Farben.
   * @returns {object}
   */
  heatmap: (p) => {
    const { data: cells, max, weekdays } = data.heatmap;
    return {
      ...base(p),
      tooltip: {
        ...base(p).tooltip,
        formatter: ({ value: [h, d, n] }) => `${weekdays[d]} ${String(h).padStart(2, '0')}:00 – ${fmt.format(n)} ${T.clicks}`,
      },
      grid: { left: 8, right: 8, top: 8, bottom: 44, containLabel: true },
      xAxis: { type: 'category', data: Array.from({ length: 24 }, (_, h) => h), ...axisStyle(p), splitArea: { show: false } },
      yAxis: { type: 'category', data: weekdays, inverse: true, ...axisStyle(p) },
      // Legende: Farbskala von 0 (hell) bis Maximum (dunkel).
      visualMap: {
        min: 0, max, calculable: false, orient: 'horizontal', left: 'center', bottom: 0,
        itemHeight: 220, itemWidth: 12,
        text: [`${fmt.format(max)} ${T.clicks}`, `0 ${T.clicks}`], textGap: 10,
        textStyle: { color: p.mutedFg },
        inRange: { color: [p.muted, p.chart[0], p.chart[2], p.chart[4]] },
      },
      series: [{
        type: 'heatmap', data: cells,
        itemStyle: { borderColor: p.dark ? 'rgba(0,0,0,.35)' : '#fff', borderWidth: 2, borderRadius: 3 },
        emphasis: { itemStyle: { borderColor: p.fg } },
      }],
    };
  },

  /**
   * Weltkarte: Klicks je Land (ISO-Alpha-2 = Regionsname in world.json).
   *
   * @param {ReturnType<typeof palette>} p Farben.
   * @returns {object}
   */
  /**
   * Pareto-Kurve: Anteil der Links (x) → Anteil der Klicks (y), mit Gleichverteilung als Vergleich und 80-%-Linie.
   *
   * @param {ReturnType<typeof palette>} p Farben.
   * @returns {object}
   */
  /**
   * Jahreskalender: Klicks pro Tag (rollierende 12 Monate oder gewähltes Kalenderjahr).
   *
   * @param {ReturnType<typeof palette>} p Farben.
   * @returns {object}
   */
  /**
   * Gerät × Stunde: Anteil je Zeile (Gerät) als Heatmap; Zellen-Zeilen mit zu wenigen Klicks grau.
   *
   * @param {ReturnType<typeof palette>} p Farben.
   * @returns {object}
   */
  crossHour: (p) => {
    const { devices, hour, min } = data.cross;
    // Eine ganze Zeile mit weniger als min Klicks ist nicht aussagekräftig → grau statt eingefärbt.
    const ok = hour.filter(([, , , , rowSum]) => rowSum >= min);
    const low = hour.filter(([, , , , rowSum]) => rowSum < min);
    // Skala vom kleinsten bis größten Anteil: bei gleichmäßiger Verteilung wäre ab 0 % sonst alles gleich dunkel.
    const shares = ok.map(([, , share]) => share);
    const max = Math.max(1, ...shares);
    const min0 = shares.length ? Math.min(...shares) : 0;
    return {
      ...base(p),
      tooltip: {
        ...base(p).tooltip,
        formatter: ({ value: [h, row, share, n, rowSum] }) => [
          `<strong>${encodeHTML(devices[row])}</strong> · ${String(h).padStart(2, '0')}:00`,
          `${pct(share)} ${T.ofRow} (${fmt.format(n)} / ${fmt.format(rowSum)} ${T.clicks})`,
          rowSum < min ? T.few : '',
        ].filter(Boolean).join('<br>'),
      },
      grid: { left: 8, right: 8, top: 8, bottom: 44, containLabel: true },
      xAxis: { type: 'category', data: Array.from({ length: 24 }, (_, h) => h), ...axisStyle(p), splitArea: { show: false } },
      yAxis: { type: 'category', data: devices, inverse: true, ...axisStyle(p) },
      visualMap: {
        seriesIndex: 0, dimension: 2, min: min0 < max ? min0 : 0, max, calculable: false, orient: 'horizontal', left: 'center', bottom: 0,
        itemHeight: 220, itemWidth: 12, text: [pct(max), pct(min0 < max ? min0 : 0)], textGap: 10, textStyle: { color: p.mutedFg },
        inRange: { color: [p.chart[0], p.chart[2], p.chart[4]] },
      },
      series: [ok, low].map((cells, i) => ({
        type: 'heatmap', data: cells,
        itemStyle: { borderColor: p.dark ? 'rgba(0,0,0,.35)' : '#fff', borderWidth: 2, borderRadius: 3, ...(i ? { color: p.muted } : {}) },
      })),
    };
  },

  /**
   * Referrer-Gruppe × Gerät: 100-%-Balken je Gruppe; Gruppen mit zu wenigen Klicks grau.
   *
   * @param {ReturnType<typeof palette>} p Farben.
   * @returns {object}
   */
  crossRef: (p) => {
    const { devices, deviceKeys, ref, min } = data.cross;
    // Feste, gut unterscheidbare Gerätefarben (die Basecoat-Chartfarben sind alle Blautöne).
    const colorOf = { Desktop: p.chart[1], Mobil: p.bot, Tablet: p.dark ? '#2dd4bf' : '#0d9488', Unbekannt: p.mutedFg };
    // Feste Breite für die Gruppennamen; containLabel schneidet sie sonst links ab.
    const labelWidth = Math.min(170, Math.max(...ref.map(({ name }) => name.length)) * 7 + 8);
    return {
      ...base(p),
      tooltip: {
        ...base(p).tooltip, trigger: 'axis', axisPointer: { type: 'shadow' },
        formatter: (items) => {
          const group = ref[items[0].dataIndex];
          return [
            `<strong>${encodeHTML(group.name)}</strong> · ${fmt.format(group.total)} ${T.clicks} ${T.total}`,
            ...items.map(({ marker, seriesName, value }, i) => `${marker}${encodeHTML(seriesName)}: ${pct(value)} (${fmt.format(group.shares[i][1])})`),
            group.total < min ? T.few : '',
          ].filter(Boolean).join('<br>');
        },
      },
      legend: { top: 0, textStyle: { color: p.fg } },
      grid: { left: labelWidth + 16, right: 24, top: 32, bottom: 28 },
      xAxis: { type: 'value', max: 100, ...axisStyle(p), axisLabel: { color: p.mutedFg, formatter: (v) => pct(v) } },
      yAxis: { type: 'category', inverse: true, data: ref.map(({ name }) => name), ...axisStyle(p), axisLine: { show: false }, axisLabel: { color: p.fg, width: labelWidth, overflow: 'truncate' } },
      series: devices.map((name, i) => ({
        name, type: 'bar', stack: 'mix', barMaxWidth: 22,
        itemStyle: { color: colorOf[deviceKeys[i]] ?? p.chart[i % 5] },
        data: ref.map(({ shares, total }) => ({
          value: shares[i][0],
          // Zu wenige Klicks: ganzer Balken grau, Farbe würde ein Muster vortäuschen.
          ...(total < min ? { itemStyle: { color: p.muted } } : {}),
        })),
      })),
    };
  },

  calendar: (p) => {
    const { days, today } = data.calendar;
    const choice = document.getElementById('ystats-cal-range')?.value ?? 'last';
    // Rollierend: heute und die 364 Tage davor; sonst das gewählte Kalenderjahr.
    const start = new Date(`${today}T00:00:00Z`);
    start.setUTCDate(start.getUTCDate() - 364);
    const [from, to] = choice === 'last' ? [start.toISOString().slice(0, 10), today] : [`${choice}-01-01`, `${choice}-12-31`];
    const visible = days.filter(([d]) => d >= from && d <= to);
    const max = Math.max(1, ...visible.map(([, n]) => n));

    // Monats- und Wochentagsnamen in der Seitensprache (ECharts erwartet Wochentage ab Sonntag).
    const monthNames = Array.from({ length: 12 }, (_, m) => new Intl.DateTimeFormat(locale, { month: 'short', timeZone: 'UTC' }).format(Date.UTC(2024, m, 1)));
    const dayNames = Array.from({ length: 7 }, (_, d) => new Intl.DateTimeFormat(locale, { weekday: 'narrow', timeZone: 'UTC' }).format(Date.UTC(2024, 0, 7 + d)));
    const fmtDate = new Intl.DateTimeFormat(locale, { weekday: 'short', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });

    return {
      ...base(p),
      title: visible.length ? undefined : { text: T.calNone, left: 'center', top: 'middle', textStyle: { color: p.mutedFg, fontSize: 13, fontWeight: 'normal' } },
      tooltip: {
        ...base(p).tooltip,
        formatter: ({ value: [d, n] }) => `${fmtDate.format(new Date(`${d}T00:00:00Z`))}<br><strong>${fmt.format(n)}</strong> ${T.clicks}<br>${T.drillDay}`,
      },
      visualMap: {
        min: 0, max, calculable: false, orient: 'horizontal', left: 'center', bottom: 0,
        itemHeight: 220, itemWidth: 12, text: [`${fmt.format(max)} ${T.clicks}`, `0 ${T.clicks}`], textGap: 10,
        textStyle: { color: p.mutedFg },
        inRange: { color: [p.chart[0], p.chart[2], p.chart[4]] },
      },
      calendar: {
        range: [from, to], top: 24, left: 36, right: 12, bottom: 44, cellSize: ['auto', 'auto'],
        splitLine: { show: false },
        itemStyle: { color: p.muted, borderColor: p.dark ? 'rgba(0,0,0,.35)' : '#fff', borderWidth: 2 },
        dayLabel: { firstDay: 1, nameMap: dayNames, color: p.mutedFg },
        monthLabel: { nameMap: monthNames, color: p.mutedFg },
        yearLabel: { show: false },
      },
      series: [{ type: 'heatmap', coordinateSystem: 'calendar', data: visible }],
    };
  },

  pareto: (p) => {
    const tip = (x, y) => T.paretoTip.replace('%1$s', pct(x)).replace('%2$s', pct(y));
    const percentAxis = (name) => ({
      type: 'value', min: 0, max: 100, name, nameLocation: 'middle', nameGap: 28,
      nameTextStyle: { color: p.mutedFg }, ...axisStyle(p),
      axisLabel: { color: p.mutedFg, formatter: (v) => pct(v) },
    });
    return {
      ...base(p),
      tooltip: {
        ...base(p).tooltip, trigger: 'axis',
        formatter: ([first]) => tip(first.value[0], first.value[1]),
      },
      grid: { left: 52, right: 44, top: 12, bottom: 44 }, // rechts Platz für das "80 %"-Label
      xAxis: percentAxis(T.paretoX),
      yAxis: percentAxis(T.paretoY),
      series: [
        {
          type: 'line', data: data.pareto, showSymbol: false, smooth: false,
          lineStyle: { color: p.chart[2], width: 2 }, areaStyle: { color: p.chart[0], opacity: 0.25 },
          markLine: {
            silent: true, symbol: 'none', label: { formatter: () => pct(80), color: p.mutedFg },
            lineStyle: { color: p.mutedFg, type: 'dashed' }, data: [{ yAxis: 80 }],
          },
        },
        {
          name: T.equal, type: 'line', data: [[0, 0], [100, 100]], showSymbol: false, silent: true,
          lineStyle: { color: p.border, type: 'dotted' }, tooltip: { show: false },
        },
      ],
    };
  },

  map: (p) => {
    const { items, max, total } = data.map;
    const country = (code) => world.names[lang]?.[code] ?? code;
    return {
      ...base(p),
      tooltip: {
        ...base(p).tooltip,
        formatter: ({ name, value }) => (Number.isFinite(value)
          ? `<strong>${encodeHTML(country(name))}</strong><br>${fmt.format(value)} ${T.clicks} · ${pct((value / total) * 100)}<br><span style="opacity:.7">${T.drill}</span>`
          : `${encodeHTML(country(name))}<br>${T.noClicks}`),
      },
      visualMap: {
        min: 0, max, calculable: false, orient: 'horizontal', left: 'center', bottom: 0,
        itemHeight: 220, itemWidth: 12,
        text: [`${fmt.format(max)} ${T.clicks}`, `0 ${T.clicks}`], textGap: 10,
        textStyle: { color: p.mutedFg },
        inRange: { color: [p.chart[0], p.chart[2], p.chart[4]] },
      },
      series: [{
        type: 'map', map: 'world', roam: true, scaleLimit: { min: 1, max: 12 },
        top: 8, bottom: 40, data: items, cursor: 'pointer',
        itemStyle: { areaColor: p.muted, borderColor: p.border, borderWidth: 0.5 },
        emphasis: { label: { show: false }, itemStyle: { areaColor: p.bot } },
        select: { disabled: true },
      }],
    };
  },

  /**
   * Click-Decay: drei Anteile auf 0–100 %.
   *
   * @param {ReturnType<typeof palette>} p Farben.
   * @returns {object}
   */
  decay: (p) => ({
    ...base(p),
    tooltip: { ...base(p).tooltip, valueFormatter: pct },
    grid: { left: 8, right: 56, top: 4, bottom: 4, containLabel: true },
    xAxis: { type: 'value', max: 100, show: false },
    yAxis: { type: 'category', inverse: true, data: ['≤ 1 h', '≤ 24 h', T.d7], ...axisStyle(p), axisLine: { show: false } },
    series: [{
      type: 'bar', data: data.decay, barMaxWidth: 22,
      showBackground: true, backgroundStyle: { color: p.muted, borderRadius: 4 },
      itemStyle: { color: p.chart[1], borderRadius: 4 },
      label: { show: true, position: 'right', color: p.fg, formatter: ({ value }) => pct(value) },
    }],
  }),

  /**
   * Verteilung (Referrer, Länder, Top-Links …): horizontale Balken, bei DONUTS ein Ring.
   *
   * @param {ReturnType<typeof palette>} p   Farben.
   * @param {string}                     key Schlüssel in data.dist.
   * @returns {object}
   */
  dist: (p, key) => {
    const items = data.dist[key];
    const total = items.reduce((sum, { value }) => sum + value, 0) || 1;
    const isLinks = items.some((item) => item.href);
    // Einheit/Anteil je Diagramm (Fediverse zählt Instanzen bzw. Links; Anteile ergäben dort keinen Sinn).
    const { unit = T.clicks, share = true, signed = false } = data.distMeta?.[key] ?? {};
    const valueText = (v) => (share ? `${fmt.format(v)} · ${pct((v / total) * 100)}` : fmt.format(v));
    // Platz für die längste Beschriftung (max. 160 px); containLabel kürzt sonst am linken Rand.
    // Titel dürfen breiter sein als Kategorien wie Länder oder Browser.
    const labelWidth = Math.min(isLinks ? 220 : 160, Math.max(...items.map(({ name }) => name.length)) * 7 + 8);
    const mode = modeOf(key);
    // Veränderungen (Gewinner/Verlierer) als Balken: Länge = Betrag, Farbe = Richtung, Beschriftung mit Vorzeichen.
    const { good, bad } = trendColors(p);
    const rows = signed
      ? items.map((item) => ({ ...item, delta: item.value, value: Math.abs(item.value), itemStyle: { color: item.value >= 0 ? good : bad, borderRadius: [0, 4, 4, 0] } })).sort((a, b) => b.value - a.value)
      : items;
    const donut = mode === 'pie';
    // Torten-Beschriftung: Der freie Platz hängt vom Winkel ab – oben/unten (Linienende nahe der Mitte) ist er größer
    // als seitlich. Je Beschriftung: passt "Name Prozentwert" (gemessen in der Kartenschrift, 12 px) in den Platz, steht der
    // Prozentwert hinter dem Namen, sonst darunter; zu lange Namen werden gekürzt (Tooltip zeigt sie ganz).
    const box = document.querySelector(`.ystats-chart[data-chart="dist:${key}"]`);
    const half = (box?.clientWidth ?? 0) / 2;
    const measure = document.createElement('canvas').getContext('2d');
    measure.font = `12px ${box ? getComputedStyle(box).fontFamily : 'sans-serif'}`;
    const textWidth = (text) => measure.measureText(text).width;
    // Ring so groß wie möglich: Höhe minus Beschriftung oben/unten, Breite minus Beschriftung seitlich
    // (kurze Namen → großer Ring, lange Namen werden ohnehin auf 84 px umgebrochen).
    const labelW = Math.max(textWidth(pct(100)), Math.min(84, Math.max(...items.map(({ name }) => textWidth(name)))));
    const ring = Math.max(48, Math.min((box?.clientHeight ?? 0) / 2 - 34, half - labelW - PIE_LINE - 8));
    let cum = 0;
    const rooms = items.map(({ value }) => {
      const mid = (cum + value / total / 2) * 2 * Math.PI; // Mitte des Segments, im Uhrzeigersinn ab 12 Uhr
      cum += value / total;
      return half - Math.abs(Math.sin(mid)) * (ring + PIE_LINE * 2 / 3) - PIE_LINE / 3 - 4;
    });
    /**
     * Text auf die Breite kürzen und "…" anhängen.
     *
     * @param {string} text Text.
     * @param {number} room Verfügbare Breite in px.
     * @returns {string}
     */
    const clip = (text, room) => {
      if (textWidth(text) <= room) return text;
      let out = text;
      while (out.length > 1 && textWidth(`${out}…`) > room) out = out.slice(0, -1);
      return `${out.trimEnd()}…`;
    };
    const tooltip = {
      ...base(p).tooltip,
      formatter: ({ data: d }) => [
        // Länder: ISO-Code hinter dem Namen, sofern er nicht ohnehin der Name ist.
        `<strong>${encodeHTML(d.name)}</strong>${d.code && d.code !== d.name ? ` (${encodeHTML(d.code)})` : ''}`,
        d.url ? encodeHTML(d.url) : '',
        d.short ? `${T.short}: ${encodeHTML(d.short)}` : '',
        d.extra ? encodeHTML(d.extra) : '',
        d.period ? `<span style="opacity:.7">${T.drillDay}</span>` : '',
        d.f ? `<span style="opacity:.7">${d.href ? (d.hrefKind === 'site' ? T.drillSite : T.drillLink) : T.drill}</span>` : '',
        Array.isArray(d.value) ? `${fmt.format(d.value[1])} ${unit}`
          : signed ? `${fmtSigned.format(d.delta ?? d.value)} ${unit}`
            : share ? `${fmt.format(d.value)} ${unit} · ${pct((d.value / total) * 100)}` : `${fmt.format(d.value)} ${unit}`,
      ].filter(Boolean).join('<br>'),
    };
    const alt = ALT_VIEWS[mode];
    if (alt) return alt({ p, key, items, total, tooltip, labelWidth });
    return {
      ...base(p),
      tooltip,
      ...(donut ? {
        color: p.chart,
        series: [{
          type: 'pie', radius: [Math.round(ring * 0.6), Math.round(ring)], center: ['50%', '50%'], data: items, cursor: items.some((item) => item.f) ? 'pointer' : 'default',
          itemStyle: { borderColor: p.dark ? p.muted : '#fff', borderWidth: 2, borderRadius: 4 },
          // Beschriftung außen am Stück, per Linie verbunden; sich überlappende Beschriftungen entfallen (Tooltip bleibt).
          label: {
            show: true, position: 'outside', color: p.fg, lineHeight: 15,
            formatter: ({ dataIndex, name, percent }) => {
              const room = rooms[dataIndex];
              const one = `${name} ${pct(percent)}`;
              return textWidth(one) <= room ? one : `${clip(name, room)}\n${pct(percent)}`;
            },
          },
          labelLine: { show: true, length: PIE_LINE * 2 / 3, length2: PIE_LINE / 3, lineStyle: { color: p.mutedFg } },
          labelLayout: { hideOverlap: true },
          emphasis: { scaleSize: 4 },
        }],
      } : {
      grid: { left: labelWidth + 16, right: 96, top: 4, bottom: 4 },
      xAxis: { type: 'value', show: false },
      yAxis: {
        type: 'category', inverse: true, data: rows.map(({ name }) => name),
        ...axisStyle(p), axisLine: { show: false },
        axisLabel: { color: p.fg, width: labelWidth, overflow: 'truncate' },
      },
      series: [{
        type: 'bar', data: rows, barMaxWidth: 20, cursor: items.some((item) => item.f || item.href || item.period) ? 'pointer' : 'default',
        itemStyle: { color: p.chart[1], borderRadius: [0, 4, 4, 0] },
        label: {
          show: true, position: 'right', color: p.mutedFg,
          formatter: ({ value, data: d }) => (signed ? fmtSigned.format(d.delta) : valueText(value)),
        },
      }],
      }),
    };
  },
};

/**
 * Zeichnet (bzw. zeichnet neu) alle Diagramme im aktuellen Theme.
 *
 * @returns {void}
 */
/**
 * Diagramme bei Größenänderung ihres Containers anpassen.
 * @listens ResizeObserver
 */
const resizer = new ResizeObserver((entries) => {
  for (const { target } of entries) {
    const chart = charts.get(target);
    chart?.resize();
    // Torten-Beschriftung hängt von der Breite ab (Prozentwert hinter/unter dem Namen): neu aufbauen.
    if (chart && target.dataset.mode === 'pie') chart.setOption(builders.dist(palette(), target.dataset.chart.slice('dist:'.length)));
  }
});

// ── Drill-down: Klick im Diagramm setzt einen Filter und lädt die Seite neu ───────────────
// Die Seite wird serverseitig berechnet; Filter stehen als GET-Parameter in der URL (verlinkbar, mit Zurück-Taste).

/**
 * Lädt die Seite mit geänderten Filtern neu; alle übrigen Filter bleiben erhalten.
 *
 * @param {Record<string, string>} changes Parameter und Werte, die gesetzt werden.
 * @returns {void}
 */
const drill = (changes) => {
  const query = new URLSearchParams(location.search);
  for (const [key, value] of Object.entries(changes)) query.set(key, value);
  location.assign(`${location.pathname}?${query}`);
};

/**
 * Nur einen Zeitraum zeigen: eigener Zeitraum von start bis end (lokale Datumsangaben JJJJ-MM-TT).
 *
 * @param {string} start Erster Tag.
 * @param {string} [end] Letzter Tag, Standard = start.
 * @returns {void}
 */
const drillPeriod = (start, end = start) => drill({ range: 'custom', start, end });

/**
 * Klick-Handler je Diagrammtyp.
 *
 * @type {Record<string, (event: object) => void>}
 */
const clickHandlers = {
  // Balken: Filter setzen; Strg/Cmd/Shift+Klick öffnet bei Links die YOURLS-Infoseite (bzw. die Instanz im Fediverse).
  dist: ({ data: d, event }) => {
    if (d?.period) return drillPeriod(d.period);
    const native = event?.event;
    const wantsInfo = native?.ctrlKey || native?.metaKey || native?.shiftKey;
    if (d?.f && !(wantsInfo && d.href)) drill({ [d.f[0]]: d.f[1] });
    else if (d?.href) window.open(d.href, '_blank', 'noopener');
  },
  map: ({ data: d }) => d?.f && drill({ [d.f[0]]: d.f[1] }),
  calendar: ({ value }) => drillPeriod(value[0]),
  // Zeitreihe: Balken = Tag oder Woche (Montag); eine Woche zeigt die 7 Tage ab diesem Montag.
  series: ({ name }) => {
    if (data.series.unit !== 'week') return drillPeriod(name);
    const end = new Date(`${name}T00:00:00Z`);
    end.setUTCDate(end.getUTCDate() + 6);
    return drillPeriod(name, end.toISOString().slice(0, 10));
  },
};

/** Diagramme, die schon einmal im Viewport waren (Einblend-Animation lief bereits). */
const revealed = new WeakSet();

/**
 * Zeichnet ein Diagramm erst, wenn es in den Viewport kommt; so läuft die Einblend-Animation sichtbar.
 * @listens IntersectionObserver
 */
const revealer = new IntersectionObserver((entries) => {
  for (const { target, isIntersecting } of entries) {
    if (!isIntersecting) continue;
    revealer.unobserve(target);
    revealed.add(target);
    renderChart(target);
  }
}, { threshold: 0.15 });

/**
 * Zeichnet ein Diagramm (neu) im aktuellen Theme. Beim ersten Mal erst beim Sichtbarwerden.
 *
 * @param {HTMLElement}                el Container .ystats-chart[data-chart].
 * @param {ReturnType<typeof palette>} p  Farben (einmal pro Durchlauf ermittelt).
 * @returns {void}
 */
const renderChart = (el, p = palette()) => {
  if (!revealed.has(el)) return revealer.observe(el);
  charts.get(el)?.dispose();
  if (el.dataset.chart === 'map' && !world) {
    el.replaceWith(Object.assign(document.createElement('p'), { className: 'ystats-empty', textContent: T.mapError }));
    return;
  }
  const [type, key] = el.dataset.chart.split(':');
  const chart = echarts.init(el, p.dark ? 'dark' : null, { renderer: 'svg' });
  chart.setOption(builders[type](p, key));
  if (clickHandlers[type]) chart.on('click', clickHandlers[type]);
  charts.set(el, chart);
  resizer.observe(el);
};

/**
 * Zeichnet alle sichtbaren Diagramme neu. Diagramme ausgeblendeter Karten werden verworfen
 * und erst beim Einblenden gezeichnet (ein verstecktes Element hat keine Größe).
 *
 * @returns {void}
 */
const renderAll = () => {
  const p = palette();
  for (const el of document.querySelectorAll('.ystats-chart[data-chart]')) {
    if (el.closest('[data-card]')?.hidden) {
      charts.get(el)?.dispose();
      charts.delete(el);
      continue;
    }
    renderChart(el, p);
  }
};

/**
 * Synchronisiert Zustand und Beschriftung des Theme-Buttons.
 *
 * @param {HTMLButtonElement} button Umschalter.
 * @returns {void}
 */
const syncToggle = (button) => {
  const dark = document.documentElement.classList.contains('dark');
  button.setAttribute('aria-pressed', String(dark));
  button.setAttribute('aria-label', dark ? T.light : T.dark);
  button.title = button.getAttribute('aria-label');
};

// Angewendete Filter merken (Zeitraum, Traffic, Domain; Von/Bis nur bei eigenem Zeitraum); ein inline-Skript im Seitenkopf
// stellt sie wieder her, wenn die Seite ohne Filterparameter geöffnet wird. Link-Auswahl und Drill-down-Filter bleiben flüchtig.
{
  const form = document.querySelector('.ystats-filter');
  const names = ['range', 'bots', 'domain', ...(form?.elements.range?.value === 'custom' ? ['start', 'end'] : [])];
  const filters = Object.fromEntries(names.map((name) => [name, form?.elements[name]?.value ?? '']).filter(([, value]) => value !== ''));
  localStorage.setItem(FILTER_KEY, JSON.stringify(filters));
}

const langSelect = document.getElementById('ystats-lang');

/**
 * Sprache erzwingen (DE/EN) bzw. zurück auf "Auto" (Browser entscheidet): Cookie setzen und neu laden,
 * denn die Seite wird serverseitig in der gewählten Sprache erzeugt.
 * @listens change
 */
langSelect?.addEventListener('change', () => {
  const path = location.pathname.replace(/[^/]*$/, '');
  const { cookie } = langSelect.dataset;
  document.cookie = langSelect.value
    ? `${cookie}=${langSelect.value}; path=${path}; max-age=31536000; SameSite=Lax`
    : `${cookie}=; path=${path}; max-age=0; SameSite=Lax`;
  location.reload();
});

const toggle = document.getElementById('ystats-theme');
syncToggle(toggle);

/**
 * Theme umschalten, merken, Diagramme neu zeichnen.
 * @listens click
 */
toggle.addEventListener('click', () => {
  const dark = document.documentElement.classList.toggle('dark');
  localStorage.setItem(THEME_KEY, dark ? 'dark' : 'light');
  syncToggle(toggle);
  renderAll();
});

/**
 * Jahresauswahl im Kalender: nur dieses Diagramm neu zeichnen.
 * @listens change
 */
document.getElementById('ystats-cal-range')?.addEventListener('change', () => {
  const el = document.querySelector('.ystats-chart[data-chart="calendar"]');
  charts.get(el)?.setOption(builders.calendar(palette()), true);
});

// ── Karten verschieben ────────────────────────────────────────────────────────────────
// Gezogen wird nur am Griff (.ystats-drag): sonst kollidiert Drag-and-drop mit Zoomen/Verschieben in den Diagrammen.
const ORDER_KEY = 'ystats-order';
const grid = document.querySelector('.ystats-grid');

/**
 * Alle Karten im Raster in aktueller Reihenfolge.
 *
 * @returns {HTMLElement[]}
 */
const cardList = () => [...grid.querySelectorAll(':scope > [data-card]')];

/**
 * Gespeicherte Reihenfolge (Karten-IDs) oder leere Liste.
 *
 * @returns {string[]}
 */
const savedOrder = () => {
  try {
    const order = JSON.parse(localStorage.getItem(ORDER_KEY) ?? '[]');
    return Array.isArray(order) ? order : [];
  } catch {
    return [];
  }
};

/**
 * Aktuelle Reihenfolge speichern. IDs gerade nicht angezeigter Karten (z. B. ein Diagramm ohne Daten) bleiben erhalten.
 *
 * @returns {void}
 */
const saveOrder = () => {
  const present = cardList().map((card) => card.dataset.card);
  localStorage.setItem(ORDER_KEY, JSON.stringify([...present, ...savedOrder().filter((id) => !present.includes(id))]));
};

// Gespeicherte Anordnung anwenden; neue (noch nicht gespeicherte) Karten behalten ihre Standardreihenfolge dahinter.
{
  const order = savedOrder();
  const rank = (card) => {
    const i = order.indexOf(card.dataset.card);
    return i === -1 ? order.length : i;
  };
  grid.append(...cardList().map((card, i) => ({ card, i })).sort((a, b) => rank(a.card) - rank(b.card) || a.i - b.i).map(({ card }) => card));
}

let dragged = null;

/**
 * Ziehen nur über den Griff erlauben.
 * @listens pointerdown
 */
grid.addEventListener('pointerdown', (event) => {
  const handle = event.target.closest('.ystats-drag');
  if (handle) handle.closest('[data-card]').draggable = true;
});

/**
 * Ziehen beginnt: Karte merken und markieren.
 * @listens dragstart
 */
grid.addEventListener('dragstart', (event) => {
  dragged = event.target.closest?.('[data-card]');
  if (!dragged?.draggable) return;
  event.dataTransfer.effectAllowed = 'move';
  event.dataTransfer.setData('text/plain', dragged.dataset.card); // Firefox startet ohne Daten keinen Drag
  dragged.classList.add('is-dragging');
});

/**
 * Während des Ziehens: Karte live vor/hinter die Zielkarte setzen.
 * Breite Karten teilen nach oben/unten, schmale nach links/rechts.
 * @listens dragover
 */
grid.addEventListener('dragover', (event) => {
  if (!dragged) return;
  event.preventDefault();
  const target = event.target.closest('[data-card]');
  if (!target || target === dragged) return;
  const rect = target.getBoundingClientRect();
  const after = target.classList.contains('wide')
    ? event.clientY > rect.top + rect.height / 2
    : event.clientX > rect.left + rect.width / 2;
  if (after ? target.nextElementSibling !== dragged : target.previousElementSibling !== dragged) {
    target[after ? 'after' : 'before'](dragged);
  }
});

/**
 * Ablegen: Position ist schon gesetzt, nur Standardaktion verhindern.
 * @listens drop
 */
grid.addEventListener('drop', (event) => event.preventDefault());

/**
 * Ziehen endet: Markierung entfernen, Reihenfolge speichern.
 * @listens dragend
 */
grid.addEventListener('dragend', () => {
  if (!dragged) return;
  dragged.classList.remove('is-dragging');
  dragged.draggable = false;
  dragged = null;
  saveOrder();
});

/**
 * Tastatur: Pfeiltasten auf dem Griff verschieben die Karte um eine Position.
 * @listens keydown
 */
grid.addEventListener('keydown', (event) => {
  const handle = event.target.closest('.ystats-drag');
  if (!handle || !['ArrowUp', 'ArrowLeft', 'ArrowDown', 'ArrowRight'].includes(event.key)) return;
  event.preventDefault();
  const card = handle.closest('[data-card]');
  const back = event.key === 'ArrowUp' || event.key === 'ArrowLeft';
  // Ausgeblendete Karten überspringen: sonst "springt" die Karte unsichtbar an ihnen vorbei.
  let neighbour = back ? card.previousElementSibling : card.nextElementSibling;
  while (neighbour?.hidden) neighbour = back ? neighbour.previousElementSibling : neighbour.nextElementSibling;
  if (!neighbour) return;
  neighbour[back ? 'before' : 'after'](card);
  handle.focus();
  saveOrder();
});

/**
 * Bot-Muster auf die Standardliste zurücksetzen (nur im Textfeld; gespeichert wird erst mit "Speichern").
 * @listens click
 */
document.getElementById('ystats-reset-bots')?.addEventListener('click', ({ currentTarget }) => {
  document.getElementById('s-bots').value = currentTarget.dataset.default;
});

/**
 * Anordnung zurücksetzen (Einstellungsdialog).
 * @listens click
 */
document.getElementById('ystats-reset-order')?.addEventListener('click', () => {
  localStorage.removeItem(FILTER_KEY);
  localStorage.removeItem(ORDER_KEY);
  localStorage.removeItem(HIDDEN_KEY);
  localStorage.removeItem(MODE_KEY);
  location.reload();
});

// ── Karten ein-/ausblenden ────────────────────────────────────────────────────────────
// Gespeichert werden ausgeblendete Karten-IDs; neue Karten sind damit automatisch sichtbar.
const HIDDEN_KEY = 'ystats-hidden';
const menu = document.getElementById('ystats-charts-menu');
const menuButton = document.querySelector('[popovertarget="ystats-charts-menu"]');
const allHiddenNote = document.getElementById('ystats-all-hidden');

/**
 * Gespeicherte ausgeblendete Karten-IDs.
 *
 * @returns {Set<string>}
 */
const hiddenSet = () => {
  try {
    const ids = JSON.parse(localStorage.getItem(HIDDEN_KEY) ?? '[]');
    return new Set(Array.isArray(ids) ? ids : []);
  } catch {
    return new Set();
  }
};

/**
 * Sichtbarkeit einer Karte setzen, speichern und Anzeige (Badge, Hinweis) aktualisieren.
 * Eingeblendete Diagramme werden dabei erst jetzt gezeichnet.
 *
 * @param {HTMLElement[]} cards Karten.
 * @param {boolean}       show  Einblenden (true) oder ausblenden.
 * @returns {void}
 */
const setVisible = (cards, show) => {
  const hidden = hiddenSet();
  const p = palette();
  for (const card of cards) {
    card.hidden = !show;
    hidden[show ? 'delete' : 'add'](card.dataset.card);
    if (show) {
      // Schon gezeichnet → beim Verstecken auf Größe 0 geschrumpft, sofort neu vermessen; sonst erstmals zeichnen.
      for (const el of card.querySelectorAll('.ystats-chart[data-chart]')) {
        if (charts.has(el)) charts.get(el).resize();
        else renderChart(el, p);
      }
    }
  }
  localStorage.setItem(HIDDEN_KEY, JSON.stringify([...hidden]));
  syncVisibility();
};

/**
 * Badge am Menü-Knopf und Hinweis "alle ausgeblendet" an den aktuellen Zustand anpassen.
 *
 * @returns {void}
 */
const syncVisibility = () => {
  const count = cardList().filter((card) => card.hidden).length;
  const badge = menuButton.querySelector('.badge');
  badge.hidden = count === 0;
  badge.textContent = String(count);
  menuButton.title = count ? T.hiddenCount.replace('%d', count) : '';
  allHiddenNote.hidden = cardList().some((card) => !card.hidden);
};

/**
 * Menü-Inhalt aus den Karten im DOM aufbauen: je Gruppe eine Überschrift, je Karte eine Checkbox.
 *
 * @returns {void}
 */
const buildMenu = () => {
  const groups = Map.groupBy(cardList(), (card) => card.dataset.group);
  const list = menu.querySelector('.ystats-menu-groups');
  list.replaceChildren(...[...groups].map(([group, cards]) => {
    const fieldset = document.createElement('fieldset');
    fieldset.append(Object.assign(document.createElement('legend'), { textContent: T.groups[group] ?? group }));
    for (const card of cards) {
      const label = document.createElement('label');
      const box = Object.assign(document.createElement('input'), { type: 'checkbox', className: 'input', checked: !card.hidden });
      box.dataset.target = card.dataset.card; // nicht data-card: das kennzeichnet nur die Karten selbst
      label.append(box, card.querySelector('.card-title').textContent);
      fieldset.append(label);
    }
    return fieldset;
  }));
};

// Gespeicherte Sichtbarkeit anwenden – vor dem ersten Zeichnen, damit versteckte Diagramme gar nicht erst entstehen.
{
  const hidden = hiddenSet();
  for (const card of cardList()) card.hidden = hidden.has(card.dataset.card);
}
syncVisibility();

// ── Darstellung wählen ────────────────────────────────────────────────────────────────
// Jede Verteilung mit mehreren Darstellungen bekommt einen Umschalter (Klick = nächste Darstellung); die Wahl wird im Browser gespeichert.
const svg = (paths) => `<svg aria-hidden="true" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${paths}</svg>`;
const ICONS = {
  bar: svg('<path d="M4 6h12M4 12h16M4 18h8"/>'),
  pie: svg('<path d="M21 12A9 9 0 1 1 12 3v9z"/><path d="M15 3.5A9 9 0 0 1 20.5 9H15z"/>'),
  column: svg('<path d="M6 20V12M12 20V5M18 20v-9"/>'),
  stack: svg('<rect x="3" y="9" width="18" height="6" rx="1"/><path d="M12 9v6"/>'),
  diverge: svg('<path d="M12 4v16M12 8H5M12 16h7"/>'),
  heatmap: svg('<rect x="4" y="4" width="7" height="7" rx="1"/><rect x="13" y="4" width="7" height="7" rx="1"/><rect x="4" y="13" width="7" height="7" rx="1"/><rect x="13" y="13" width="7" height="7" rx="1"/>'),
  scatter: svg('<circle cx="7" cy="16" r="1.5"/><circle cx="12" cy="9" r="1.5"/><circle cx="17" cy="14" r="1.5"/><circle cx="18" cy="6" r="1.5"/>'),
  timeline: svg('<path d="M3 17l5-6 4 3 5-8 4 5"/>'),
  spark: svg('<path d="M3 17l4-5 3 3 4-7 3 4 4-3"/>'),
  list: svg('<path d="M8 6h12M8 12h12M8 18h12M4 6h.01M4 12h.01M4 18h.01"/>'),
  table: svg('<rect x="3" y="5" width="18" height="14" rx="1"/><path d="M3 10h18M9 5v14"/>'),
};

/**
 * Knopf und Beschriftung auf die nächste Darstellung einstellen (zeigt, wohin ein Klick umschaltet).
 *
 * @param {HTMLButtonElement} button Umschalter der Karte.
 * @param {string}            next   Darstellung, zu der ein Klick wechselt.
 * @returns {void}
 */
const syncViewButton = (button, next) => {
  button.innerHTML = ICONS[next];
  button.setAttribute('aria-label', T.view.replace('%s', T.modes[next]));
  button.title = button.getAttribute('aria-label');
};

/**
 * Umschalter-Knopf in den Kartenkopf setzen.
 *
 * @param {HTMLElement} card   Karte.
 * @param {string}      next   Darstellung, zu der der erste Klick wechselt.
 * @param {() => string} onClick Wechselt die Darstellung und liefert die danach folgende.
 * @returns {void}
 */
const addViewButton = (card, next, onClick) => {
  const button = Object.assign(document.createElement('button'), { type: 'button', className: 'btn ystats-view' });
  button.dataset.variant = 'ghost';
  button.dataset.size = 'icon-sm';
  syncViewButton(button, next);
  /**
   * Darstellung der Karte wechseln.
   * @listens click
   */
  button.addEventListener('click', () => syncViewButton(button, onClick()));
  card.querySelector('.ystats-card-actions').prepend(button);
};

for (const el of document.querySelectorAll('.ystats-chart[data-chart^="dist:"]')) {
  const key = el.dataset.chart.slice('dist:'.length);
  const list = modesOf(key);
  if (!list || list.length < 2) continue;
  setMode(el, key, modeOf(key));
  const after = (mode) => list[(list.indexOf(mode) + 1) % list.length];
  addViewButton(el.closest('[data-card]'), after(modeOf(key)), () => {
    const mode = after(modeOf(key));
    localStorage.setItem(MODE_KEY, JSON.stringify({ ...savedModes(), [key]: mode }));
    setMode(el, key, mode);
    renderChart(el);
    return after(mode);
  });
}

// Popup "Alle Referrer-Websites": Knopf an den Referrer-Karten, Suche, Klick auf eine Zeile filtert auf die Website.
{
  const dialog = document.getElementById('ystats-referrers');
  const search = document.getElementById('ystats-ref-search');
  if (dialog) {
    for (const id of ['dist:ref_hosts', 'dist:referrers']) {
      const card = document.querySelector(`[data-card="${id}"]`);
      if (!card?.querySelector('.ystats-chart')) continue;
      const button = Object.assign(document.createElement('button'), { type: 'button', className: 'btn ystats-view', innerHTML: ICONS.list });
      button.dataset.variant = 'ghost';
      button.dataset.size = 'icon-sm';
      button.setAttribute('aria-label', T.refList);
      button.title = T.refList;
      /**
       * Referrer-Liste öffnen und in die Suche springen.
       * @listens click
       */
      button.addEventListener('click', () => {
        dialog.showModal();
        search.focus();
      });
      card.querySelector('.ystats-card-actions').prepend(button);
    }

    /**
     * Liste nach Website oder Gruppe filtern.
     * @listens input
     */
    search.addEventListener('input', () => {
      const needle = search.value.trim().toLowerCase();
      let shown = 0;
      for (const row of dialog.querySelectorAll('tbody tr')) {
        row.hidden = needle !== '' && !row.textContent.toLowerCase().includes(needle);
        shown += row.hidden ? 0 : 1;
      }
      document.getElementById('ystats-ref-none').hidden = shown > 0;
    });

    /**
     * Klick auf eine Website: Auswertung darauf filtern.
     * @listens click
     */
    dialog.addEventListener('click', ({ target }) => {
      const host = target.closest?.('button[data-host]')?.dataset.host;
      if (host) drill({ refhost: host });
    });
  }
}

// Trending-Tabelle: Mini-Verlauf (7 Tage) ein-/ausblenden.
{
  const card = document.querySelector('[data-card="trending"]');
  if (card?.querySelector('.ystats-spark')) {
    const apply = (mode) => card.toggleAttribute('data-nospark', mode === 'table');
    apply(savedModes().trending);
    addViewButton(card, savedModes().trending === 'table' ? 'spark' : 'table', () => {
      const mode = card.hasAttribute('data-nospark') ? 'spark' : 'table';
      localStorage.setItem(MODE_KEY, JSON.stringify({ ...savedModes(), trending: mode }));
      apply(mode);
      return mode === 'table' ? 'spark' : 'table';
    });
  }
}

renderAll();

/**
 * Menü beim Öffnen frisch aufbauen (Titel, Reihenfolge und Zustand können sich geändert haben).
 * @listens toggle
 */
menu.addEventListener('toggle', (event) => {
  if (event.newState === 'open') buildMenu();
});

/**
 * Checkbox im Menü: Karte ein-/ausblenden.
 * @listens change
 */
menu.addEventListener('change', (event) => {
  const id = event.target.dataset.target;
  const card = cardList().find((c) => c.dataset.card === id);
  if (card) setVisible([card], event.target.checked);
});

/**
 * "Alle einblenden" / "Alle ausblenden" im Menü und im Hinweis.
 * @listens click
 */
document.addEventListener('click', (event) => {
  const action = event.target.closest('[data-visibility]')?.dataset.visibility;
  if (!action) return;
  setVisible(cardList(), action === 'show');
  if (menu.matches(':popover-open')) buildMenu();
});

/**
 * ✕ in der Karte: ausblenden; Fokus auf den Griff der nächsten sichtbaren Karte (sonst Menü-Knopf).
 * @listens click
 */
grid.addEventListener('click', (event) => {
  const card = event.target.closest('.ystats-hide')?.closest('[data-card]');
  if (!card) return;
  const visible = cardList().filter((c) => !c.hidden);
  const next = visible[visible.indexOf(card) + 1] ?? visible[visible.indexOf(card) - 1];
  setVisible([card], false);
  (next?.querySelector('.ystats-hide') ?? menuButton).focus();
});

