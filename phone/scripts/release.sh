#!/usr/bin/env bash
# Builds, signs and publishes a Bootbox app release.
#
#   scripts/release.sh "What changed" ["FIXED: what was fixed" ...] [--mandatory] [--build-only]
#   scripts/release.sh --bundle "What changed" [...]     a bundle update for the APK last released
#   scripts/release.sh --bundle-rollback                  phones on a bundle go back to that APK's own files
#
# 1. The version is phone/.env's NATIVEPHP_APP_VERSION / _CODE: bump both first (a used version is refused).
# 2. Builds the web for the app against production (build-web.sh; BOOTBOX_API_URL overrides it).
# 3. Packages and signs it (php artisan native:package android) with the release key, whose settings live OUTSIDE the
#    repo and the app (NativePHP zips the whole app into the APK): $BOOTBOX_SIGNING, else ~/.bootbox-keys/signing.env with
#    ANDROID_KEYSTORE_FILE, ANDROID_KEYSTORE_PASSWORD, ANDROID_KEY_ALIAS, ANDROID_KEY_PASSWORD. Every update must be
#    signed with this same key, or phones refuse it: keep a copy of the folder somewhere safe.
# 4. Copies the APK to the server named in the phone app's .env.release (SERVER, SITE_DIR; DEPLOY_TARGET=staging reads
#    .env.release.staging, as the API's deploy does with its own settings) and publishes it there with
#    `php artisan phone:publish` (each note one line; TYPE: text, TYPE one of NEW, IMPROVED, FIXED, SECURITY, ISSUE).
#    --mandatory: older versions stop working (the app shows only "Update Bootbox to keep going").
#    It builds as a release, like the feed's (b below): APP_ENV=production and APP_DEBUG=false in the bundled .env.
# The signed APK is kept in phone/dist/ (git-ignored).
#
# Updates from a static page, when APP_UPDATE_FEED is set in phone/.env (an app with no server of its own, or one published on a download page):
# step 4 publishes to the public download repo instead (APP_DOWNLOAD_REPO, e.g. owner/bootbox-download, GitHub Pages on):
#   a. refuses a version code that is not newer than the one published;
#   b. builds as a release: APP_ENV=production and APP_DEBUG=false in the .env bundled into the APK (restored afterwards),
#      so debug-only screens are not in it and the feed must be https;
#   c. creates the GitHub Release v<version> with bootbox-<version>.apk;
#   d. writes latest.json (the first note without a TYPE: prefix is the one-line summary, the others are the changes;
#      --mandatory makes this release the minimum), regenerates the page (make-download-page.mjs), commits and pushes;
#   e. waits until the published page serves the new latest.json.
# It needs `gh` signed in with push rights to that repo. The repo holds no source and no keys.
#
# Bundle updates: every APK release records what it published in phone/release-shell.json (version, code, the
# native fingerprint from scripts/shell-fingerprint.sh, bundle 0); commit it. --bundle ships only the app's Laravel files
# (screens and PHP) to phones on that APK: it is refused when the native side changed since (release an APK then), builds
# with that APK's version and code (NativePHP keeps a bundle only while its .version is the APK's), takes the
# laravel_bundle.zip NativePHP packed, checks its .version, adds bundle.json { code, bundle, version, notes }, and
# publishes it: on the download page as the GitHub Release v<version>-bundle<n> with `bundle` in latest.json, or on the
# server with `php artisan phone:publish-bundle`. The bundle number goes up by one; no version to raise. The APK of that
# build is not kept. --bundle-rollback withdraws the newest bundle.
set -euo pipefail

PHONE="$(cd "$(dirname "$0")/.." && pwd)"
die() { echo "$*" >&2; exit 1; }
# the server's settings: the phone app's own .env.release, or .env.release.<target> with DEPLOY_TARGET (copy
# .env.release.example); the API's deploy keeps its own
DEPLOY_FILE="$PHONE/.env.release${DEPLOY_TARGET:+.$DEPLOY_TARGET}"

NOTES=()
MANDATORY=""
BUILD_ONLY=0
BUNDLE_MODE=""
for arg in "$@"; do
  case "$arg" in
    --mandatory) MANDATORY="--mandatory" ;;
    --build-only) BUILD_ONLY=1 ;;
    --bundle) BUNDLE_MODE=bundle ;;
    --bundle-rollback) BUNDLE_MODE=rollback ;;
    *) NOTES+=("$arg") ;;
  esac
