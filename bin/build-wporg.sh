#!/usr/bin/env bash
# Build a WordPress.org-ready zip: no GitHub updater, no Update URI header,
# Prism bundled locally. Output: intelligent-code-assistant-wporg.zip in the repo root.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

if [ ! -f assets/vendor/prism/prism.js ] || [ ! -f assets/vendor/prism/prism-autoloader.min.js ]; then
	echo "Prism is not vendored. Run bin/vendor-prism.sh first (the directory build must not load scripts from a CDN)." >&2
	exit 1
fi

npm ci
npm run build

STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
OUT="$STAGE/intelligent-code-assistant"
mkdir -p "$OUT"

# Keep src/ and package.json so reviewers can see the unminified source of build/.
tar --exclude=./node_modules --exclude=./.git --exclude=./.github --exclude=./bin \
    --exclude='./*.zip' --exclude=./.DS_Store -cf - . | tar -xf - -C "$OUT"

rm -f "$OUT/includes/github-updater.php"
# Portable in-place edit (works with both GNU sed on Linux and BSD sed on macOS).
sed -i.bak '/^ \* Update URI:/d' "$OUT/intelligent-code-assistant.php"
# Remove the CDN fallback; the directory build uses only the bundled Prism.
sed -i.bak '/ica-cdn-fallback:start/,/ica-cdn-fallback:end/d' "$OUT/intelligent-code-assistant.php"
rm -f "$OUT/intelligent-code-assistant.php.bak"

if grep -rqE "cdnjs\.cloudflare\.com|cdn\.jsdelivr\.net|api\.github\.com" "$OUT" --include=*.php --include=*.js --exclude-dir=node_modules --exclude-dir=vendor --exclude-dir=build; then
	echo "Found a CDN or GitHub URL in the package. Review before submitting:" >&2
	grep -rnE "cdnjs\.cloudflare\.com|cdn\.jsdelivr\.net|api\.github\.com" "$OUT" --include=*.php --include=*.js --exclude-dir=node_modules --exclude-dir=vendor --exclude-dir=build >&2 || true
	exit 1
fi

rm -f "$ROOT/intelligent-code-assistant-wporg.zip"
( cd "$STAGE" && zip -rq "$ROOT/intelligent-code-assistant-wporg.zip" intelligent-code-assistant )
echo "Built $ROOT/intelligent-code-assistant-wporg.zip"
