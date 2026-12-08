import { writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const S = 58;
const COS = Math.cos(Math.PI / 6);
const SIN = 0.5;

function proj(x, y, z) {
  return [(x - y) * COS * S, (x + y) * SIN * S - z * S];
}

function fmt(n) {
  return n.toFixed(1);
}

function poly(points) {
  return points.map((p, i) => `${i === 0 ? 'M' : 'L'}${fmt(p[0])} ${fmt(p[1])}`).join(' ') + ' Z';
}

function esc(value) {
  return String(value).replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;');
}

function boxFaces(x, y, z, w, d, h, fill) {
  const p = (dx, dy, dz) => proj(x + dx, y + dy, z + dz);
  const right = [p(w, 0, 0), p(w, d, 0), p(w, d, h), p(w, 0, h)];
  const left = [p(0, d, 0), p(w, d, 0), p(w, d, h), p(0, d, h)];
  const top = [p(0, 0, h), p(w, 0, h), p(w, d, h), p(0, d, h)];
  return [
    `<path d="${poly(right)}" fill="${fill.right}" stroke="${fill.stroke}" stroke-width="1.6" stroke-linejoin="round"/>`,
    `<path d="${poly(left)}" fill="${fill.left}" stroke="${fill.stroke}" stroke-width="1.6" stroke-linejoin="round"/>`,
    `<path d="${poly(top)}" fill="${fill.top}" stroke="${fill.stroke}" stroke-width="1.6" stroke-linejoin="round"/>`,
  ].join('\n');
}

function topMatrix(x, y, z, w, d, h) {
  const a = (w * COS * S) / 100;
  const b = (w * SIN * S) / 100;
  const c = (-d * COS * S) / 100;
  const dMat = (d * SIN * S) / 100;
  const [ox, oy] = proj(x, y, z + h);
  return `matrix(${fmt(a)} ${fmt(b)} ${fmt(c)} ${fmt(dMat)} ${fmt(ox)} ${fmt(oy)})`;
}

const icons = {
  browser: `
    <rect x="14" y="18" width="72" height="58" rx="6" fill="#ffffff" stroke="#1864ab" stroke-width="4.5"/>
    <path d="M20 34 H80" stroke="#1864ab" stroke-width="4.5"/>
    <circle cx="26" cy="26" r="2.6" fill="#4dabf7" stroke="none"/>
    <circle cx="35" cy="26" r="2.6" fill="#74c0fc" stroke="none"/>
    <rect x="24" y="44" width="50" height="6" rx="2" fill="#4dabf7" stroke="none"/>
    <rect x="24" y="56" width="32" height="6" rx="2" fill="#d0ebff" stroke="none"/>
  `,
  api: `
    <rect x="34" y="12" width="10" height="18" rx="3" fill="#ffffff" stroke="#1864ab" stroke-width="4.5"/>
    <rect x="56" y="12" width="10" height="18" rx="3" fill="#ffffff" stroke="#1864ab" stroke-width="4.5"/>
    <rect x="26" y="28" width="48" height="34" rx="7" fill="#ffffff" stroke="#1864ab" stroke-width="4.5"/>
    <path d="M50 62 V84" stroke="#1864ab" stroke-width="4.5"/>
    <path d="M38 74 H62" stroke="#1864ab" stroke-width="4.5"/>
  `,
  shield: `
    <path d="M50 12 L82 26 V52 C82 70 50 88 50 88 C50 88 18 70 18 52 V26 Z" fill="#ffffff" stroke="#e67700" stroke-width="4.5"/>
    <circle cx="50" cy="46" r="9" fill="none" stroke="#e67700" stroke-width="4.5"/>
    <path d="M50 55 V70" stroke="#e67700" stroke-width="4.5"/>
  `,
  package: `
    <path d="M16 40 L50 22 L84 40 L50 58 Z" fill="#ffffff" stroke="#2b8a3e" stroke-width="4.5"/>
    <path d="M16 40 V68 L50 86 V58" fill="#d3f9d8" stroke="#2b8a3e" stroke-width="4.5"/>
    <path d="M84 40 V68 L50 86 V58" fill="#b2f2bb" stroke="#2b8a3e" stroke-width="4.5"/>
    <path d="M50 22 V58" stroke="#2b8a3e" stroke-width="4.5"/>
  `,
  key: `
    <circle cx="34" cy="50" r="16" fill="#ffffff" stroke="#c92a2a" stroke-width="4.5"/>
    <circle cx="34" cy="50" r="6" fill="none" stroke="#c92a2a" stroke-width="3.5"/>
    <path d="M48 50 H86" stroke="#c92a2a" stroke-width="4.5"/>
    <path d="M70 50 V64" stroke="#c92a2a" stroke-width="4.5"/>
    <path d="M82 50 V62" stroke="#c92a2a" stroke-width="4.5"/>
  `,
};

function iconGroup(x, y, z, w, d, h, name) {
  return `<g transform="${topMatrix(x, y, z, w, d, h)}">${icons[name]}</g>`;
}

function cylinder(cx, cy, z, r, h, fill) {
  const rx = r * Math.SQRT2 * COS * S;
  const ry = r * Math.SQRT2 * SIN * S;
  const [tx, ty] = proj(cx, cy, z + h);
  const [bx, by] = proj(cx, cy, z);
  const body = `M ${fmt(tx - rx)} ${fmt(ty)} L ${fmt(bx - rx)} ${fmt(by)} A ${fmt(rx)} ${fmt(ry)} 0 0 0 ${fmt(bx + rx)} ${fmt(by)} L ${fmt(tx + rx)} ${fmt(ty)}`;
  return [
    `<path d="${body}" fill="${fill.left}" stroke="${fill.stroke}" stroke-width="1.6"/>`,
    `<path d="M ${fmt(tx)} ${fmt(ty)} L ${fmt(tx + rx)} ${fmt(ty)} L ${fmt(bx + rx)} ${fmt(by)} A ${fmt(rx)} ${fmt(ry)} 0 0 1 ${fmt(bx)} ${fmt(by)} Z" fill="${fill.right}" stroke="none"/>`,
    `<ellipse cx="${fmt(tx)}" cy="${fmt(ty)}" rx="${fmt(rx)}" ry="${fmt(ry)}" fill="${fill.top}" stroke="${fill.stroke}" stroke-width="1.6"/>`,
    `<ellipse cx="${fmt(tx)}" cy="${fmt(ty + ry * 0.45)}" rx="${fmt(rx * 0.55)}" ry="${fmt(ry * 0.55)}" fill="none" stroke="${fill.stroke}" stroke-width="2"/>`,
  ].join('\n');
}

function arrow(from, to, color) {
  const [x1, y1] = proj(from[0], from[1], from[2]);
  const [x2, y2] = proj(to[0], to[1], to[2]);
  const angle = Math.atan2(y2 - y1, x2 - x1);
  const head = 16;
  const endX = x2 - Math.cos(angle) * 12;
  const endY = y2 - Math.sin(angle) * 12;
  const wing = 0.42;
  const p1 = [x2 - Math.cos(angle - wing) * head, y2 - Math.sin(angle - wing) * head];
  const p2 = [x2 - Math.cos(angle + wing) * head, y2 - Math.sin(angle + wing) * head];
  return [
    `<line x1="${fmt(x1)}" y1="${fmt(y1)}" x2="${fmt(endX)}" y2="${fmt(endY)}" stroke="${color}" stroke-width="3" stroke-linecap="round"/>`,
    `<path d="M${fmt(x2)} ${fmt(y2)} L${fmt(p1[0])} ${fmt(p1[1])} L${fmt(p2[0])} ${fmt(p2[1])} Z" fill="${color}"/>`,
  ].join('\n');
}

const theme = {
  client: { top: '#e7f5ff', left: '#a5d8ff', right: '#74c0fc', stroke: '#1864ab' },
  rest: { top: '#d0ebff', left: '#74c0fc', right: '#4dabf7', stroke: '#1864ab' },
  plugin: { top: '#fff3bf', left: '#ffe066', right: '#ffd43b', stroke: '#e67700' },
  toolkit: { top: '#d3f9d8', left: '#8ce99a', right: '#69db7c', stroke: '#2b8a3e' },
  db: { top: '#f8f9fa', left: '#dee2e6', right: '#ced4da', stroke: '#495057' },
  secret: { top: '#ffe3e3', left: '#ffc9c9', right: '#ffa8a8', stroke: '#c92a2a' },
  clientPad: { top: '#f8fbff', left: '#d0ebff', right: '#a5d8ff', stroke: '#74c0fc' },
  serverPad: { top: '#fffdf5', left: '#fff3bf', right: '#ffe8a3', stroke: '#f08c00' },
  dbPad: { top: '#f8f9fa', left: '#e9ecef', right: '#dee2e6', stroke: '#868e96' },
};

const row = 8.4;
const step = 3.7;
const bw = 2.25;
const bd = 2.25;
const base = 0.38;

function center(index) {
  const t = index * step;
  return [t, row - t];
}

const [bx, by] = center(0);
const [rx, ry] = center(1);
const [px, py] = center(2);
const [dx, dy] = center(3);

const browser = { x: bx - bw / 2, y: by - bd / 2, z: base, w: bw, d: bd, h: 1.35, fill: theme.client, icon: 'browser' };
const rest = { x: rx - bw / 2, y: ry - bd / 2, z: base, w: bw, d: bd, h: 1.45, fill: theme.rest, icon: 'api' };
const plugin = { x: px - bw / 2, y: py - bd / 2, z: base, w: bw, d: bd, h: 1.55, fill: theme.plugin, icon: 'shield' };
const toolkit = {
  x: plugin.x + 0.48,
  y: plugin.y + 0.48,
  z: base + plugin.h,
  w: 1.3,
  d: 1.3,
  h: 0.72,
  fill: theme.toolkit,
  icon: 'package',
};
const secret = {
  x: plugin.x - 0.15,
  y: plugin.y + 4.15,
  z: base,
  w: 1.45,
  d: 1.45,
  h: 1.05,
  fill: theme.secret,
  icon: 'key',
};
const db = { cx: dx, cy: dy, z: base, r: 1.12, h: 1.6, fill: theme.db };

function padBox(items, margin) {
  const minX = Math.min(...items.map((item) => item.x)) - margin;
  const minY = Math.min(...items.map((item) => item.y)) - margin;
  const maxX = Math.max(...items.map((item) => item.x + item.w)) + margin;
  const maxY = Math.max(...items.map((item) => item.y + item.d)) + margin;
  return { x: minX, y: minY, w: maxX - minX, d: maxY - minY };
}

const clientPad = padBox([browser], 0.55);
const serverPad = padBox([rest, plugin, secret], 0.7);
const dbPad = { x: db.cx - 1.7, y: db.cy - 1.7, w: 3.4, d: 3.4 };

const parts = [];
const ground = [
  proj(clientPad.x - 1.2, clientPad.y - 0.6, 0),
  proj(dbPad.x + dbPad.w + 1.4, dbPad.y - 0.8, 0),
  proj(dbPad.x + dbPad.w + 0.6, secret.y + secret.d + 2.4, 0),
  proj(clientPad.x - 1.6, secret.y + secret.d + 2.2, 0),
];
parts.push(`<path d="${poly(ground)}" fill="#f4f7fb"/>`);

parts.push(boxFaces(clientPad.x, clientPad.y, 0, clientPad.w, clientPad.d, base, theme.clientPad));
parts.push(boxFaces(dbPad.x, dbPad.y, 0, dbPad.w, dbPad.d, base, theme.dbPad));
parts.push(boxFaces(serverPad.x, serverPad.y, 0, serverPad.w, serverPad.d, base, theme.serverPad));

for (const block of [browser, rest, plugin, secret]) {
  parts.push(boxFaces(block.x, block.y, block.z, block.w, block.d, block.h, block.fill));
  parts.push(iconGroup(block.x, block.y, block.z, block.w, block.d, block.h, block.icon));
}
parts.push(boxFaces(toolkit.x, toolkit.y, toolkit.z, toolkit.w, toolkit.d, toolkit.h, toolkit.fill));
parts.push(iconGroup(toolkit.x, toolkit.y, toolkit.z, toolkit.w, toolkit.d, toolkit.h, toolkit.icon));
parts.push(cylinder(db.cx, db.cy, db.z, db.r, db.h, db.fill));

const zLine = base + 0.08;
parts.push(arrow([browser.x + browser.w + 0.05, browser.y + 0.15, zLine], [rest.x - 0.08, rest.y + rest.d - 0.1, zLine], '#1864ab'));
parts.push(arrow([rest.x + rest.w + 0.05, rest.y + 0.15, zLine], [plugin.x - 0.08, plugin.y + plugin.d - 0.1, zLine], '#345066'));
parts.push(arrow([plugin.x + plugin.w * 0.25, plugin.y + plugin.d + 0.02, zLine], [secret.x + secret.w * 0.2, secret.y - 0.02, secret.z + secret.h * 0.4], '#c92a2a'));
parts.push(arrow(
  [plugin.x + plugin.w + 0.05, plugin.y + 0.2, zLine],
  [db.cx - db.r * 0.75, db.cy + db.r * 0.75, zLine],
  '#495057',
));

const labels = [];
function addLabel(anchor, dx, dy, lines, size, weight, fill) {
  labels.push({ x: anchor[0] + dx, y: anchor[1] + dy, lines, size, weight, fill });
}

const topOf = (block) => proj(block.x + block.w / 2, block.y + block.d / 2, block.z + block.h);
addLabel(topOf(browser), 0, -78, ['Browser / SPA', 'JWT in memory', 'HttpOnly cookie'], 22, 700, '#1c2b33');
addLabel(topOf(rest), 0, -72, ['REST jwt/v1'], 22, 700, '#1c2b33');
addLabel(topOf(toolkit), 0, -64, ['Prefixed toolkit', 'inside the plugin'], 20, 700, '#1c2b33');
addLabel(proj(db.cx + db.r, db.cy, db.z + db.h), 150, 8, ['jwt_refresh_tokens', 'WordPress database'], 20, 700, '#1c2b33');

const clientTitle = proj(clientPad.x + clientPad.w / 2, clientPad.y, base + 0.9);
addLabel(clientTitle, -10, -124, ['Client'], 32, 750, '#1864ab');
const frontTip = proj(serverPad.x + serverPad.w, serverPad.y + serverPad.d, 0);
addLabel(frontTip, -210, 62, ['JMJAP_SECRET', 'wp-config.php'], 18, 700, '#c92a2a');
addLabel(frontTip, 150, 70, ['WordPress server'], 28, 750, '#e67700');
const https = proj((browser.x + browser.w + rest.x) / 2, (browser.y + rest.y + rest.d) / 2, zLine);
addLabel(https, 0, 36, ['HTTPS'], 22, 750, '#1864ab');
const dbLink = proj((plugin.x + plugin.w + db.cx) / 2, (plugin.y + db.cy) / 2, zLine);
addLabel(dbLink, 0, 34, ['plugin to DB'], 18, 700, '#495057');

const labelSvg = [];
const boxes = [];
for (const label of labels) {
  const widths = label.lines.map((line) => line.length * label.size * 0.56);
  const width = Math.max(...widths);
  const lineH = label.size + 6;
  const height = label.lines.length * lineH;
  boxes.push({
    x: label.x - width / 2,
    y: label.y - lineH,
    w: width,
    h: height,
    text: label.lines.join(' '),
  });
  const tspans = label.lines
    .map((line, index) => `<tspan x="${fmt(label.x)}" dy="${index === 0 ? 0 : lineH}">${esc(line)}</tspan>`)
    .join('');
  labelSvg.push(
    `<text x="${fmt(label.x)}" y="${fmt(label.y)}" text-anchor="middle" font-family="Inter, Liberation Sans, sans-serif" font-size="${label.size}" font-weight="${label.weight}" fill="${label.fill}">${tspans}</text>`,
  );
}

let minX = Infinity;
let minY = Infinity;
let maxX = -Infinity;
let maxY = -Infinity;
function consider(x, y) {
  minX = Math.min(minX, x);
  maxX = Math.max(maxX, x);
  minY = Math.min(minY, y);
  maxY = Math.max(maxY, y);
}
for (const point of ground) consider(point[0], point[1]);
for (const block of [browser, rest, plugin, toolkit, secret, clientPad, serverPad, dbPad]) {
  for (const dx of [0, block.w]) {
    for (const dy of [0, block.d]) {
      for (const dz of [0, block.h || base]) {
        const p = proj(block.x + dx, block.y + dy, (block.z || 0) + dz);
        consider(p[0], p[1]);
      }
    }
  }
}
for (const box of boxes) {
  consider(box.x, box.y);
  consider(box.x + box.w, box.y + box.h);
}
consider(0, maxY + 36);

const legend = [
  ['#a5d8ff', '#1864ab', 'Client'],
  ['#ffec99', '#e67700', 'Plugin'],
  ['#b2f2bb', '#2b8a3e', 'Toolkit'],
  ['#e9ecef', '#868e96', 'Database'],
  ['#ffc9c9', '#c92a2a', 'Secret'],
];
const legendY = maxY + 28;
let legendX = minX;
const legendParts = [];
for (const [fill, stroke, name] of legend) {
  legendParts.push(`<rect x="${fmt(legendX)}" y="${fmt(legendY)}" width="18" height="18" rx="3" fill="${fill}" stroke="${stroke}"/>`);
  legendParts.push(`<text x="${fmt(legendX + 26)}" y="${fmt(legendY + 15)}" font-family="Inter, Liberation Sans, sans-serif" font-size="18" font-weight="650" fill="#1c2b33">${esc(name)}</text>`);
  legendX += 26 + name.length * 11 + 28;
}
consider(minX, legendY);
consider(legendX, legendY + 24);

const pad = 32;
const width = maxX - minX + pad * 2;
const height = maxY - minY + pad * 2 + 8;
const svg = `<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" width="${fmt(width)}" height="${fmt(height)}" viewBox="0 0 ${fmt(width)} ${fmt(height)}">
  <rect width="100%" height="100%" fill="#ffffff"/>
  <g transform="translate(${fmt(pad - minX)} ${fmt(pad - minY)})">
    ${parts.join('\n')}
    ${labelSvg.join('\n')}
    ${legendParts.join('\n')}
  </g>
</svg>
`;

const out = join(dirname(fileURLToPath(import.meta.url)), 'architecture.svg');
writeFileSync(out, svg);
console.log(out, width.toFixed(0), height.toFixed(0));
for (let i = 0; i < boxes.length; i += 1) {
  for (let j = i + 1; j < boxes.length; j += 1) {
    const a = boxes[i];
    const b = boxes[j];
    const hit = a.x < b.x + b.w && a.x + a.w > b.x && a.y < b.y + b.h && a.y + a.h > b.y;
    if (hit) console.log('overlap', a.text, '|', b.text);
  }
}