done
[ "${#NOTES[@]}" -gt 0 ] || [ "$BUILD_ONLY" = 1 ] || [ "$BUNDLE_MODE" = rollback ] || die 'Say what changed: scripts/release.sh "What changed" [--mandatory]'
[ -z "$BUNDLE_MODE" ] || { [ -z "$MANDATORY" ] && [ "$BUILD_ONLY" = 0 ]; } || die "--bundle and --bundle-rollback take neither --mandatory nor --build-only."
SHELL_FILE="$PHONE/release-shell.json"
shell_of() { python3 -c 'import json,sys; print(json.load(open(sys.argv[1])).get(sys.argv[2], ""))' "$SHELL_FILE" "$1"; }
# what this APK release published, for the bundles built on it (written once it is published)
record_shell() {
  python3 - "$SHELL_FILE" "$VERSION" "$CODE" "$("$PHONE/scripts/shell-fingerprint.sh")" "${1:-0}" <<'PY'
import json, sys
out, version, code, fingerprint, bundle = sys.argv[1:]
json.dump({"version": version, "code": int(code), "fingerprint": fingerprint, "bundle": int(bundle)}, open(out, "w"), indent=2); open(out, "a").write("\n")
PY
}

# never release a debug build (it would carry the database viewer)
"$PHONE/scripts/assert-release-safe.sh" "$PHONE/.env"

