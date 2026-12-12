#!/usr/bin/env bash
# Copy Prism.js into assets/vendor/prism/ so the plugin needs no third-party CDN.
# Needs network access to the npm registry. Run from anywhere; commit the result.
set -euo pipefail

VERSION="1.29.0"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DEST="$ROOT/assets/vendor/prism"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

( cd "$TMP" && npm pack "prismjs@${VERSION}" --silent && tar xzf "prismjs-${VERSION}.tgz" )
PKG="$TMP/package"

for f in prism.js plugins/autoloader/prism-autoloader.min.js themes/prism-tomorrow.min.css LICENSE; do
	[ -f "$PKG/$f" ] || { echo "Missing $f in prismjs@${VERSION}" >&2; exit 1; }
done

rm -rf "$DEST"
mkdir -p "$DEST/components"
cp "$PKG/prism.js" "$DEST/prism.js"
cp "$PKG/plugins/autoloader/prism-autoloader.min.js" "$DEST/prism-autoloader.min.js"
cp "$PKG/themes/prism-tomorrow.min.css" "$DEST/prism-tomorrow.min.css"
cp "$PKG"/components/prism-*.min.js "$DEST/components/"
cp "$PKG/LICENSE" "$DEST/LICENSE"

echo "Vendored prismjs@${VERSION} into assets/vendor/prism ($(ls "$DEST/components" | wc -l) language files)."
