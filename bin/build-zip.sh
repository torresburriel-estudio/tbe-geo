#!/usr/bin/env bash
# Builds tbe-geo.zip with only the files WordPress needs.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="${1:-$ROOT/dist}"
TMP="$(mktemp -d)"
DEST="$TMP/tbe-geo"

mkdir -p "$DEST" "$OUT"
cp -r "$ROOT/tbe-geo.php" "$ROOT/uninstall.php" "$ROOT/readme.txt" "$ROOT/LICENSE" \
	"$ROOT/includes" "$ROOT/admin" "$ROOT/languages" "$DEST/"
rm -f "$OUT/tbe-geo.zip"
(cd "$TMP" && zip -qr -X "$OUT/tbe-geo.zip" tbe-geo)
rm -rf "$TMP"
echo "$OUT/tbe-geo.zip"