env_of() { sed -n "s/^$1=//p" "$PHONE/.env" | tail -n 1 | tr -d "\"'" | sed 's/[[:space:]]*#.*//'; }
VERSION="$(env_of NATIVEPHP_APP_VERSION)"
CODE="$(env_of NATIVEPHP_APP_VERSION_CODE)"
[[ "$VERSION" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || die "NATIVEPHP_APP_VERSION in phone/.env must be X.Y.Z (is '$VERSION')."
[[ "$CODE" =~ ^[0-9]+$ ]] || die "NATIVEPHP_APP_VERSION_CODE in phone/.env must be a number (is '$CODE')."

SIGNING="${BOOTBOX_SIGNING:-$HOME/.bootbox-keys/signing.env}"
[ -f "$SIGNING" ] || die "No signing settings at $SIGNING (see phone/README.md, Release)."
set -a
# shellcheck disable=SC1090
. "$SIGNING"
set +a
for v in ANDROID_KEYSTORE_FILE ANDROID_KEYSTORE_PASSWORD ANDROID_KEY_ALIAS ANDROID_KEY_PASSWORD; do
  [ -n "${!v:-}" ] || die "$v is missing from $SIGNING."
done
[ -f "$ANDROID_KEYSTORE_FILE" ] || die "No keystore at $ANDROID_KEYSTORE_FILE."

# the app's .env copy while a build changes it: outside the app, which NativePHP zips whole into the APK (in a phone-only
# product the app is the repository, so not beside it either)
mkdir -p "$HOME/.cache/bootbox-release"
ENV_BACKUP="$HOME/.cache/bootbox-release/$(printf '%s' "$PHONE" | md5sum | cut -c1-12).env"
# Set before anything is changed: a run stopped at any point (an error, Ctrl-C, a kill) puts phone/.env back.
cleanup() {
  rm -rf "${OUT:-}" "${QUIET:-}" "${PAGE_DIR:-}"
  [ -f "$ENV_BACKUP" ] && mv "$ENV_BACKUP" "$PHONE/.env"
  return 0
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

# a bundle is built for the APK last released here, while the native side is unchanged
if [ -n "$BUNDLE_MODE" ]; then
  [ -f "$SHELL_FILE" ] || die "No APK with bundle updates has been released yet ($SHELL_FILE): release an APK first."
  SHELL_FINGERPRINT="$(shell_of fingerprint)"
  NOW_FINGERPRINT="$("$PHONE/scripts/shell-fingerprint.sh")"
  [ "$BUNDLE_MODE" = rollback ] || [ "$NOW_FINGERPRINT" = "$SHELL_FINGERPRINT" ] \
    || die "The native side changed since $(shell_of version) ($(shell_of code)) was released (fingerprint $SHELL_FINGERPRINT, now $NOW_FINGERPRINT; scripts/shell-fingerprint.sh --list): release an APK instead."
  VERSION="$(shell_of version)"; CODE="$(shell_of code)"; BUNDLE_NO="$(shell_of bundle)"; N=$((BUNDLE_NO + 1))
  cp "$PHONE/.env" "$ENV_BACKUP"
  sed -i "s/^NATIVEPHP_APP_VERSION=.*/NATIVEPHP_APP_VERSION=$VERSION/; s/^NATIVEPHP_APP_VERSION_CODE=.*/NATIVEPHP_APP_VERSION_CODE=$CODE/" "$PHONE/.env"
fi

FEED="$(env_of APP_UPDATE_FEED)"
DOWNLOAD_REPO="$(env_of APP_DOWNLOAD_REPO)"
APP_ID="$(env_of NATIVEPHP_APP_ID)"
if [ -n "$FEED" ]; then
  case "$FEED" in https://*) ;; *) die "APP_UPDATE_FEED must be https for a release (is $FEED)." ;; esac
  [ -n "$DOWNLOAD_REPO" ] || die "Set APP_DOWNLOAD_REPO (owner/repo of the download page) in phone/.env."
  command -v gh >/dev/null || die "The GitHub CLI (gh) is needed to publish to $DOWNLOAD_REPO."
  PAGE_DIR="$(mktemp -d)"
  gh repo clone "$DOWNLOAD_REPO" "$PAGE_DIR" -- -q || die "Could not clone $DOWNLOAD_REPO."
  if [ -f "$PAGE_DIR/latest.json" ]; then
    PUBLISHED="$(python3 -c 'import json,sys; print(json.load(open(sys.argv[1])).get("versionCode",0))' "$PAGE_DIR/latest.json")"
    [ -n "$BUNDLE_MODE" ] || [ "$CODE" -gt "$PUBLISHED" ] || die "Version code $CODE is not newer than the published $PUBLISHED: bump NATIVEPHP_APP_VERSION_CODE."
    [ -z "$BUNDLE_MODE" ] || [ "$CODE" = "$PUBLISHED" ] || die "The download page offers version code $PUBLISHED, not $CODE ($SHELL_FILE): a bundle is for the APK on offer."
  fi
  # b: a release build, whatever this checkout's .env says; the original comes back on exit
  [ -f "$ENV_BACKUP" ] || cp "$PHONE/.env" "$ENV_BACKUP"
  sed -i 's/^APP_ENV=.*/APP_ENV=production/; s/^APP_DEBUG=.*/APP_DEBUG=false/' "$PHONE/.env"
elif [ "$BUILD_ONLY" = 0 ]; then
  [ -f "$DEPLOY_FILE" ] || die "No $(basename "$DEPLOY_FILE") in the phone app (copy .env.release.example: SERVER, SITE_DIR, API_URL; DEPLOY_TARGET=<name> reads .env.release.<name>); a phone-only product publishes through APP_UPDATE_FEED instead."
  SERVER="$(sed -n 's/^SERVER=//p' "$DEPLOY_FILE" | tail -n 1 | tr -d "\"'")"
  SITE_DIR="$(sed -n 's/^SITE_DIR=//p' "$DEPLOY_FILE" | tail -n 1 | tr -d "\"'")"
  [ -n "$SERVER" ] && [ -n "$SITE_DIR" ] || die "$(basename "$DEPLOY_FILE") needs SERVER and SITE_DIR."
  echo "Publishing to $SERVER ($(basename "$DEPLOY_FILE"))"
  # a release build, whatever this checkout's .env says (debug screens out); the original comes back on exit
  [ -f "$ENV_BACKUP" ] || cp "$PHONE/.env" "$ENV_BACKUP"
  sed -i 's/^APP_ENV=.*/APP_ENV=production/; s/^APP_DEBUG=.*/APP_DEBUG=false/' "$PHONE/.env"
fi

# The API the app talks to: BOOTBOX_API_URL, else API_URL in the .env.release above (https://your-site/api), else a placeholder.
# (no .env.release is fine when BOOTBOX_API_URL is given: under pipefail a missing file would end the script silently)
DEPLOY_API="$( { sed -n 's/^API_URL=//p' "$DEPLOY_FILE" 2>/dev/null || true; } | tail -n 1 | tr -d "\"'")"
export BOOTBOX_API_URL="${BOOTBOX_API_URL:-${DEPLOY_API:-https://api.example.com/api}}"
SITE_URL="${BOOTBOX_API_URL%/api}"
if [ "$(env_of APP_DATA_MODE)" != phone ]; then
  case "$BOOTBOX_API_URL" in https://*) ;; *) [ "$BUILD_ONLY" = 1 ] || die "A published release talks to an https API (BOOTBOX_API_URL is $BOOTBOX_API_URL)." ;; esac
