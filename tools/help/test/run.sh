#!/usr/bin/env bash
# The help tool's own test.
#   A broken article fails the build and is named; --check fails on an output that is out of date.
#   The pictures have their own track: each records what it was taken from (route, app, sources, fingerprint, commit);
#   a changed screen lists its pictures as out of date, a picture not taken yet as missing and a stray one as unused,
#   --check still passes, and --shots --only-stale retakes only those. The fingerprint is the one the kit defines.
set -uo pipefail
cd "$(dirname "$0")"
tmp="$(mktemp -d)"; server=''
trap '[ -n "$server" ] && kill "$server" 2>/dev/null; rm -rf "$tmp"' EXIT
fail() { echo "✗ $1"; [ -n "${2:-}" ] && echo "$2"; exit 1; }

out="$(node ../build.js --articles articles --out "$tmp/a" 2>&1)" && fail "a related id that is not an article did not fail the build"
grep -qF 'related "no-such-article" is not an article' <<<"$out" || fail "the failure does not name the broken related id:" "$out"

# a picture not taken yet is listed, never a failure, and its article carries the words that take its place, in its language
node ../build.js --articles missing-shot --out "$tmp/b" >/dev/null 2>&1 || fail "an article whose picture is not taken yet did not build"
out="$(node ../build.js --articles missing-shot --out "$tmp/b" --check 2>&1)" || fail "a picture not taken yet failed --check:" "$out"
grep -qE 'missing +no-picture-1__desktop-light.png +\(users, web\) no picture yet' <<<"$out" || fail "--check does not list the missing picture:" "$out"
grep -qF 'data-coming=\"The picture for this step is coming.\"' "$tmp/b/help.json" || fail "the English article does not carry the words for a picture not taken yet"
grep -qF 'data-coming=\"Picha ya hatua hii inakuja.\"' "$tmp/b/help.json" || fail "the Swahili article does not carry its own words for a picture not taken yet"
echo '[]' > "$tmp/b/help.json"
out="$(node ../build.js --articles missing-shot --out "$tmp/b" --check 2>&1)" && fail "an out-of-date help.json did not fail --check"
grep -qF 'help.json is out of date' <<<"$out" || fail "the failure does not name help.json:" "$out"
echo "✓ broken articles and stale outputs fail the build and are named; a picture not taken yet is listed and has its words"

# a repository whose apps have module folders: on the web users, trash and roles; on the phone profile; and the shared folders
repo="$tmp/repo"; o="$tmp/out"
mkdir -p "$repo/web/src/modules/users/pages" "$repo/web/src/modules/users/tests" "$repo/web/src/modules/trash" "$repo/web/src/modules/roles" "$repo/web/src/components/ui" "$repo/web/src/app/styles" "$repo/web/src/app/frame" "$repo/web/src/app/i18n" \
  "$repo/phone/ui/src/modules/profile/screens" "$repo/phone/ui/src/components" "$repo/phone/ui/src/app/layout" "$repo/phone/ui/src/app/styles" "$repo/phone/ui/src/app/help"
