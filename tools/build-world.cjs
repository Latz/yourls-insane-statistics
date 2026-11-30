// Erzeugt assets/vendor/world.json für die Weltkarte der Statistikseite.
//
// world-atlas (TopoJSON, ISO-numerische IDs) → GeoJSON mit ISO-Alpha-2 als Regionsname (= country_code in YOURLS)
// + Ländernamen auf Deutsch und Englisch (names.de / names.en). Antarktis entfernt, Länder an der Datumsgrenze (±180°) aufgeteilt.
// Liest die Pakete nur als JSON-Daten (kein fremder Code wird ausgeführt); TopoJSON wird hier selbst dekodiert.
//
// Neu erzeugen (z. B. nach Update von world-atlas oder i18n-iso-countries), aus dem Plugin-Ordner:
//
//   mkdir -p /tmp/world-src && cd /tmp/world-src
//   npm pack world-atlas@2 i18n-iso-countries@7
//   for f in *.tgz; do mkdir -p "${f%.tgz}" && tar xzf "$f" -C "${f%.tgz}"; done
//   cd -
//   node tools/build-world.cjs \
//     /tmp/world-src/world-atlas-*/package/countries-110m.json \
//     /tmp/world-src/i18n-iso-countries-*/package/codes.json \
//     /tmp/world-src/i18n-iso-countries-*/package/langs \
//     assets/vendor/world.json
//
// Ausgabe prüfen: "lon range -180 180" (sonst Streifen auf der Karte) und "ohne Code: -".
// Danach Versionen im Dateikopf von plugin.php aktualisieren.
const fs = require('fs');
const [, , worldFile, codesFile, langsDir, out] = process.argv;
const topo = JSON.parse(fs.readFileSync(worldFile, 'utf8'));
const codes = JSON.parse(fs.readFileSync(codesFile, 'utf8'));

const { scale: [sx, sy], translate: [tx, ty] } = topo.transform;
const r2 = (v) => Math.round(v * 100) / 100;
// Delta-kodierte, quantisierte Bögen → absolute Koordinaten.
const arcs = topo.arcs.map((arc) => {
  let x = 0, y = 0;
  return arc.map(([dx, dy]) => { x += dx; y += dy; return [x * sx + tx, y * sy + ty]; });
});
const ring = (idx) => idx.flatMap((i, n) => {
  const pts = i >= 0 ? arcs[i] : [...arcs[~i]].reverse();
  return n === 0 ? pts : pts.slice(1);
});

// Datumsgrenze: Ringe, die ±180° überqueren, erst lückenlos "abwickeln", dann an ±180° in zwei Teile schneiden.
// Sonst zeichnet ECharts Streifen quer über die Karte (Russland, Fidschi, Alaska).
const unwrap = (pts) => pts.reduce((out, [lon, lat]) => {
  const prev = out.length ? out[out.length - 1][0] : lon;
  while (lon - prev > 180) lon -= 360;
  while (lon - prev < -180) lon += 360;
  out.push([lon, lat]);
  return out;
}, []);
// Sutherland-Hodgman für eine Halbebene (x ≤ limit bzw. x ≥ limit).
const clip = (pts, limit, keepBelow) => {
  const inside = ([x]) => (keepBelow ? x <= limit : x >= limit);
  const cut = ([x1, y1], [x2, y2]) => [limit, y1 + ((limit - x1) / (x2 - x1)) * (y2 - y1)];
  const out = [];
  pts.forEach((cur, i) => {
    const prev = pts[(i + pts.length - 1) % pts.length];
    if (inside(cur)) {
      if (!inside(prev)) out.push(cut(prev, cur));
      out.push(cur);
    } else if (inside(prev)) {
      out.push(cut(prev, cur));
    }
  });
  return out.length >= 3 ? [...out, out[0]] : null;
};
const shift = (pts, d) => pts.map(([x, y]) => [x + d, y]);
// Ein Polygon (Außenring + Löcher) → 1 oder 2 Polygone ohne Überquerung der Datumsgrenze.
const splitPolygon = (rings) => {
  const outer = unwrap(rings[0]);
  const xs = outer.map(([x]) => x);
  const max = Math.max(...xs), min = Math.min(...xs);
  if (max <= 180 && min >= -180) return [[outer, ...rings.slice(1)]];
  const d = max > 180 ? -360 : 360;
  const limit = max > 180 ? 180 : -180;
  return [clip(outer, limit, max > 180), clip(shift(outer, d), -limit, max <= 180)].filter(Boolean).map((r) => [r]);
};
const roundRing = (r) => r.map(([x, y]) => [r2(x), r2(y)]);
const polygons = (polys) => polys.flatMap((rings) => splitPolygon(rings.map(ring))).map((poly) => poly.map(roundRing));

const byNum = Object.fromEntries(codes.map(([a2, , num]) => [num, a2]));
const special = { Kosovo: 'XK', 'N. Cyprus': 'CY', Somaliland: 'SO' };
const missing = [];
const features = topo.objects.countries.geometries
  .filter((g) => g.properties.name !== 'Antarctica' && g.arcs)
  .map((g) => {
    const a2 = byNum[g.id] ?? special[g.properties.name];
    if (!a2) missing.push(g.properties.name);
    const polys = polygons(g.type === 'Polygon' ? [g.arcs] : g.arcs);
    const geometry = polys.length === 1 ? { type: 'Polygon', coordinates: polys[0] } : { type: 'MultiPolygon', coordinates: polys };
    return { type: 'Feature', properties: { name: a2 ?? `?${g.properties.name}` }, geometry };
  });

// Pro Sprache ISO-Alpha-2 → erster (gebräuchlichster) Name; Kosovo fehlt in ISO 3166.
const names = Object.fromEntries(['de', 'en'].map((lang) => {
  const list = JSON.parse(fs.readFileSync(`${langsDir}/${lang}.json`, 'utf8')).countries;
  return [lang, { ...Object.fromEntries(Object.entries(list).map(([k, v]) => [k, Array.isArray(v) ? v[0] : v])), XK: 'Kosovo' }];
}));
fs.writeFileSync(out, JSON.stringify({ geo: { type: 'FeatureCollection', features }, names }));
const xs = features.flatMap((f) => f.geometry.coordinates.flat(3).filter((_, i) => i % 2 === 0));
console.log('lon range', Math.min(...xs), Math.max(...xs));
console.log('features', features.length, '| ohne Code:', missing.join(', ') || '-');