fi

# withdraw the newest bundle; nothing is built
if [ "$BUNDLE_MODE" = rollback ]; then
  if [ -n "$FEED" ]; then
    python3 - "$PAGE_DIR/latest.json" "$CODE" <<'PY'
import json, sys
out, code = sys.argv[1:]
feed = json.load(open(out)); feed["bundle"] = {"forCode": int(code), "number": 0, "rollback": True}
json.dump(feed, open(out, "w"), indent=2); open(out, "a").write("\n")
PY
    (cd "$PAGE_DIR" && git add -A && git commit -qm "Bootbox $VERSION: bundles withdrawn" && git push -q)
    echo "Withdrawn on the download page: phones on a bundle of $VERSION ($CODE) go back to its own files at their next restart."
  else
    ssh "$SERVER" "cd $(printf '%q' "$SITE_DIR/system") && sudo -u \"\$(stat -c %U .)\" php artisan phone:publish-bundle $CODE --rollback"
  fi
  exit 0
fi

if [ "$BUNDLE_MODE" = bundle ]; then
  echo "Releasing bundle $N for Bootbox $VERSION ($CODE)"
elif [ -n "$FEED" ]; then
  echo "Releasing Bootbox $VERSION ($CODE) to $DOWNLOAD_REPO (feed $FEED)"
else
  echo "Releasing Bootbox $VERSION ($CODE) against $BOOTBOX_API_URL"
fi
# The phone's own PHP (the background gateway, the update check) reads BOOTBOX_API_URL from the .env bundled into the
# APK, not from the web build: write the same address there too (phone/.env comes back on exit), or a release built from
# a checkout pointed at another server would talk to that server.
[ -f "$ENV_BACKUP" ] || cp "$PHONE/.env" "$ENV_BACKUP"
if grep -q '^BOOTBOX_API_URL=' "$PHONE/.env"; then
  sed -i "s#^BOOTBOX_API_URL=.*#BOOTBOX_API_URL=$BOOTBOX_API_URL#" "$PHONE/.env"
else
  printf '\nBOOTBOX_API_URL=%s\n' "$BOOTBOX_API_URL" >> "$PHONE/.env"
fi
# the release's source maps stay on this machine, one folder per version, build and bundle: npm run trace reads them
# a release also stops when a package in it has no license text (ui/build/licenses.ts)
RELEASE_BUILD=1 SOURCE_MAPS="${BOOTBOX_SOURCE_MAPS:-$HOME/.bootbox-source-maps}/$(env_of NATIVEPHP_APP_ID)/$VERSION-$CODE${N:+-bundle$N}" "$PHONE/scripts/build-web.sh"

OUT="$(mktemp -d)"
# native:package opens the output folder with xdg-open when it is done; a new file-manager window would block this script.
QUIET="$(mktemp -d)"
printf '#!/bin/sh\nexit 0\n' > "$QUIET/xdg-open"
chmod +x "$QUIET/xdg-open"
export PATH="$QUIET:$PATH"
# native:package runs Gradle on a terminal (TTY); without one (a script, CI), `script` lends it a pseudo-terminal.
read -ra NATIVE <<< "${NATIVE_ARTISAN:-php artisan}"  # NativePHP's build command (a wrapper under WSL: emulator-build.sh)
PACKAGE=("${NATIVE[@]}" native:package android --build-type=release "--output=$OUT" --no-interaction)
if [ -t 0 ] && [ -t 1 ]; then
  (cd "$PHONE" && "${PACKAGE[@]}")
else
  (cd "$PHONE" && script -qefc "$(printf '%q ' "${PACKAGE[@]}")" /dev/null)