printf "export const routes = [\n  {\n  path: 'users',\n  name: 'users',\n  },\n  { path: 'users/:uuid', name: 'user' },\n]\n" > "$repo/web/src/modules/users/routes.ts"
printf '<template>Users</template>\r\n' > "$repo/web/src/modules/users/pages/UsersPage.vue"
printf 'test\n' > "$repo/web/src/modules/users/tests/users.spec.ts"
printf 'test\n' > "$repo/web/src/modules/users/pages/UsersPage.test.ts"
printf 'hidden\n' > "$repo/web/src/modules/users/.notes"
printf "export const routes = [{ path: 'trash', name: 'trash' }]\n" > "$repo/web/src/modules/trash/routes.ts"
printf "export const routes = [{ path: 'roles', name: 'roles' }, { path: 'users-old', name: 'x' }]\n" > "$repo/web/src/modules/roles/routes.ts"
printf 'button\n' > "$repo/web/src/components/ui/Button.vue"
printf 'body{}\n' > "$repo/web/src/app/styles/base.css"
printf 'frame\n' > "$repo/web/src/app/frame/OrgLayout.vue"
printf 'words\n' > "$repo/web/src/app/i18n/words.ts"
printf "export const routes = [{ path: 'profile', name: 'profile' }]\n" > "$repo/phone/ui/src/modules/profile/routes.ts"
printf '<template>Profile</template>\n' > "$repo/phone/ui/src/modules/profile/screens/Profile.vue"
printf 'btn\n' > "$repo/phone/ui/src/components/Btn.vue"
printf 'shell\n' > "$repo/phone/ui/src/app/layout/Shell.vue"
printf 'body{}\n' > "$repo/phone/ui/src/app/styles/base.css"
printf '[]\n' > "$repo/phone/ui/src/app/help/articles.json"

# the app the pictures are taken from: a stub with the marked button on every page, on a port the system gives
node -e "require('http').createServer((q,r)=>{r.setHeader('content-type','text/html');r.end('<!doctype html><title>t</title><main><button aria-label=\"Filters\">Filters</button></main>')}).listen(0,'127.0.0.1',function(){require('fs').writeFileSync(process.argv[1],String(this.address().port))})" "$tmp/port" &
server=$!
for _ in $(seq 50); do [ -s "$tmp/port" ] && break; sleep 0.1; done
[ -s "$tmp/port" ] || fail "the stub app did not start"
url="http://127.0.0.1:$(cat "$tmp/port")"
run() { node ../build.js --articles pictures --out "$o" --src-root "$repo" "$@" 2>&1; }
shots() { run --app "$url" --phone "$url" "$@"; }

out="$(run --shots)" && fail "--shots without a running app did not fail"
out="$(shots --shots)" || fail "--shots failed:" "$out"
m="$o/shots/index.json"
[ "$(ls "$o/shots" | grep -c '\.png$')" = 6 ] || fail "--shots did not take the six pictures:" "$out"
entry() { node -e 'const m=require(process.argv[1]);console.log(JSON.stringify(m.shots[process.argv[2]]))' "$m" "$1"; }
e1="$(entry two-pictures-1__desktop-light.png)"
for want in '"article":"two-pictures","lang":"en","shot":1,"view":"desktop","app":"web","route":"users"' '"sources":["web/src/modules/users","web/src/components","web/src/app/frame","web/src/app/styles"]' "\"commit\":\"$(git rev-parse HEAD)\""; do
  grep -qF "$want" <<<"$e1" || fail "the manifest entry lacks $want:" "$e1"
done
e3="$(entry two-pictures-3__app-dark.png)"
for want in '"shot":3,"view":"phone","app":"phone","route":"profile"' '"sources":["phone/ui/src/modules/profile","phone/ui/src/components","phone/ui/src/app/layout","phone/ui/src/app/styles"]'; do
  grep -qF "$want" <<<"$e3" || fail "the phone picture's entry lacks $want:" "$e3"
done
# the fingerprint, computed the way the kit defines it, by other tools: sha256sum over "<sha256>  <path>" lines in byte
# order, CRLF read as LF, tests, test and spec files, dotfiles and the builder's own outputs left out
fp() { echo "sha256:$(cd "$repo" && find "$@" -type f ! -path '*/tests/*' ! -path '*/__tests__/*' ! -path '*/node_modules/*' ! -path '*/.*' \
    ! -name '*.test.*' ! -name '*.spec.*' ! -name parts_help_data.js ! -name kit.json | LC_ALL=C sort \
  | while read -r f; do printf '%s  %s\n' "$(sed 's/\r$//' "$f" | sha256sum | cut -c1-64)" "$f"; done | sha256sum | cut -c1-64)"; }
