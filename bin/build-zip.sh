#!/usr/bin/env bash
#
# Builds the installable plugin ZIP: dist/ai-customer-experience.zip
#
# Usage: bin/build-zip.sh [expected-version] [git-ref]
#   expected-version  Optional. Fails unless the plugin header, AICXA_VERSION and the
#                     readme "Stable tag" all equal this version (e.g. 1.0.1).
#   git-ref           Optional. Commit or tag to package (default: HEAD).
#
# Only committed files are packaged ("git archive"); files marked export-ignore in
# .gitattributes (tests, build tools, workflows) are left out. The ZIP contains a
# single top-level folder "ai-customer-experience/" so WordPress installs it into
# wp-content/plugins/ai-customer-experience/ and recognises it as the same plugin.
set -euo pipefail

SLUG="ai-customer-experience"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
EXPECTED="${1:-}"
REF="${2:-HEAD}"
OUT_DIR="$ROOT/dist"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT

cd "$ROOT"
git rev-parse --verify --quiet "$REF^{commit}" >/dev/null || { echo "::error::Unknown git ref: $REF"; exit 1; }
if [ "$REF" = "HEAD" ] && [ -n "$(git status --porcelain --untracked-files=no -- . ':!dist')" ]; then
	echo "Warning: uncommitted changes are NOT included (the ZIP is built from $REF)." >&2
fi

git archive --format=tar --prefix="$SLUG/" "$REF" | tar -x -C "$STAGE"
PLUGIN="$STAGE/$SLUG"
MAIN="$PLUGIN/$SLUG.php"

# --- Required files -----------------------------------------------------------
for f in "$SLUG.php" uninstall.php readme.txt includes/class-plugin.php includes/class-updater.php \
	public/js/widget.js public/css/widget.css vendor/plugin-update-checker/plugin-update-checker.php; do
	[ -f "$PLUGIN/$f" ] || { echo "::error::Missing required file: $f"; exit 1; }
done
for f in .github tests bin .gitattributes; do
	[ ! -e "$PLUGIN/$f" ] || { echo "::error::Development file would be shipped: $f"; exit 1; }
done

# --- Version consistency ------------------------------------------------------
HEADER_VERSION="$(grep -m1 -E '^[[:space:]]*\*[[:space:]]*Version:' "$MAIN" | awk '{print $NF}')"
CONST_VERSION="$(grep -m1 -oE "define\( 'AICXA_VERSION', '[^']+'" "$MAIN" | sed -E "s/.*'([^']+)'$/\1/")"
STABLE_TAG="$(grep -m1 -E '^Stable tag:' "$PLUGIN/readme.txt" | awk '{print $NF}')"
echo "Plugin header: $HEADER_VERSION | AICXA_VERSION: $CONST_VERSION | readme Stable tag: $STABLE_TAG"
if [ "$HEADER_VERSION" != "$CONST_VERSION" ] || [ "$HEADER_VERSION" != "$STABLE_TAG" ]; then
	echo "::error::Version mismatch between plugin header, AICXA_VERSION and readme Stable tag."
	exit 1
fi
if [ -n "$EXPECTED" ] && [ "$EXPECTED" != "$HEADER_VERSION" ]; then
	echo "::error::Release version $EXPECTED does not match plugin version $HEADER_VERSION."
	exit 1
fi
if ! grep -q "^= $HEADER_VERSION =" "$PLUGIN/readme.txt"; then
	echo "::error::readme.txt has no changelog entry \"= $HEADER_VERSION =\"."
	exit 1
fi

# --- No secrets ---------------------------------------------------------------
if grep -rIlE '(ghp_[A-Za-z0-9]{36}|github_pat_[A-Za-z0-9_]{40,}|-----BEGIN [A-Z ]*PRIVATE KEY-----)' "$PLUGIN" >/dev/null; then
	echo "::error::Something that looks like a token or private key was found in the package."
	exit 1
fi

# --- PHP syntax (when PHP is available) ---------------------------------------
if command -v php >/dev/null 2>&1; then
	FAILED=0
	while IFS= read -r -d '' file; do
		php -l "$file" >/dev/null 2>&1 || { echo "::error::PHP syntax error in ${file#$STAGE/}"; FAILED=1; }
	done < <(find "$PLUGIN" -name '*.php' -not -path '*/vendor/*' -print0)
	[ "$FAILED" -eq 0 ] || exit 1
fi

# --- Package ------------------------------------------------------------------
mkdir -p "$OUT_DIR"
rm -f "$OUT_DIR/$SLUG.zip"
# File times = time of the last commit that changed packaged files (UTC; files
# marked export-ignore do not count). The ZIP is reproducible: a merge commit or a
# documentation-only commit gives the same ZIP. Every version has newer file times
# than the one before, so PHP OPcache (validate_timestamps) never keeps running old
# code after files are extracted with their stored times (FTP, cPanel, unzip).
if [ "$(git rev-parse --is-shallow-repository)" = "true" ]; then
	echo "Warning: shallow clone; file times may differ from a full-history build (use fetch-depth: 0)." >&2
fi
EXCLUDES=()
while read -r path attr; do
	[ "$attr" = "export-ignore" ] && EXCLUDES+=( ":(exclude)${path#/}" )
done < <(git show "$REF:.gitattributes" 2>/dev/null | grep -E '^[^#].*[[:space:]]export-ignore$' || true)
STAMP="$(TZ=UTC git log -1 --format=%cd --date=format-local:'%Y-%m-%d %H:%M:%S' "$REF" -- . "${EXCLUDES[@]}")"
# Fixed permissions (755 folders, 644 files), independent of the builder's umask.
( cd "$STAGE" && export TZ=UTC && find "$SLUG" -type d -exec chmod 755 {} + && find "$SLUG" -type f -exec chmod 644 {} + && find "$SLUG" -exec touch -h -d "$STAMP" {} + && find "$SLUG" | LC_ALL=C sort | zip -q -X -9 "$OUT_DIR/$SLUG.zip" -@ )

FILES="$(unzip -Z1 "$OUT_DIR/$SLUG.zip" | grep -vc '/$')"
TOP="$(unzip -Z1 "$OUT_DIR/$SLUG.zip" | cut -d/ -f1 | sort -u)"
[ "$TOP" = "$SLUG" ] || { echo "::error::Unexpected top-level folder(s) in ZIP: $TOP"; exit 1; }
SHA="$(sha256sum "$OUT_DIR/$SLUG.zip" | cut -d' ' -f1)"
echo "Built $OUT_DIR/$SLUG.zip — version $HEADER_VERSION, $FILES files, SHA-256 $SHA"