fi
APK="$(find "$OUT" -name '*.apk' | head -n 1)"
[ -n "$APK" ] || die "native:package left no APK in $OUT."

mkdir -p "$PHONE/dist"

if [ "$BUNDLE_MODE" = bundle ]; then
  # The app's Laravel files as NativePHP packed them for this build (the APK itself is not kept or published).
  BAKED="$PHONE/nativephp/android/app/src/main/assets/laravel_bundle.zip"
  [ -f "$BAKED" ] || die "native:package left no $BAKED."
  ZIP="$PHONE/dist/bootbox-$VERSION-bundle$N.zip"
  python3 - "$BAKED" "$ZIP" "$VERSION" "$CODE" "$N" "${NOTES[@]}" <<'PY' || die "The bundle is not for $VERSION ($CODE)."
import json, shutil, sys, zipfile
baked, out, version, code, n, *notes = sys.argv[1:]
with zipfile.ZipFile(baked) as z:
    have = z.read(".version").decode().strip()
if have != f"{version}b{code}":
    sys.exit(f".version in the bundle is {have}, not {version}b{code}: NativePHP would put the APK's own files back")
shutil.copyfile(baked, out)
with zipfile.ZipFile(out, "a", zipfile.ZIP_DEFLATED) as z:
    z.writestr("bundle.json", json.dumps({"code": int(code), "bundle": int(n), "version": version, "notes": [x for x in notes if x.strip()]}))
PY
  SHA="$(sha256sum "$ZIP" | cut -d' ' -f1)"
  SIZE="$(stat -c %s "$ZIP")"
  echo "Bundle: $ZIP ($(du -h "$ZIP" | cut -f1), sha256 ${SHA:0:16}…)"
  if [ -n "$FEED" ]; then
    TAG="v$VERSION-bundle$N"
    gh release create "$TAG" "$ZIP" --repo "$DOWNLOAD_REPO" --title "Bootbox $VERSION, update $N" --notes "$(printf '%s\n' "${NOTES[@]}")" >/dev/null
    ZIP_URL="https://github.com/$DOWNLOAD_REPO/releases/download/$TAG/$(basename "$ZIP")"
    python3 - "$PAGE_DIR/latest.json" "$CODE" "$N" "$ZIP_URL" "$SHA" "$SIZE" "${NOTES[@]}" <<'PY'
import datetime, json, sys
out, code, n, url, sha, size, *notes = sys.argv[1:]
feed = json.load(open(out))
feed["bundle"] = {"forCode": int(code), "number": int(n), "url": url, "sha256": sha, "size": int(size), "date": datetime.date.today().isoformat(), "notes": [x for x in notes if x.strip()]}
json.dump(feed, open(out, "w"), indent=2); open(out, "a").write("\n")
PY
    (cd "$PAGE_DIR" && git add -A && git commit -qm "Bootbox $VERSION, update $N" && git push -q)
    echo "Waiting for the page to serve update $N…"
    for _ in $(seq 1 40); do
      LIVE="$(curl -sf "$FEED?t=$(date +%s)" | python3 -c 'import json,sys; print((json.load(sys.stdin).get("bundle") or {}).get("number",0))' 2>/dev/null || echo 0)"
      if [ "$LIVE" = "$N" ]; then VERSION="$VERSION" CODE="$CODE" record_shell "$N"; echo "Published update $N of $VERSION: ${FEED%/*}/ (commit $SHELL_FILE)"; exit 0; fi
      sleep 15
    done
    die "Pushed, but $FEED does not serve update $N yet: check the repo's Pages settings."
  fi
  REMOTE="/tmp/bootbox-$VERSION-bundle$N-$$.zip"
  scp -q "$ZIP" "$SERVER:$REMOTE"
  NOTE_ARGS=""
  for n in "${NOTES[@]}"; do NOTE_ARGS+=" --note=$(printf '%q' "$n")"; done
  ssh "$SERVER" "cd $(printf '%q' "$SITE_DIR/system") && chmod 644 $REMOTE && sudo -u \"\$(stat -c %U .)\" php artisan phone:publish-bundle $CODE $REMOTE$NOTE_ARGS; status=\$?; rm -f $REMOTE; exit \$status"
  curl -sf -o /dev/null -r 0-0 "$BOOTBOX_API_URL/mobile/ota/download/$VERSION" || die "Published, but the bundle's download doesn't answer: check the media folder's owner on the server."
  record_shell "$N"
  echo "Published update $N of $VERSION (commit $SHELL_FILE)."
  exit 0
