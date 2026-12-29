#!/usr/bin/env bash
# products made from this commit with each set of parts, and each single part checked on its own. It catches a
# change in one part that reaches into another (api/, web/, phone/, docs/), which a full product never
# notices:
#
#   bash tools/examples/parts.sh
#
# new_product.py makes them from a throwaway worktree of HEAD (commit first); dependencies are hard-linked from this
# checkout. Then, for each: the layout and that nothing copied was edited (so --take applies), and for each single part
# its own checks: the api's tests; the web's typecheck, lint, unit tests, build and start with no server; the phone's
# Laravel tests, typecheck, unit tests, build and start with no server (both modes). An api with the phone app and a
# full product are made too. Every reach out of a part is listed in tools/examples/reaches.txt.
set -euo pipefail
ROOT="$(git -C "$(dirname "$0")" rev-parse --show-toplevel)"
for need in api/vendor web/node_modules phone/vendor phone/ui/node_modules; do
  [[ -d "$ROOT/$need" ]] || { echo "No $need: install the dependencies of each part first." >&2; exit 1; }
done
TMP="$(mktemp -d "$(dirname "$ROOT")/.bootbox-parts-XXXXXX")"
WT="$TMP/bootbox"
cleanup() {
  if [[ -n "${EXAMPLE_KEEP:-}" ]]; then printf '\nKept (EXAMPLE_KEEP): %s\n' "$TMP"; return; fi
  git -C "$ROOT" worktree remove --force "$WT" >/dev/null 2>&1 || true
  rm -rf -- "$TMP"
}
trap cleanup EXIT
step() { printf '\n== %s\n' "$1"; }
fail() { echo "$*" >&2; exit 1; }

git -C "$ROOT" worktree add --detach "$WT" HEAD >/dev/null

