#!/usr/bin/env bash
# Copies the Rose UI sources the bundle uses (CSS sources, icon SVGs, license) into themes/rose/vendor/rose-ui.
#
#     bin/update-rose-ui.sh [git-ref]     # default: main
#
# Then rebuild the theme stylesheets and the Rose UI icon templates (npm run build:css), run the tests and review the diff.
# The files are copied unmodified; UPSTREAM records the repository and the commit.
set -euo pipefail

REPO="${ROSE_UI_REPO:-https://github.com/Ivan08/rose-ui.git}"
REF="${1:-main}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DEST="$ROOT/themes/rose/vendor/rose-ui"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT

git clone --quiet --filter=blob:none --no-checkout "$REPO" "$WORK/rose-ui"
git -C "$WORK/rose-ui" checkout --quiet "$REF"
SHA="$(git -C "$WORK/rose-ui" rev-parse HEAD)"
DATE="$(git -C "$WORK/rose-ui" log -1 --format=%cs)"
VERSION="$(node -p "require('$WORK/rose-ui/packages/css/package.json').version")"

rm -rf "$DEST"
mkdir -p "$DEST/css" "$DEST/icons"
cp -R "$WORK/rose-ui/packages/css/src" "$DEST/css/src"
cp -R "$WORK/rose-ui/packages/icons/svg" "$DEST/icons/svg"
cp "$WORK/rose-ui/LICENSE" "$DEST/LICENSE"
cat > "$DEST/UPSTREAM" <<META
repository: $REPO
commit: $SHA
date: $DATE
version: $VERSION
copied: packages/css/src -> css/src, packages/icons/svg -> icons/svg, LICENSE
META

echo "Rose UI $VERSION ($SHA, $DATE) copied to ${DEST#$ROOT/}"