fi

KEPT="$PHONE/dist/bootbox-$VERSION.apk"
cp "$APK" "$KEPT"
echo "Signed: $KEPT ($(du -h "$KEPT" | cut -f1), sha256 $(sha256sum "$KEPT" | cut -c1-16)…)"
[ "$BUILD_ONLY" = 0 ] || exit 0

if [ -n "$FEED" ]; then
  SHA="$(sha256sum "$KEPT" | cut -d' ' -f1)"
  SIZE="$(stat -c %s "$KEPT")"
  TAG="v$VERSION"
  NOTES_TEXT="$(printf '%s\n' "${NOTES[@]}")"
  gh release create "$TAG" "$KEPT" --repo "$DOWNLOAD_REPO" --title "Bootbox $VERSION" --notes "$NOTES_TEXT" >/dev/null
  APK_URL="https://github.com/$DOWNLOAD_REPO/releases/download/$TAG/$(basename "$KEPT")"
  python3 - "$PAGE_DIR/latest.json" "$APP_ID" "$CODE" "$VERSION" "$APK_URL" "$SHA" "$SIZE" "${MANDATORY:+1}" "${NOTES[@]}" <<'PY'
import json, os, re, sys, datetime
out, app, code, name, apk, sha, size, mandatory, *notes = sys.argv[1:]
old = json.load(open(out)) if os.path.exists(out) else {}
summary, changes = None, []
for n in notes:
    m = re.match(r'^(NEW|IMPROVED|FIXED|SECURITY|ISSUE):\s*(.+)$', n)
    if m: changes.append({'type': m.group(1), 'text': m.group(2)})
    elif summary is None: summary = n
feed = {'app': app, 'versionCode': int(code), 'versionName': name, 'minimumCode': int(code) if mandatory else int(old.get('minimumCode', 1)),
        'apk': apk, 'sha256': sha, 'size': int(size), 'date': datetime.date.today().isoformat(), 'notes': summary or '', 'changes': changes}
json.dump(feed, open(out, 'w'), indent=2); open(out, 'a').write('\n')
PY
  node "$PHONE/scripts/make-download-page.mjs" "$PAGE_DIR"
  (cd "$PAGE_DIR" && git add -A && git commit -qm "Bootbox $VERSION" && git push -q)
  echo "Waiting for the page to serve $VERSION…"
  for _ in $(seq 1 40); do
    LIVE="$(curl -sf "$FEED?t=$(date +%s)" | python3 -c 'import json,sys; print(json.load(sys.stdin).get("versionCode",0))' 2>/dev/null || echo 0)"
    [ "$LIVE" = "$CODE" ] && { record_shell 0; echo "Published: ${FEED%/*}/ (commit $SHELL_FILE)"; exit 0; }
    sleep 15
  done
  die "Pushed, but $FEED does not serve version code $CODE yet: check the repo's Pages settings."
fi

REMOTE="/tmp/bootbox-$VERSION-$$.apk"
scp -q "$KEPT" "$SERVER:$REMOTE"
NOTE_ARGS=""
for n in "${NOTES[@]}"; do NOTE_ARGS+=" --note=$(printf '%q' "$n")"; done
# As the site's own user (the owner of system/, www on aaPanel): files the release stores must be readable by the web
# server, and a root-made media folder is not (the download then answers 404).
ssh "$SERVER" "cd $(printf '%q' "$SITE_DIR/system") && chmod 644 $REMOTE && sudo -u \"\$(stat -c %U .)\" php artisan phone:publish $REMOTE $VERSION $CODE$NOTE_ARGS $MANDATORY; status=\$?; rm -f $REMOTE; exit \$status"
curl -sf -o /dev/null -r 0-0 "$BOOTBOX_API_URL/mobile/apk/download/$VERSION" || die "Published, but the download doesn't answer: check the media folder's owner on the server."
record_shell 0
echo "Published: $SITE_URL/app (commit $SHELL_FILE)"
