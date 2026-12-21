#!/bin/sh
# Builds the OJS plugin package educativeGate-<version>.tar.gz from the
# current commit, ready for "Upload A New Plugin".
#   - the folder in the archive is educativeGate/ (OJS needs this name);
#   - tests, tools and GitHub files are left out;
#   - build.json records the commit, shown next to the version in the panel;
#   - every file is dated now, so OJS recompiles its cached templates.
# Usage: tools/build-package.sh [output directory]   (default: dist)
set -eu

ROOT=$(cd "$(dirname "$0")/.." && pwd)
OUT=${1:-"$ROOT/dist"}
VERSION=$(sed -n 's:.*<release>\([0-9.]*\)</release>.*:\1:p' "$ROOT/version.xml" | sed 's/\.0$//')
COMMIT=$(git -C "$ROOT" rev-parse HEAD)
DATE=$(git -C "$ROOT" log -1 --format=%cI)
WORK=$(mktemp -d)
trap 'rm -rf "$WORK"' EXIT

mkdir -p "$OUT"
git -C "$ROOT" archive --format=tar --prefix=educativeGate/ HEAD | tar -x -C "$WORK"
rm -rf "$WORK/educativeGate/tests" "$WORK/educativeGate/tools" "$WORK/educativeGate/.github" "$WORK/educativeGate/.gitignore"
printf '{"commit":"%s","date":"%s"}\n' "$COMMIT" "$DATE" > "$WORK/educativeGate/build.json"
find "$WORK/educativeGate" -exec touch {} +
tar -C "$WORK" -czf "$OUT/educativeGate-$VERSION.tar.gz" educativeGate
echo "$OUT/educativeGate-$VERSION.tar.gz"
