#!/usr/bin/env bash
# Builds a copy of the Go54 hosting layout for end-to-end tests:
#   TARGET/public_html          what the deploy uploads to public_html (same excludes as the workflow)
#   TARGET/trillionjoy_app      the server/ folder (with vendor/)
#   TARGET/trillionjoy_private  config.php written from TJ_E2E_* variables (test values only)
set -euo pipefail
TARGET="$1"
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
rm -rf "$TARGET"
mkdir -p "$TARGET/public_html" "$TARGET/trillionjoy_app" "$TARGET/trillionjoy_private/logs"
cd "$ROOT"
tar --exclude='./.git' --exclude='./.github' --exclude='./server' --exclude='./tests' --exclude='./db' --exclude='./docs' \
    --exclude='./DEPLOY.md' --exclude='./make-pages.py' --exclude='./README.md' --exclude='./.gitignore' -cf - . | tar -xf - -C "$TARGET/public_html"
cp -a server/. "$TARGET/trillionjoy_app/"
php tests/support/write-config.php > "$TARGET/trillionjoy_private/config.php"
chmod 600 "$TARGET/trillionjoy_private/config.php"
echo "layout ready in $TARGET"