step 'every reach out of a part is listed (tools/examples/reaches.txt)'
listed="$(sed -e 's/#.*//' -e 's/[[:space:]]*$//' -e '/^$/d' "$WT/tools/examples/reaches.txt" | sort -u)"
found="$(cd "$WT" && git grep -lE "(\.\./)+(api|web|phone|docs|packages|brand|tools|FRONTEND)\b|base_path\(['\"]\.\." -- api web phone \
  ':!*.lock' ':!*package-lock.json' ':!*.md' | while read -r f; do
    grep -vE "^\s*(//|\*|#|/\*)" "$f" | grep -qE "(\.\./)+(api|web|phone|docs|packages|brand|tools|FRONTEND)\b|base_path\(['\"]\.\." && echo "$f"
  done | sort -u)"
new="$(comm -13 <(echo "$listed") <(echo "$found"))"
[[ -z "$new" ]] || fail $'Reaching out of their part, not in tools/examples/reaches.txt (guard the reach, then list it):\n'"$new"
cmp -s "$WT/api/tests/fixtures/accent-vectors.kit-2.1.0.json" "$WT/web/tests/unit/fixtures/accent-vectors.kit-2.1.0.json" \
  || fail "The api's and the web's accent vectors differ: copy both from the kit's docs/platform/p46-accent-vectors.json"

make() { # parts folder [options…]: made by a script, which answers nothing
  local parts="$1" to="$2"; shift 2
  python3 "$WT/tools/new-product/new_product.py" --parts "$parts" --name 'Example Field' --slug example-field --to "$to" \
    --accent teal "$@" < /dev/null >/dev/null
}
SERVER=(--api-url https://api.example.org/api)
SWITCHES=(--approvals off --reports on --announcements on --phone-releases on)
step 'make each set of parts'
make api "$TMP/p-api" "${SWITCHES[@]}"
make web "$TMP/p-web" "${SERVER[@]}"
make phone "$TMP/p-phone" "${SERVER[@]}" --app-id com.example.field --data-mode connected
make api,web "$TMP/p-api-web" "${SWITCHES[@]}"
make api,phone "$TMP/p-api-phone" "${SWITCHES[@]}" --app-id com.example.field --data-mode connected
python3 "$WT/tools/new-product/new_product.py" --name 'Example Full' --slug example-full --to "$TMP/p-full" --accent blue \
  --app-id com.example.full --data-mode connected --location 'Depot, Depots, a depot' "${SWITCHES[@]}" < /dev/null >/dev/null
python3 "$WT/tools/new-product/new_product.py" --shape phone --name 'Example Old' --slug example-old --to "$TMP/p-old" --accent blue \
  --app-id com.example.old --data-mode connected "${SERVER[@]}" < /dev/null >/dev/null

step 'their layouts'
has() { local p="$1"; shift; for f in "$@"; do [[ -e "$TMP/$p/$f" ]] || fail "$p has no $f."; done; }
hasnt() { local p="$1"; shift; for f in "$@"; do [[ ! -e "$TMP/$p/$f" ]] || fail "$p has $f."; done; }
has p-api artisan app/Modules/Kernel scripts/deploy.sh deploy/backup.sh .env.deploy.example resources/help/help.json ci.yml scripts/ci.py docs/bootbox/README.md
hasnt p-api api web phone mobile packages tools/brand ui .github deploy.sh tools/ci
has p-web package.json index.html src/app/lib/api.ts src/backend/index.ts brand/mark.svg scripts/brand.mjs tests/shell/shell.spec.ts ci.yml scripts/ci.py
hasnt p-web api web phone mobile packages artisan deploy.sh tests/e2e tools/brand tools/ci
has p-phone artisan brand/mark.svg brand/start.json brand/brand.json scripts/brand.mjs ui/package.json ui/src/app/lib/api.ts ui/src/backend/index.ts ci.yml scripts/ci.py
hasnt p-phone api web phone mobile shared resources/spa deploy.sh scripts/emulator-build.sh tools/ci
has p-api-phone api/artisan phone/artisan phone/ui/src/app/lib/api.ts api/scripts/deploy.sh phone/.env.release.example api/ci.yml api/scripts/ci.py phone/ci.yml phone/scripts/ci.py tools/ci/run.py tools/product-names.json
hasnt p-api-phone deploy.sh deploy web packages shared tools/examples phone/ui/src/backend ci.yml
# the api and the web keep the end-to-end job of the root's, and no other of its jobs
has p-api-web api/artisan web/package.json web/tests/e2e api/ci.yml web/ci.yml docs/ci.yml ci.yml tools/ci/run.py
hasnt p-api-web phone tools/examples
python3 -c "import sys, yaml; jobs = list(yaml.safe_load(open(sys.argv[1]))['jobs']); assert jobs == ['e2e'], jobs" "$TMP/p-api-web/ci.yml" || fail "p-api-web's ci.yml is not the end-to-end job alone."
has p-full api/artisan web/package.json phone/artisan ci.yml api/ci.yml web/ci.yml phone/ci.yml tools/ci/run.py tools/examples
has p-old artisan ui/src/backend/index.ts
# a product's name for a term is written once for each of its parts; one that keeps the platform's words gets no file
has p-full api/lang/product/en.json web/src/product/words/en.json phone/ui/src/product/words/en.json
hasnt p-api lang/product
grep -q '"aLocation": "a depot"' "$TMP/p-full/web/src/product/words/en.json" || fail "The full product's words file has not its location term."
grep -q '^APP_HEADLESS=true$' "$TMP/p-api/.env.example" || fail 'An api without the web app is not headless.'
grep -q '^APP_HEADLESS=true$' "$TMP/p-api-phone/api/.env.example" || fail 'An api with the phone app and no web app is not headless.'
grep -q '^APP_HEADLESS=false$' "$TMP/p-full/api/.env.example" || fail 'The api of a full product is headless.'
# a product has no tools/new-product: a full product keeps Bootbox's root checks unchanged, whose step that makes a
# product skips itself there; a part's own checks never name it
grep -q 'No tools/new-product here (a product): skipped.' "$TMP/p-full/ci.yml" || fail "p-full's step that makes a product would fail there: it has no tools/new-product."
for f in p-api/ci.yml p-web/ci.yml p-phone/ci.yml p-api-phone/api/ci.yml p-api-phone/phone/ci.yml; do
  ! grep -q 'tools/\|\.\./' "$TMP/$f" || fail "$f reaches outside its part."
done
# every runner is the same file, so a part taken alone keeps the one Bootbox runs
for r in api/scripts/ci.py web/scripts/ci.py phone/scripts/ci.py; do
  cmp -s "$ROOT/tools/ci/run.py" "$ROOT/$r" || fail "$r is not tools/ci/run.py: copy it over (every part carries the same runner)."
done
cmp -s "$ROOT/web/tests/ports.ts" "$ROOT/phone/ui/tests/ports.ts" \
  || fail "phone/ui/tests/ports.ts is not web/tests/ports.ts: copy it over (the tests of each part take free ports the same way)."
grep -q '^VITE_API_URL=https://api.example.org/api$' "$TMP/p-web/.env.example" || fail "The web app's .env.example does not name the server."
grep -q '^BOOTBOX_API_URL=https://api.example.org/api$' "$TMP/p-phone/.env.example" || fail "The phone app's .env.example does not name the server."
grep -q "'kit.json'," "$TMP/p-phone/config/nativephp.php" || fail "The app bundle would carry the repository's files (cleanup_exclude_files)."
# the product's accent is in each part's own brand/brand.json; the platform's files that read it stay Bootbox's
for f in p-api p-api-phone/api p-web p-phone p-api-phone/phone; do
  grep -q '"accent": "teal"' "$TMP/$f/brand/brand.json" || fail "$f/brand/brand.json does not hold the product's accent."
done
grep -q 'public static function defaultAccent' "$TMP/p-api/app/Modules/Kernel/Organizations/Organizations/OrganizationSettings.php" || fail "The API's OrganizationSettings.php was edited."
for f in p-web/src p-phone/ui/src p-api-phone/phone/ui/src; do
  grep -q "export const DEFAULT_ACCENT: string = brand.accent" "$TMP/$f/components/app/accent-swatches/accents.ts" || fail "$f's accents.ts was edited."
done
python3 - "$TMP" <<'PY'
import json, sys
want = {'p-api': (['api'], None), 'p-web': (['web'], None), 'p-phone': (['phone'], 'phone'), 'p-api-phone': (['api', 'phone'], None), 'p-api-web': (['api', 'web'], None),
        'p-full': (['api', 'web', 'phone'], 'full'), 'p-old': (['phone'], 'phone')}
for p, (parts, shape) in want.items():
    product = json.load(open(f'{sys.argv[1]}/{p}/product.json'))
    assert product['parts'] == parts and product.get('shape') == shape, (p, product)
PY

# nothing Bootbox owns is edited after the copy beyond the product's name (the product's settings aside), so Bootbox's
# later changes apply to it (new_product.py --take)
step 'nothing copied was edited'
python3 - "$WT" "$TMP" <<'PY'
import json, os, re, subprocess, sys
wt, tmp = sys.argv[1], sys.argv[2]
sys.path.insert(0, os.path.join(wt, 'tools/new-product'))
import new_product as np
OWN = ('kit.json', 'accent-swatches/accents.ts', 'Organizations/OrganizationSettings.php', 'product-names.json')
files = subprocess.check_output(['git', 'ls-files'], cwd=wt, text=True).split()
for p in ('p-api', 'p-web', 'p-phone', 'p-api-web', 'p-api-phone', 'p-full'):
    product = json.load(open(os.path.join(tmp, p, 'product.json')))
    parts = np.parts_of(product)
    edited = []
    for rel in files:
        dst = np.place(rel, parts)
        # a part's brand/ is the product's own (its accent, what its brand step draws), as --take and --migrate leave it
        if dst is None or dst.endswith(OWN) or re.match(r'((api|web|phone)/)?brand/', dst) or os.path.basename(dst).startswith('.env') or dst.startswith('docs/') or np.unrenamed(rel) or not rel.endswith(np.TEXT):
            continue
        text = np.laid_out(open(os.path.join(wt, rel), encoding='utf-8').read(), rel, parts)
        want = text if rel == 'api/composer.json' else np.rename(text, product['name'], product['slug'])
        if open(os.path.join(tmp, p, dst), encoding='utf-8').read() != want:
            edited.append(dst)
    if edited:
        sys.exit(f"{p}: edited after the copy (Bootbox's changes would not apply to them): " + ', '.join(edited))
PY

linkdeps() { # from to: a hard-linked copy (composer's own files copied: they name their folder)
  local from; from="$(cd -P "$1" && pwd)"   # a linked folder is copied, not the link: the rm below must never reach the original
  cp -al "$from" "$2"
  set -- "$from" "$2"
  if [[ -d "$2/composer" ]]; then
    rm -rf "$2/composer" "$2/autoload.php" "$2/bin"
    cp -a "$1/composer" "$1/autoload.php" "$1/bin" "$2/"
  fi
}

step 'the api alone: its tests'
linkdeps "$ROOT/api/vendor" "$TMP/p-api/vendor"
(cd "$TMP/p-api" && cp .env.example .env && php artisan key:generate -q && touch database/testing_main.sqlite database/testing_logs.sqlite && php artisan test)

step 'the web app alone: types, lint, unit, build, the start with no server'
linkdeps "$ROOT/web/node_modules" "$TMP/p-web/node_modules"
# a new product paints its accent first (its README's first step): the brand tool, on a web app at the root
(cd "$TMP/p-web" && npm run -s brand >/dev/null)
(cd "$TMP/p-web" && npm run -s typecheck && npm run -s lint && npm run -s i18n:check && npx vitest run && npx vite build >/dev/null && npm run -s test:shell)

step 'the phone app alone: its Laravel, types, unit, build, the start with no server (both modes)'
linkdeps "$ROOT/phone/vendor" "$TMP/p-phone/vendor"
linkdeps "$ROOT/phone/ui/node_modules" "$TMP/p-phone/ui/node_modules"
(cd "$TMP/p-phone" && npm run -s brand >/dev/null) # and on a phone app at the root
(cd "$TMP/p-phone" && cp .env.example .env && php artisan key:generate -q && php artisan test)
(cd "$TMP/p-phone/ui" && npm run -s typecheck && npx vitest run && npx vite build >/dev/null \
  && npx playwright test -c tests/e2e/playwright.phone.config.ts && E2E_DATA_MODE=phone npx playwright test -c tests/e2e/playwright.phone.config.ts)

printf '\nEvery set of parts is green.\n'