f1="$(fp web/src/modules/users web/src/components web/src/app/frame web/src/app/styles)"
grep -qF "\"fingerprint\":\"$f1\"" <<<"$e1" || fail "the web picture's fingerprint is not the one the kit defines ($f1):" "$e1"
f3="$(fp phone/ui/src/modules/profile phone/ui/src/components phone/ui/src/app/layout phone/ui/src/app/styles)"
grep -qF "\"fingerprint\":\"$f3\"" <<<"$e3" || fail "the phone picture's fingerprint is not the one the kit defines ($f3):" "$e3"
out="$(run --stale)"; grep -qF 'Every help picture is up to date' <<<"$out" || fail "fresh pictures were listed:" "$out"
echo "✓ each picture records its route, app, sources, fingerprint and commit, as the kit defines them"

# a change to another module, a test, a shared word or the phone's help data leaves every picture current
printf 'changed\n' >> "$repo/web/src/modules/roles/routes.ts"
printf 'changed\n' >> "$repo/web/src/modules/users/tests/users.spec.ts"
printf 'changed\n' >> "$repo/web/src/app/i18n/words.ts"
printf '[1]\n' > "$repo/phone/ui/src/app/help/articles.json"
out="$(run --stale)"; grep -qF 'Every help picture is up to date' <<<"$out" || fail "a change to another module, a test or a shared word made a picture stale:" "$out"
# a changed users page makes picture 1 stale (both themes), a deleted picture is missing, a stray one unused
printf '<template>All users</template>\n' > "$repo/web/src/modules/users/pages/UsersPage.vue"
rm "$o/shots/two-pictures-2__desktop-dark.png"; touch "$o/shots/gone-1__desktop-light.png"
out="$(run --stale)" || fail "--stale failed" "$out"
grep -qE 'stale +two-pictures-1__desktop-light.png +\(users, web\) its screen changed since [0-9a-f]{7}' <<<"$out" || fail "a changed screen's picture is not listed as out of date:" "$out"
grep -qE 'stale +two-pictures-1__desktop-dark.png' <<<"$out" || fail "the changed screen's dark picture is not listed:" "$out"
grep -qE 'missing +two-pictures-2__desktop-dark.png' <<<"$out" || fail "a missing picture is not listed:" "$out"
grep -qE 'unused +gone-1__desktop-light.png' <<<"$out" || fail "an unused picture is not listed:" "$out"
grep -qF '1 missing, 1 unused' <<<"$out" && grep -qF '2 out of date' <<<"$out" || fail "the list counts more than the changed pictures:" "$out"
out="$(run --check)" || fail "--check failed on pictures out of date (they are listed, never a failure):" "$out"
grep -qF 'stale    two-pictures-1__desktop-light.png' <<<"$out" || fail "--check does not list the picture out of date:" "$out"
echo "✓ a changed screen, a missing and an unused picture are listed, and --check still passes"

before="$(md5sum "$o/shots/two-pictures-3__app-light.png")"
out="$(shots --shots --only-stale)" || fail "--shots --only-stale failed:" "$out"
for f in two-pictures-1__desktop-light two-pictures-1__desktop-dark two-pictures-2__desktop-dark; do grep -qF "shot shots/$f.png" <<<"$out" || fail "--only-stale did not retake $f:" "$out"; done
[ "$(grep -c '^shot ' <<<"$out")" = 3 ] || fail "--only-stale retook more than the listed pictures:" "$out"
[ "$before" = "$(md5sum "$o/shots/two-pictures-3__app-light.png")" ] || fail "--only-stale changed a picture that was current"
[ -e "$o/shots/gone-1__desktop-light.png" ] && fail "the unused picture was not removed"
out="$(run --stale)"; grep -qF 'Every help picture is up to date' <<<"$out" || fail "after --only-stale, pictures are still listed:" "$out"
echo "✓ --shots --only-stale retakes only the listed pictures and removes the unused"
