#!/usr/bin/env bash
# Builds the phone app as a debug APK for one data mode and installs it fresh on an Android emulator, for the
# end-to-end tests on the emulator (tests/e2e/playwright.emulator.config.ts runs it):
#
#   scripts/emulator-build.sh connected|sync|phone http://localhost:8131/api
#
# - The API is reached through `adb reverse` on its port (inside the app 127.0.0.1 is the app's own server).
# - phone/.env is backed up, given the mode and the API, and restored afterwards, also on failure. A backup left by a
#   run that was killed stops the next run: put it back by hand (it is your .env), then run again.
# - The app is uninstalled first: a reinstall over the same version can keep serving the old bundle.
# - A symlink in vendor/ stops the build: NativePHP does not follow it, so the APK would lack that package.
# ANDROID_SERIAL picks the emulator (default: the first one adb lists).
# NATIVE_ARTISAN runs NativePHP's build command (default `php artisan`): NativePHP refuses Android where /proc/version
# says WSL, so there it names a wrapper that runs `php artisan` with that hidden (docs/guide/10-phone-app.md).
set -euo pipefail

MODE="${1:?connected, sync or phone}"
API_URL="${2:?the API the app talks to, e.g. http://localhost:8131/api}"
PHONE="$(cd "$(dirname "$0")/.." && pwd)"
APP_ID="$(sed -n 's/^NATIVEPHP_APP_ID=//p' "$PHONE/.env" | tail -n 1 | tr -d "\"'")"
BACKUP="${XDG_CACHE_HOME:-$HOME/.cache}/bootbox-emulator/env.backup"
die() { echo "$*" >&2; exit 1; }

case "$MODE" in connected|sync|phone) ;; *) die "The mode is connected, sync or phone (not '$MODE')." ;; esac
case "$API_URL" in http://localhost:*) ;; *) die "The API must be http://localhost:PORT/api (reached through adb reverse)." ;; esac
[ -n "$APP_ID" ] || die "NATIVEPHP_APP_ID is not set in phone/.env."
[ ! -e "$BACKUP" ] || die "A .env backup from an earlier run is at $BACKUP: compare it with phone/.env, put back what is yours, delete it, run again."
LINKS="$(find "$PHONE/vendor" -maxdepth 2 -type l)"
[ -z "$LINKS" ] || die "These vendor packages are symlinks, which the APK would not carry (use \"symlink\": false): $LINKS"

SERIAL="${ANDROID_SERIAL:-$(adb devices | awk '/^emulator-[0-9]+\tdevice$/ { print $1; exit }')}"
[ -n "$SERIAL" ] || die "No emulator is running (adb devices)."
PORT="${API_URL#http://localhost:}"; PORT="${PORT%%/*}"

mkdir -p "$(dirname "$BACKUP")"
cp "$PHONE/.env" "$BACKUP"
restore() { cp "$BACKUP" "$PHONE/.env" && rm -f "$BACKUP"; }
trap restore EXIT
sed -i -e "/^BOOTBOX_API_URL=/d" -e "/^APP_DATA_MODE=/d" "$PHONE/.env"
printf 'BOOTBOX_API_URL=%s\nAPP_DATA_MODE=%s\n' "$API_URL" "$MODE" >> "$PHONE/.env"

cd "$PHONE"
scripts/build-web.sh
adb -s "$SERIAL" uninstall "$APP_ID" >/dev/null 2>&1 || true
adb -s "$SERIAL" reverse "tcp:$PORT" "tcp:$PORT"
# Gradle and Kotlin end with the build: left on, as they are by default, they hold about 3 GB while the tests run
export GRADLE_OPTS="${GRADLE_OPTS:-} -Dorg.gradle.daemon=false"
read -ra NATIVE <<< "${NATIVE_ARTISAN:-php artisan}"
"${NATIVE[@]}" native:run android "$SERIAL" --build=debug --no-tty --no-interaction
echo "Installed $APP_ID ($MODE, $API_URL) on $SERIAL"
