#!/usr/bin/env bash
# a release build never contains the database viewer. Refuses when the app's .env says APP_DEBUG=true: that is
# a debug build (NativeServiceProvider compiles the devserver plugin in, and the bundle keeps app/Local/Debug).
#   scripts/assert-release-safe.sh [path/to/.env]      (release.sh runs it first)
set -euo pipefail
ENV_FILE="${1:-$(cd "$(dirname "$0")/.." && pwd)/.env}"
[ -f "$ENV_FILE" ] || { echo "No $ENV_FILE." >&2; exit 1; }
DEBUG="$(sed -n 's/^APP_DEBUG=//p' "$ENV_FILE" | tail -n 1 | tr -d "\"' " | tr '[:upper:]' '[:lower:]')"
case "$DEBUG" in
  true|1|on|yes) echo "APP_DEBUG is true in $ENV_FILE: that is a debug build (it carries the database viewer). Set APP_DEBUG=false to release." >&2; exit 1 ;;
esac
echo "Release-safe: APP_DEBUG is off (no database viewer in this build)."
