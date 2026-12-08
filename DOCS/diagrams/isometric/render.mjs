import { writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const cos = Math.cos(Math.PI / 6);
const sin = Math.sin(Math.PI / 6);

const scale = 42;
function project(x, y, z) {
  return [(x - y) * cos * scale, ((x + y) * sin - z) * scale];
}

function path(points) {
  return points.map((p, i) => `${i === 0 ? 'M' : 'L'}${p[0].toFixed(1)} ${p[1].toFixed(1)}`).join(' ') + ' Z';
}

function box(x, y, z, w, d, h, top, left, right) {
  const p = (dx, dy, dz) => project(x + dx, y + dy, z + dz);
  const topFace = [p(0, 0, h), p(w, 0, h), p(w, d, h), p(0, d, h)];
  const leftFace = [p(0, d, 0), p(0, d, h), p(0, 0, h), p(0, 0, 0)];
  const rightFace = [p(w, 0, 0), p(w, 0, h), p(w, d, h), p(w, d, 0)];
  return [
    `<path d="${path(leftFace)}" fill="${left}" stroke="#1c2b33" stroke-width="1.2"/>`,
    `<path d="${path(rightFace)}" fill="${right}" stroke="#1c2b33" stroke-width="1.2"/>`,
    `<path d="${path(topFace)}" fill="${top}" stroke="#1c2b33" stroke-width="1.2"/>`,
  ].join('\n');
}

function corners(s) {
  const pts = [];
  for (const dx of [0, s.w]) {
    for (const dy of [0, s.d]) {
      for (const dz of [0, s.h]) {
        pts.push(project(s.x + dx, s.y + dy, s.z + dz));
      }
    }
  }
  return pts;
}

function labelUnder(s) {
  const pts = corners(s);
  const cx = pts.reduce((sum, p) => sum + p[0], 0) / pts.length;
  const bottom = Math.max(...pts.map((p) => p[1]));
  const lines = s.label;
  const tspans = lines
    .map((line, i) => `<tspan x="${cx.toFixed(1)}" dy="${i === 0 ? 0 : 18}">${line}</tspan>`)
    .join('');
  return `<text x="${cx.toFixed(1)}" y="${(bottom + 26).toFixed(1)}" text-anchor="middle" font-family="Arial, sans-serif" font-size="16" font-weight="600" fill="#1c2b33">${tspans}</text>`;
}

const shapes = [
  { x: 0, y: 0, z: 0, w: 3.2, d: 2.2, h: 1.6, top: '#d0ebff', left: '#a5d8ff', right: '#74c0fc', label: ['Browser and SPA'] },
  { x: 6.2, y: 0, z: 0.4, w: 3.2, d: 2.2, h: 1.8, top: '#d0ebff', left: '#a5d8ff', right: '#4dabf7', label: ['REST jwt/v1'] },
  { x: 12.4, y: 0, z: 0.8, w: 3.4, d: 2.2, h: 2.2, top: '#fff3bf', left: '#ffec99', right: '#ffd43b', label: ['JWT Auth Pro'] },
  { x: 18.8, y: 0, z: 1.2, w: 3.6, d: 2.2, h: 2.4, top: '#d3f9d8', left: '#b2f2bb', right: '#8ce99a', label: ['Prefixed toolkit'] },
  { x: 25.4, y: 0, z: 0.2, w: 3.2, d: 2.2, h: 1.4, top: '#f1f3f5', left: '#e9ecef', right: '#dee2e6', label: ['jwt_refresh_tokens'] },
  { x: 12.4, y: 5.4, z: 0, w: 3.4, d: 2.2, h: 1.5, top: '#ffe8cc', left: '#ffd8a8', right: '#ffc078', label: ['OAuth2 Auth Pro'] },
];

let minX = Infinity;
let minY = Infinity;
let maxX = -Infinity;
let maxY = -Infinity;
for (const s of shapes) {
  for (const dx of [0, s.w]) {
    for (const dy of [0, s.d]) {
      for (const dz of [0, s.h]) {
        const [px, py] = project(s.x + dx, s.y + dy, s.z + dz);
        minX = Math.min(minX, px);
        maxX = Math.max(maxX, px);
        minY = Math.min(minY, py - 8);
        maxY = Math.max(maxY, py + 28 + 18 * (s.label.length - 1));
      }
    }
  }
}

const pad = 36;
const width = maxX - minX + pad * 2;
const height = maxY - minY + pad * 2;
const body = shapes
  .map((s) => box(s.x, s.y, s.z, s.w, s.d, s.h, s.top, s.left, s.right) + labelUnder(s))
  .join('\n');

const svg = `<?xml version="1.0" encoding="UTF-8"?>
<svg xmlns="http://www.w3.org/2000/svg" width="${width.toFixed(0)}" height="${height.toFixed(0)}" viewBox="0 0 ${width.toFixed(1)} ${height.toFixed(1)}">
  <rect width="100%" height="100%" fill="#ffffff"/>
  <g transform="translate(${(pad - minX).toFixed(1)} ${(pad - minY).toFixed(1)})">
    ${body}
  </g>
</svg>
`;

const out = join(dirname(fileURLToPath(import.meta.url)), 'architecture.svg');
writeFileSync(out, svg);
console.log(out, width.toFixed(0), height.toFixed(0));
