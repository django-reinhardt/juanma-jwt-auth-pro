#!/bin/sh
# Regenerate D2 SVGs, the lifecycle GIF, and the isometric architecture.
# Requires d2 (https://d2lang.com), rsvg-convert, ffmpeg, and node.
set -eu

ROOT=$(CDPATH= cd -- "$(dirname "$0")/.." && pwd)
D2=${D2:-d2}
LAYOUT=${D2_LAYOUT:-elk}
SRC="$ROOT/DOCS/diagrams/d2"
OUT="$ROOT/DOCS/diagrams"

for name in architecture login-refresh bearer-passthrough session-revocation; do
  "$D2" --layout "$LAYOUT" --theme 0 --pad 48 "$SRC/$name.d2" "$OUT/$name.svg"
done

"$D2" --layout "$LAYOUT" --theme 0 --pad 48 --animate-interval 1800 \
  "$SRC/lifecycle.d2" "$OUT/lifecycle.svg"

frames=$(mktemp -d)
"$D2" --layout "$LAYOUT" --theme 0 --pad 48 "$SRC/lifecycle.d2" "$frames/board"
pngs=$(mktemp -d)
i=1
while [ -f "$frames/board/$i" ]; do
  rsvg-convert -w 800 "$frames/board/$i" -o "$pngs/$(printf '%02d' "$i").png"
  i=$((i + 1))
done
if [ "$i" -eq 1 ]; then
  echo "No lifecycle frames were rendered." >&2
  exit 1
fi
python3 - "$pngs" "$OUT/lifecycle.gif" << 'PY'
import sys
from pathlib import Path
from PIL import Image
folder = Path(sys.argv[1])
frames = [Image.open(path).convert("P", palette=Image.ADAPTIVE, colors=64) for path in sorted(folder.glob("*.png"))]
frames[0].save(sys.argv[2], save_all=True, append_images=frames[1:], duration=2000, loop=0, optimize=True)
print(f"GIF frames: {len(frames)}")
PY

node "$OUT/isometric/render.mjs"
rsvg-convert -w 1600 "$OUT/isometric/architecture.svg" -o "$OUT/isometric/architecture.png"

rm -rf "$frames" "$pngs"
echo "Diagrams written under $OUT"
