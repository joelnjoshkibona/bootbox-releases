#!/usr/bin/env bash
# Builds the Bootbox phone interface (ui) into public/spa, where the app's server serves it:
#   - VITE_API_URL = BOOTBOX_API_URL (from the environment, else phone/.env, else production): the app talks to it;
#   - VITE_APP=1: the app build (always keeps you signed in); VITE_APP_VERSION = NATIVEPHP_APP_VERSION (phone/.env);
#   - VITE_UPDATE_SOURCE = feed when APP_UPDATE_FEED is set or APP_DATA_MODE is phone (the download page), else server;
#   - VITE_LOCATION_TRAIL = 1 when APP_LOCATION_TRAIL=true (it needs the location plugin in composer.product.json);
#   - VITE_ERROR_REPORTS = APP_ERROR_REPORTS (manual, ask, automatic) and VITE_ERROR_REPORT_URL = APP_ERROR_REPORT_URL;
#   - VITE_DEEPLINK_SCHEME and VITE_DEEPLINK_HOST = NATIVEPHP_DEEPLINK_SCHEME and _HOST: what a link the app makes opens with (linkTo);
#   - SOURCE_MAPS=<folder> (release.sh sets it) keeps the build's source maps there, never in the app (npm run trace);
#   - the build lands in public/spa (index.html and assets/); routes/web.php returns its index.html for every path.
# The name is kept from when the app showed the website. Run it before `php artisan native:run` or a release build.
set -euo pipefail

PHONE="$(cd "$(dirname "$0")/.." && pwd)"
SPA="$PHONE/ui"

if [ -z "${BOOTBOX_API_URL:-}" ] && [ -f "$PHONE/.env" ]; then
  BOOTBOX_API_URL="$(sed -n 's/^BOOTBOX_API_URL=//p' "$PHONE/.env" | tail -n 1 | tr -d "\"'")"
fi
BOOTBOX_API_URL="${BOOTBOX_API_URL:-https://api.example.com/api}"
# the app compares this with GET /app/version; it must be the version native:run builds (NATIVEPHP_APP_VERSION).
APP_VERSION="$(sed -n 's/^NATIVEPHP_APP_VERSION=//p' "$PHONE/.env" 2>/dev/null | tail -n 1 | tr -d "\"'")"
[ -n "$APP_VERSION" ] || { echo "Set NATIVEPHP_APP_VERSION in phone/.env first." >&2; exit 1; }
case "$BOOTBOX_API_URL" in
  http://127.0.0.1*) echo "BOOTBOX_API_URL can't be 127.0.0.1: inside the app that is the app's own server. Use localhost with adb reverse." >&2; exit 1 ;;
esac

# the interface has its own packages (ui/package.json)
[ -d "$PHONE/ui/node_modules" ] || (cd "$PHONE/ui" && npm ci --no-audit --no-fund)
echo "Building the phone interface for app $APP_VERSION against $BOOTBOX_API_URL"
# the data mode (connected, phone, sync) and the app's name (what on-the-phone mode calls "this phone")
DATA_MODE="$(grep -E "^APP_DATA_MODE=" "$PHONE/.env" 2>/dev/null | cut -d= -f2 | tr -d "\"'" || true)"
APP_BUILD="$(sed -n 's/^NATIVEPHP_APP_VERSION_CODE=//p' "$PHONE/.env" 2>/dev/null | tail -n 1 | tr -d "\"'" | sed 's/[[:space:]]*#.*//')"
APP_NAME="$(sed -n 's/^APP_NAME=//p' "$PHONE/.env" 2>/dev/null | tail -n 1 | tr -d "\"'")"
# a debug build (APP_DEBUG=true) shows the database viewer in Profile; a release never does
APP_DEBUG_ON="$(sed -n 's/^APP_DEBUG=//p' "$PHONE/.env" 2>/dev/null | tail -n 1 | tr -d "\"' " | tr '[:upper:]' '[:lower:]')"
[ "$APP_DEBUG_ON" = "true" ] && VITE_DEBUG=1 || VITE_DEBUG=0
# where updates come from
UPDATE_FEED="$(sed -n 's/^APP_UPDATE_FEED=//p' "$PHONE/.env" 2>/dev/null | tail -n 1 | tr -d "\"' ")"
if [ -n "$UPDATE_FEED" ] || [ "${DATA_MODE:-connected}" = phone ]; then UPDATE_SOURCE=feed; else UPDATE_SOURCE=server; fi
echo "Updates come from: $UPDATE_SOURCE"
# the location trail, only when the app switches it on (and has the location plugin)
LOCATION_TRAIL="$(sed -n 's/^APP_LOCATION_TRAIL=//p' "$PHONE/.env" 2>/dev/null | tail -n 1 | tr -d "\"' " | tr '[:upper:]' '[:lower:]')"
if [ "$LOCATION_TRAIL" = "true" ]; then
  VITE_LOCATION_TRAIL=1
  grep -qs '"blutrixx/nativephp-geo-location"' "$PHONE/composer.json" "$PHONE/composer.product.json" || { echo "APP_LOCATION_TRAIL=true needs the location plugin in composer.product.json: new_product.py --add-plugin product.json geo-location (see docs/guide/10-phone-app.md)." >&2; exit 1; }
  echo "Location trail: on"
