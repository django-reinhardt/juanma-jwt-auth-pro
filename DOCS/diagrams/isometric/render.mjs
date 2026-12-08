import { writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const S = 54;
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
  return String(value)
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;');
}

function boxFaces(x, y, z, w, d, h, fill) {
  const p = (dx, dy, dz) => proj(x + dx, y + dy, z + dz);
  const right = [p(w, 0, 0), p(w, d, 0), p(w, d, h), p(w, 0, h)];
  const left = [p(0, d, 0), p(w, d, 0), p(w, d, h), p(0, d, h)];
  const top = [p(0, 0, h), p(w, 0, h), p(w, d, h), p(0, d, h)];
  const stroke = fill.stroke;
  return [
    `<path d="${poly(right)}" fill="${fill.right}" stroke="${stroke}" stroke-width="1.4" stroke-linejoin="round"/>`,
    `<path d="${poly(left)}" fill="${fill.left}" stroke="${stroke}" stroke-width="1.4" stroke-linejoin="round"/>`,
    `<path d="${poly(top)}" fill="${fill.top}" stroke="${stroke}" stroke-width="1.4" stroke-linejoin="round"/>`,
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

function iconGroup(x, y, z, w, d, h, body) {
  return `<g transform="${topMatrix(x, y, z, w, d, h)}" fill="none" stroke-linecap="round" stroke-linejoin="round">${body}</g>`;
}

const icons = {
  browser: `
    <rect x="16" y="20" width="68" height="56" rx="6" fill="#ffffff" stroke="#1864ab" stroke-width="4"/>
    <path d="M22 34 H78" stroke="#1864ab" stroke-width="4"/>
    <circle cx="26" cy="27" r="2.4" fill="#4dabf7" stroke="none"/>
    <circle cx="34" cy="27" r="2.4" fill="#74c0fc" stroke="none"/>
    <circle cx="42" cy="27" r="2.4" fill="#a5d8ff" stroke="none"/>
    <rect x="26" y="42" width="48" height="5" rx="2" fill="#4dabf7" stroke="none"/>
    <rect x="26" y="54" width="32" height="5" rx="2" fill="#d0ebff" stroke="none"/>
  `,
  api: `
    <rect x="36" y="14" width="8" height="18" rx="3" fill="#ffffff" stroke="#1864ab" stroke-width="4"/>
    <rect x="56" y="14" width="8" height="18" rx="3" fill="#ffffff" stroke="#1864ab" stroke-width="4"/>
    <rect x="28" y="30" width="44" height="32" rx="7" fill="#ffffff" stroke="#1864ab" stroke-width="4"/>
    <path d="M50 62 V82" stroke="#1864ab" stroke-width="4"/>
    <path d="M40 74 H60" stroke="#1864ab" stroke-width="4"/>
  `,
  shield: `
    <path d="M50 14 L80 26 V50 C80 68 50 86 50 86 C50 86 20 68 20 50 V26 Z" fill="#ffffff" stroke="#e67700" stroke-width="4"/>
    <circle cx="50" cy="46" r="8" fill="none" stroke="#e67700" stroke-width="4"/>
    <path d="M50 54 V68" stroke="#e67700" stroke-width="4"/>
  `,
  package: `
    <path d="M18 38 L50 22 L82 38 L50 54 Z" fill="#ffffff" stroke="#2b8a3e" stroke-width="4"/>
    <path d="M18 38 V66 L50 82 V54" fill="#d3f9d8" stroke="#2b8a3e" stroke-width="4"/>
    <path d="M82 38 V66 L50 82 V54" fill="#b2f2bb" stroke="#2b8a3e" stroke-width="4"/>
    <path d="M50 22 V54" stroke="#2b8a3e" stroke-width="4"/>
    <path d="M34 30 L50 38 L66 30" stroke="#2b8a3e" stroke-width="3"/>
  `,
  key: `
    <circle cx="36" cy="50" r="16" fill="#ffffff" stroke="#c92a2a" stroke-width="4"/>
    <circle cx="36" cy="50" r="6" fill="none" stroke="#c92a2a" stroke-width="3"/>
    <path d="M50 50 H84" stroke="#c92a2a" stroke-width="4"/>
    <path d="M72 50 V62" stroke="#c92a2a" stroke-width="4"/>
    <path d="M82 50 V60" stroke="#c92a2a" stroke-width="4"/>
  `,
  oauth: `
    <path d="M34 44 V36 C34 26 66 26 66 36 V44" stroke="#e8590c" stroke-width="4"/>
    <rect x="26" y="44" width="48" height="34" rx="6" fill="#ffffff" stroke="#e8590c" stroke-width="4"/>
    <circle cx="50" cy="58" r="4" fill="#e8590c" stroke="none"/>
    <path d="M50 62 V70" stroke="#e8590c" stroke-width="3"/>
  `,
};

function cylinder(cx, cy, z, r, h, fill) {
  const rx = r * Math.SQRT2 * COS * S;
  const ry = r * Math.SQRT2 * SIN * S;
  const [tx, ty] = proj(cx, cy, z + h);
  const [bx, by] = proj(cx, cy, z);
  const body = `M ${fmt(tx - rx)} ${fmt(ty)} L ${fmt(bx - rx)} ${fmt(by)} A ${fmt(rx)} ${fmt(ry)} 0 0 0 ${fmt(bx + rx)} ${fmt(by)} L ${fmt(tx + rx)} ${fmt(ty)}`;
  const bandZ = z + h * 0.72;
  const [mx, my] = proj(cx, cy, bandZ);
  return [
    `<path d="${body}" fill="${fill.left}" stroke="${fill.stroke}" stroke-width="1.4" stroke-linejoin="round"/>`,
    `<path d="M ${fmt(tx)} ${fmt(ty)} L ${fmt(tx + rx)} ${fmt(ty)} L ${fmt(bx + rx)} ${fmt(by)} L ${fmt(bx)} ${fmt(by)} Z" fill="${fill.right}" stroke="none"/>`,
    `<ellipse cx="${fmt(bx)}" cy="${fmt(by)}" rx="${fmt(rx)}" ry="${fmt(ry)}" fill="none" stroke="${fill.stroke}" stroke-width="1.4"/>`,
    `<ellipse cx="${fmt(mx)}" cy="${fmt(my)}" rx="${fmt(rx)}" ry="${fmt(ry)}" fill="none" stroke="${fill.stroke}" stroke-width="1.2" opacity="0.55"/>`,
    `<ellipse cx="${fmt(tx)}" cy="${fmt(ty)}" rx="${fmt(rx)}" ry="${fmt(ry)}" fill="${fill.top}" stroke="${fill.stroke}" stroke-width="1.4"/>`,
    `<ellipse cx="${fmt(tx)}" cy="${fmt(ty + ry * 0.28)}" rx="${fmt(rx * 0.42)}" ry="${fmt(ry * 0.42)}" fill="none" stroke="${fill.stroke}" stroke-width="1.6"/>`,
  ].join('\n');
}

function shadow(x, y, z, w, d) {
  const p = (dx, dy) => proj(x + dx, y + dy, z);
  const points = [p(0.15, 0.15), p(w + 0.2, 0.05), p(w + 0.15, d + 0.25), p(0.05, d + 0.2)];
  return `<path d="${poly(points)}" fill="#1c2b33" opacity="0.08"/>`;
}

function arrow(from, to, color, dashed) {
  const [x1, y1] = proj(from[0], from[1], from[2]);
  const [x2, y2] = proj(to[0], to[1], to[2]);
  const angle = Math.atan2(y2 - y1, x2 - x1);
  const head = 14;
  const tipX = x2;
  const tipY = y2;
  const endX = x2 - Math.cos(angle) * (head - 2);
  const endY = y2 - Math.sin(angle) * (head - 2);
  const wing = 0.42;
  const p1 = [tipX - Math.cos(angle - wing) * head, tipY - Math.sin(angle - wing) * head];
  const p2 = [tipX - Math.cos(angle + wing) * head, tipY - Math.sin(angle + wing) * head];
  const dash = dashed ? ' stroke-dasharray="7 6"' : '';
  return [
    `<line x1="${fmt(x1)}" y1="${fmt(y1)}" x2="${fmt(endX)}" y2="${fmt(endY)}" stroke="${color}" stroke-width="2.6" stroke-linecap="round"${dash}/>`,
    `<path d="M${fmt(tipX)} ${fmt(tipY)} L${fmt(p1[0])} ${fmt(p1[1])} L${fmt(p2[0])} ${fmt(p2[1])} Z" fill="${color}"/>`,
  ].join('\n');
}

const theme = {
  client: { top: '#e7f5ff', left: '#a5d8ff', right: '#74c0fc', stroke: '#1864ab' },
  rest: { top: '#d0ebff', left: '#74c0fc', right: '#4dabf7', stroke: '#1864ab' },
  plugin: { top: '#fff3bf', left: '#ffe066', right: '#ffd43b', stroke: '#e67700' },
  toolkit: { top: '#d3f9d8', left: '#8ce99a', right: '#69db7c', stroke: '#2b8a3e' },
  db: { top: '#f8f9fa', left: '#dee2e6', right: '#ced4da', stroke: '#495057' },
  secret: { top: '#ffe3e3', left: '#ffc9c9', right: '#ffa8a8', stroke: '#c92a2a' },
  oauth: { top: '#fff4e6', left: '#ffd8a8', right: '#ffc078', stroke: '#e8590c' },
  platform: { top: '#f8fafc', left: '#e9ecef', right: '#dee2e6', stroke: '#adb5bd' },
  pad: { top: '#f8fafc', left: '#e7f5ff', right: '#d0ebff', stroke: '#a5d8ff' },
};

const rowY = 8.2;
const step = 3.35;
const bw = 2.15;
const bd = 2.15;
const bh = 1.42;
const base = 0.42;

function centerAt(index) {
  const t = index * step;
  return [t, rowY - t];
}

const [bx, by] = centerAt(0);
const [rx, ry] = centerAt(1);
const [px, py] = centerAt(2);
const [tx, ty] = centerAt(3);
const [dx, dy] = centerAt(4);

const blocks = [
  { id: 'browser', x: bx - bw / 2, y: by - bd / 2, z: base, w: bw, d: bd, h: 1.28, fill: theme.client, icon: 'browser', title: 'Browser / SPA', sub: 'Client' },
  { id: 'rest', x: rx - bw / 2, y: ry - bd / 2, z: base, w: bw, d: bd, h: bh, fill: theme.rest, icon: 'api', title: 'REST jwt/v1', sub: 'WordPress REST API' },
  { id: 'plugin', x: px - bw / 2, y: py - bd / 2, z: base, w: bw, d: bd, h: 1.58, fill: theme.plugin, icon: 'shield', title: 'JWT Auth Pro', sub: 'JuanMa_JWT_Auth_Pro' },
  { id: 'toolkit', x: tx - bw / 2, y: ty - bd / 2, z: base, w: bw, d: bd, h: 1.48, fill: theme.toolkit, icon: 'package', title: 'Prefixed toolkit', sub: 'JuanmaJwtAuthPro\\Vendor' },
];

const db = {
  id: 'db',
  cx: dx,
  cy: dy,
  z: base,
  r: 1.05,
  h: 1.55,
  fill: theme.db,
  title: 'jwt_refresh_tokens',
  sub: 'refresh token hashes',
};

const secret = {
  id: 'secret',
  x: px - 4.15,
  y: py - 1.15,
  z: base,
  w: 1.35,
  d: 1.35,
  h: 1.05,
  fill: theme.secret,
  icon: 'key',
  title: 'JMJAP_SECRET',
  sub: 'HS256 signing key',
};

const oauth = {
  id: 'oauth',
  x: px + 0.55,
  y: py + 3.55,
  z: base,
  w: 2.05,
  d: 2.05,
  h: 1.22,
  fill: theme.oauth,
  icon: 'oauth',
  title: 'OAuth2 Auth Pro',
  sub: 'coexists on REST auth',
};

const footprints = [...blocks, secret, oauth, { x: dx - 1.2, y: dy - 1.2, w: 2.4, d: 2.4 }];
const wpItems = footprints.filter((item) => item !== blocks[0]);
const minX = Math.min(...wpItems.map((item) => item.x)) - 1.15;
const minY = Math.min(...wpItems.map((item) => item.y)) - 1.05;
const maxX = Math.max(...wpItems.map((item) => item.x + item.w)) + 1.25;
const maxY = Math.max(...wpItems.map((item) => item.y + item.d)) + 1.35;

const parts = [];
const groundX0 = minX - 3.2;
const groundY0 = minY - 2.4;
const groundX1 = maxX + 1.6;
const groundY1 = maxY + 2.2;

function groundPoly(z) {
  return poly([
    proj(groundX0, groundY0, z),
    proj(groundX1, groundY0, z),
    proj(groundX1, groundY1, z),
    proj(groundX0, groundY1, z),
  ]);
}

parts.push(`<path d="${groundPoly(0)}" fill="#f3f6f9"/>`);
const grid = [];
for (let x = Math.ceil(groundX0); x <= groundX1; x += 1) {
  const a = proj(x, groundY0, 0);
  const b = proj(x, groundY1, 0);
  grid.push(`<line x1="${fmt(a[0])}" y1="${fmt(a[1])}" x2="${fmt(b[0])}" y2="${fmt(b[1])}" stroke="#dde3ea" stroke-width="1"/>`);
}
for (let y = Math.ceil(groundY0); y <= groundY1; y += 1) {
  const a = proj(groundX0, y, 0);
  const b = proj(groundX1, y, 0);
  grid.push(`<line x1="${fmt(a[0])}" y1="${fmt(a[1])}" x2="${fmt(b[0])}" y2="${fmt(b[1])}" stroke="#dde3ea" stroke-width="1"/>`);
}
parts.push(`<clipPath id="ground">${groundPoly(0).replace('Z', 'Z')}</clipPath>`);
parts.push(`<g clip-path="url(#ground)">${grid.join('\n')}</g>`);

const browser = blocks[0];
parts.push(shadow(browser.x - 0.18, browser.y - 0.18, 0.02, browser.w + 0.7, browser.d + 0.7));
parts.push(boxFaces(browser.x - 0.18, browser.y - 0.18, 0, browser.w + 0.36, browser.d + 0.36, base, theme.pad));

parts.push(shadow(minX, minY, 0.02, maxX - minX, maxY - minY));
parts.push(boxFaces(minX, minY, 0, maxX - minX, maxY - minY, base, theme.platform));

const sortable = [
  ...blocks.map((item) => ({ depth: item.x + item.y + item.w + item.d, draw: () => drawBlock(item) })),
  { depth: secret.x + secret.y + secret.w + secret.d, draw: () => drawBlock(secret) },
  { depth: oauth.x + oauth.y + oauth.w + oauth.d, draw: () => drawBlock(oauth) },
  { depth: dx + dy + 2.2, draw: () => cylinder(db.cx, db.cy, db.z, db.r, db.h, db.fill) },
];
sortable.sort((a, b) => a.depth - b.depth);
for (const item of sortable) parts.push(item.draw());

function drawBlock(item) {
  return [
    boxFaces(item.x, item.y, item.z, item.w, item.d, item.h, item.fill),
    iconGroup(item.x, item.y, item.z, item.w, item.d, item.h, icons[item.icon]),
  ].join('\n');
}

const zArrow = base + 0.06;
function edgeOut(item) {
  return [item.x + item.w + 0.08, item.y - 0.02, zArrow];
}
function edgeIn(item) {
  return [item.x - 0.08, item.y + item.d + 0.02, zArrow];
}

const chain = [blocks[0], blocks[1], blocks[2], blocks[3]];
for (let i = 0; i < chain.length - 1; i += 1) {
  parts.push(arrow(edgeOut(chain[i]), edgeIn(chain[i + 1]), '#345066', false));
}
const dbIn = [db.cx - db.r * 0.72, db.cy + db.r * 0.72, zArrow];
parts.push(arrow(edgeOut(blocks[3]), dbIn, '#345066', false));

const pluginTop = [blocks[2].x + 0.12, blocks[2].y + blocks[2].d * 0.42, blocks[2].z + blocks[2].h];
const secretTop = [secret.x + secret.w - 0.02, secret.y + secret.d * 0.55, secret.z + secret.h];
parts.push(arrow(pluginTop, secretTop, '#c92a2a', false));

const restFront = [blocks[1].x + blocks[1].w * 0.55, blocks[1].y + blocks[1].d + 0.12, zArrow];
const oauthBack = [oauth.x + 0.15, oauth.y + oauth.d * 0.2, oauth.z + oauth.h * 0.45];
parts.push(arrow(restFront, oauthBack, '#e8590c', true));

const labels = [
  { anchor: topCenter(blocks[0]), dx: -150, dy: -78, title: blocks[0].title, sub: blocks[0].sub, anchorSide: 'left' },
  { anchor: topCenter(blocks[1]), dx: -20, dy: -92, title: blocks[1].title, sub: blocks[1].sub, anchorSide: 'above' },
  { anchor: topCenter(blocks[2]), dx: 10, dy: -108, title: blocks[2].title, sub: blocks[2].sub, anchorSide: 'above' },
  { anchor: topCenter(blocks[3]), dx: 24, dy: -96, title: blocks[3].title, sub: blocks[3].sub, anchorSide: 'above' },
  { anchor: proj(db.cx, db.cy, db.z + db.h), dx: 168, dy: -8, title: db.title, sub: db.sub, anchorSide: 'right' },
  { anchor: topCenter(secret), dx: -20, dy: -78, title: secret.title, sub: secret.sub, anchorSide: 'above' },
  { anchor: proj(oauth.x + oauth.w * 0.72, oauth.y + oauth.d, oauth.z), dx: 8, dy: 46, title: oauth.title, sub: oauth.sub, anchorSide: 'below' },
];

function topCenter(item) {
  return proj(item.x + item.w / 2, item.y + item.d / 2, item.z + item.h);
}

const labelSvg = [];
for (const label of labels) {
  const lx = label.anchor[0] + label.dx;
  const ly = label.anchor[1] + label.dy;
  labelSvg.push(
    `<line x1="${fmt(label.anchor[0])}" y1="${fmt(label.anchor[1])}" x2="${fmt(lx)}" y2="${fmt(ly - 16)}" stroke="#868e96" stroke-width="1.2"/>`,
    `<circle cx="${fmt(label.anchor[0])}" cy="${fmt(label.anchor[1])}" r="2.4" fill="#868e96"/>`,
    `<text x="${fmt(lx)}" y="${fmt(ly)}" text-anchor="middle" font-family="Inter, Liberation Sans, sans-serif" fill="#1c2b33">`,
    `<tspan x="${fmt(lx)}" dy="-6" font-size="18" font-weight="700">${esc(label.title)}</tspan>`,
    `<tspan x="${fmt(lx)}" dy="20" font-size="13" font-weight="500" fill="#495057">${esc(label.sub)}</tspan>`,
    `</text>`,
  );
}

const note = proj(oauth.x + oauth.w + 1.55, oauth.y + 0.35, base + 0.04);
labelSvg.push(
  `<text x="${fmt(note[0])}" y="${fmt(note[1])}" text-anchor="start" font-family="Inter, Liberation Sans, sans-serif" font-size="13" font-weight="650" fill="#e8590c">`,
  `<tspan x="${fmt(note[0])}" dy="0">${esc('other Bearer tokens')}</tspan>`,
  `<tspan x="${fmt(note[0])}" dy="16">${esc('pass through')}</tspan>`,
  `</text>`,
);

const plate = proj(maxX - 2.4, maxY - 1.15, base);
labelSvg.push(
  `<text x="${fmt(plate[0])}" y="${fmt(plate[1])}" text-anchor="middle" font-family="Inter, Liberation Sans, sans-serif" font-size="20" font-weight="700" fill="#495057" letter-spacing="2">WordPress</text>`,
);

let minPX = Infinity;
let minPY = Infinity;
let maxPX = -Infinity;
let maxPY = -Infinity;
function consider(x, y) {
  minPX = Math.min(minPX, x);
  maxPX = Math.max(maxPX, x);
  minPY = Math.min(minPY, y);
  maxPY = Math.max(maxPY, y);
}
for (const item of [...blocks, secret, oauth]) {
  for (const dx of [0, item.w]) {
    for (const dy of [0, item.d]) {
      for (const dz of [0, item.h]) {
        const p = proj(item.x + dx, item.y + dy, item.z + dz);
        consider(p[0], p[1]);
      }
    }
  }
}
for (const corner of [
  proj(groundX0, groundY0, 0),
  proj(groundX1, groundY1, 0),
  proj(minX, minY, base),
  proj(maxX, maxY, 0),
]) {
  consider(corner[0], corner[1]);
}
for (const label of labels) {
  consider(label.anchor[0] + label.dx - 120, label.anchor[1] + label.dy - 28);
  consider(label.anchor[0] + label.dx + 120, label.anchor[1] + label.dy + 22);
}
consider(note[0] - 8, note[1] - 16);
consider(note[0] + 160, note[1] + 28);
consider(plate[0] - 90, plate[1] - 18);
consider(plate[0] + 90, plate[1] + 14);

const pad = 36;
const width = maxPX - minPX + pad * 2;
const height = maxPY - minPY + pad * 2;
const svg = `<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" width="${fmt(width)}" height="${fmt(height)}" viewBox="0 0 ${fmt(width)} ${fmt(height)}">
  <rect width="100%" height="100%" fill="#ffffff"/>
  <g transform="translate(${fmt(pad - minPX)} ${fmt(pad - minPY)})">
    ${parts.join('\n')}
    ${labelSvg.join('\n')}
  </g>
</svg>
`;

const out = join(dirname(fileURLToPath(import.meta.url)), 'architecture.svg');
writeFileSync(out, svg);
console.log(out, width.toFixed(0), height.toFixed(0));