else
  VITE_LOCATION_TRAIL=0
fi
# how errors are reported (docs/guide/10-phone-app.md): manual unless the product chose otherwise
env_word() { sed -n "s/^$1=//p" "$PHONE/.env" 2>/dev/null | tail -n 1 | tr -d "\"' "; }
ERROR_REPORTS="$(env_word APP_ERROR_REPORTS)"; ERROR_REPORTS="${ERROR_REPORTS:-manual}"
ERROR_REPORT_URL="$(env_word APP_ERROR_REPORT_URL)"
case "$ERROR_REPORTS" in manual|ask|automatic) ;; *) echo "APP_ERROR_REPORTS is manual, ask or automatic (is '$ERROR_REPORTS')." >&2; exit 1 ;; esac
case "$ERROR_REPORT_URL" in ''|https://*|http://localhost*) ;; *) echo "APP_ERROR_REPORT_URL must be https (is $ERROR_REPORT_URL)." >&2; exit 1 ;; esac
[ "$ERROR_REPORTS" = manual ] || [ -n "$ERROR_REPORT_URL" ] || [ "${DATA_MODE:-connected}" != phone ] || { echo "APP_ERROR_REPORTS=$ERROR_REPORTS needs APP_ERROR_REPORT_URL: this app's data stays on the phone, so it has no server to send reports to." >&2; exit 1; }
echo "Error reports: $ERROR_REPORTS"
# the links the app makes (linkTo) open the app: its verified host, else its scheme
DEEPLINK_SCHEME="$(env_word NATIVEPHP_DEEPLINK_SCHEME)"
DEEPLINK_HOST="$(env_word NATIVEPHP_DEEPLINK_HOST)"
(cd "$SPA" && npx vue-tsc --noEmit && VITE_API_URL="$BOOTBOX_API_URL" VITE_APP=1 VITE_APP_VERSION="$APP_VERSION" VITE_APP_BUILD="$APP_BUILD" VITE_DATA_MODE="${DATA_MODE:-connected}" VITE_APP_NAME="${APP_NAME:-Bootbox}" VITE_DEBUG="$VITE_DEBUG" VITE_UPDATE_SOURCE="$UPDATE_SOURCE" VITE_LOCATION_TRAIL="$VITE_LOCATION_TRAIL" VITE_ERROR_REPORTS="$ERROR_REPORTS" VITE_ERROR_REPORT_URL="$ERROR_REPORT_URL" VITE_DEEPLINK_SCHEME="$DEEPLINK_SCHEME" VITE_DEEPLINK_HOST="$DEEPLINK_HOST" npx vite build)

grep -q "$BOOTBOX_API_URL" "$PHONE/public/spa/assets/app.js" || { echo "The build doesn't carry $BOOTBOX_API_URL: stopping." >&2; exit 1; }
[ -f "$PHONE/public/spa/index.html" ] || { echo "The build has no index.html: stopping." >&2; exit 1; }
# the maps hold the app's source: out of the app, into the folder asked for
if [ -n "${SOURCE_MAPS:-}" ]; then
  rm -rf "$SOURCE_MAPS" && mkdir -p "$SOURCE_MAPS"
  find "$PHONE/public/spa" -name '*.map' -exec mv {} "$SOURCE_MAPS/" \;
  echo "Source maps: $SOURCE_MAPS"
fi
if find "$PHONE/public/spa" -name '*.map' | grep -q .; then echo "A source map is still in public/spa: stopping." >&2; exit 1; fi
rm -rf "$PHONE/public/assets" "$PHONE/ui/dist" 2>/dev/null || true
echo "Built: public/spa ($(du -sh "$PHONE/public/spa" | cut -f1))"
