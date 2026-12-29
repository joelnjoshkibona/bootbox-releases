#!/usr/bin/env bash
# The example Tasks module: hand-written to the kit, the target a code generator's output is compared with.
# It lives here, not in app/Modules/Custom (which stays empty for products). This installs it into a throwaway git
# worktree of the current commit and runs every check on it, locally:
#
#   bash tools/examples/check.sh                 # the hand-written example: pint, API tests, types, lint, strings,
#                                              # unit, build, the browser test
#   bash tools/examples/check.sh --no-e2e        # all but the browser test
#   bash tools/examples/check.sh --screens       # the daily run: also the phone app's own screens (sign-in, two-step,
#                                              # account, users, organization, lock) in the real app; no extra app build
#   bash tools/examples/check.sh --no-phone      # all but the phone app on the emulator (it takes 6 GB: where memory is
#                                              # short, run this, then start the emulator and run --phone)
#   bash tools/examples/check.sh --phone …       # only the phone app on the emulator, with the example modules in it:
#                                              # … is the groups by name, --changed, --failed or nothing for all of
#                                              # them (phone/scripts/emulator-tests.py; --list there names them)
#
# With the example modules it installs the example product's changes to the platform (tools/examples/scenarios, listed
# in tools/examples/scenarios.json): its module in each app and its words, and nothing else. A platform file changed
# by the install fails the check, as does a change in the list without its test.
#   GENERATOR_ENGINE=/path/to/generator-engine bash tools/examples/check.sh --generated
#                                              # API and web generated from tasks/generator.json instead: they must equal
#                                              # the example (markers removed, Pint run on both), then the same checks
#   GENERATOR_ENGINE=… bash tools/examples/check.sh --fixture
#                                              # the ten capability-fixture modules (tools/examples/fixture), generated
#                                              # in order: their tests, the web checks, fixture.spec.ts
#
# Commit first: the worktree is HEAD, so uncommitted changes are not in it.
set -euo pipefail
ROOT="$(git -C "$(dirname "$0")" rev-parse --show-toplevel)"
EXAMPLE="$ROOT/tools/examples/tasks"
E2E=1
GENERATED=0
FIXTURE=0
SCREENS=0
EMULATOR=1
PHONE=0
PHONE_ARGS=()
while [[ $# -gt 0 ]]; do
  arg="$1"; shift
  case "$arg" in
    --phone) PHONE=1; PHONE_ARGS=("$@"); break ;;
    --no-e2e) E2E=0 ;;
    --no-phone) EMULATOR=0 ;;
    --screens) SCREENS=1 ;;
    --generated) GENERATED=1 ;;
    --fixture) FIXTURE=1 ;;
    *) echo "Unknown option $arg" >&2; exit 2 ;;
  esac
done
if [[ ( $GENERATED == 1 || $FIXTURE == 1 ) && -z "${GENERATOR_ENGINE:-}" ]]; then
  echo 'Set GENERATOR_ENGINE to a checkout of the generator package for --generated and --fixture.' >&2
  exit 2
fi
if [[ $SCREENS == 1 && ( $E2E == 0 || $EMULATOR == 0 || $FIXTURE == 1 ) ]]; then
  echo '--screens runs on the emulator with the example modules: leave out --no-e2e, --no-phone and --fixture.' >&2
  exit 2
fi
if [[ $PHONE == 1 ]]; then
  if [[ $E2E == 0 || $EMULATOR == 0 || $SCREENS == 1 || $GENERATED == 1 || $FIXTURE == 1 ]]; then echo '--phone goes alone, before the groups.' >&2; exit 2; fi
  # what would run, before anything is installed; the groups are named from here on, so the install below changes nothing
  plan="$(python3 "$ROOT/phone/scripts/emulator-tests.py" --plan "${PHONE_ARGS[@]}")"
  if [[ -z "$plan" && " ${PHONE_ARGS[*]} " != *' --failed '* ]]; then echo 'Nothing to run on the emulator.'; exit 0; fi
  [[ " ${PHONE_ARGS[*]} " == *' --failed '* ]] || read -ra PHONE_ARGS <<< "$plan"
fi
# A full check of the hand-written example modules that passes leaves a stamp named by the commit's tree (bin/release-check skips
# that step when the tree already has one). Only a clean tools/examples counts: the specs are copied from the checkout.
STAMPS="${EXAMPLE_STAMPS:-$HOME/.cache/bootbox-example-stamps}"
TREE="$(git -C "$ROOT" rev-parse 'HEAD^{tree}')"
EXAMPLE_CLEAN=0
[[ -z "$(git -C "$ROOT" status --porcelain -- tools/examples)" ]] && EXAMPLE_CLEAN=1

# Another check may be running beside this one: the first ports free here, unless the caller chose them (the phone's own
# API is at +10, its Laravel at +20). Each is reserved for this script ($$) in ~/.cache/test-ports, as the tests' own
# ports.ts and tools/ci/run.py do; they are removed when the script ends (cleanup, above).
free_port() { python3 - "$$" "$@" <<'PY'
import os, socket, sys
owner, port, offsets = sys.argv[1], int(sys.argv[2]), [int(o) for o in sys.argv[3:]] or [0]
DIR = os.path.join(os.environ.get('XDG_CACHE_HOME') or os.path.expanduser('~/.cache'), 'test-ports')
os.makedirs(DIR, exist_ok=True)
def free(p):
    with socket.socket() as s:
        s.setsockopt(socket.SOL_SOCKET, socket.SO_REUSEADDR, 1)
        try: s.bind(('127.0.0.1', p)); return True
        except OSError: return False
def reserve(p):
    f = os.path.join(DIR, str(p))
    for _ in range(2):
        try:
            fd = os.open(f, os.O_WRONLY | os.O_CREAT | os.O_EXCL)
        except FileExistsError:
            try: pid = int(open(f).read().strip() or 0)
            except (OSError, ValueError): continue
            try: os.kill(pid, 0); return False
            except PermissionError: return False
            except (ProcessLookupError, OverflowError, ValueError):
                try: os.remove(f)
                except FileNotFoundError: pass
                continue
        os.write(fd, owner.encode()); os.close(fd); return True
    return False
while True:
    got = [p for p in (port + o for o in offsets) if reserve(p)]
    if len(got) == len(offsets) and all(free(port + o) for o in offsets): break
    for p in got: os.remove(os.path.join(DIR, str(p)))
    port += 100
print(port)
PY
}
export E2E_API_PORT="${E2E_API_PORT:-$(free_port 8121 0 10 20)}" E2E_WEB_PORT="${E2E_WEB_PORT:-$(free_port 4191)}"

# Beside the checkout, on its disk. Packages are hard-linked, never symlinked: Composer's autoloader finds app/ from
# where vendor really is (a symlink loads the checkout's own app/), and vite refuses files outside the worktree.
# The files Composer rewrites in place (vendor/composer, autoload.php, bin) are copied, so a composer run in the
# worktree never touches the checkout's vendor.
TMP="$(mktemp -d "$(dirname "$ROOT")/.bootbox-example-XXXXXX")"
WT="$TMP/bootbox"
git -C "$ROOT" worktree add --detach "$WT" HEAD >/dev/null
# EXAMPLE_KEEP=1 leaves the worktree for a look (its path is printed); EXAMPLE_RESULTS=<dir> keeps the browser tests' results (a failure's snapshot and trace) there before the worktree goes
cleanup() {
  # this script's port reservations (free_port, below): a file naming this script's process
  local f
  for f in "${XDG_CACHE_HOME:-$HOME/.cache}/test-ports"/*; do
    [[ -f "$f" && "$(cat "$f" 2>/dev/null)" == "$$" ]] && rm -f -- "$f"
  done
  if [[ -n "${EXAMPLE_RESULTS:-}" ]]; then
    mkdir -p "$EXAMPLE_RESULTS"
    for r in "$WT/web/test-results" "$WT/phone/ui/test-results"; do [[ -d "$r" ]] && cp -r "$r" "$EXAMPLE_RESULTS/$(basename "$(dirname "$r")")-results"; done
  fi
  if [[ -n "${EXAMPLE_KEEP:-}" ]]; then
    printf '\nKept the worktree (EXAMPLE_KEEP): %s\n' "$WT" # remove it with: git worktree remove --force <it>
    return
  fi
  git -C "$ROOT" worktree remove --force "$WT" >/dev/null 2>&1 || true
  rm -rf "$TMP"
}
trap cleanup EXIT

cp -al "$ROOT/api/vendor" "$WT/api/vendor"
rm -rf "$WT/api/vendor/composer" "$WT/api/vendor/autoload.php" "$WT/api/vendor/bin"
cp -a "$ROOT/api/vendor/composer" "$ROOT/api/vendor/autoload.php" "$ROOT/api/vendor/bin" "$WT/api/vendor/"
cp -al "$ROOT/web/node_modules" "$WT/web/node_modules"
cp "$ROOT/api/.env" "$WT/api/.env"
# the phone app: its vendor hard-linked like the API's (its own links are relative, inside the worktree)
cp -al "$ROOT/phone/vendor" "$WT/phone/vendor"
rm -rf "$WT/phone/vendor/composer" "$WT/phone/vendor/autoload.php" "$WT/phone/vendor/bin"
cp -a "$ROOT/phone/vendor/composer" "$ROOT/phone/vendor/autoload.php" "$ROOT/phone/vendor/bin" "$WT/phone/vendor/"
[[ -e "$WT/phone/ui/node_modules" ]] || cp -al "$ROOT/phone/ui/node_modules" "$WT/phone/ui/node_modules"
[[ -f "$ROOT/phone/.env" ]] && cp "$ROOT/phone/.env" "$WT/phone/.env"
# the Android project NativePHP builds the app in (git-ignored): the phone runs on the emulator; its build outputs and
# its copy of the app are made again
if [[ $E2E == 1 && $EMULATOR == 1 ]]; then
  [[ -d "$ROOT/phone/nativephp/android" ]] || { echo "No phone/nativephp: run 'php artisan native:install' in phone/ once." >&2; exit 1; }
  rsync -a --exclude 'android/app/build' --exclude 'android/laravel' "$ROOT/phone/nativephp/" "$WT/phone/nativephp/"
fi

step() { STEP="$1"; printf '\n== %s\n' "$1"; }
# A failing test step does not end the run: the steps after it still run, and the end names every one that failed.
FAILED=()
try() { "$@" || { FAILED+=("$STEP"); echo "FAILED: $STEP"; }; }
# The phone app on the emulator (an APK per data mode, scripts/emulator-build.sh), by group. The example product hides
# Profile's App log row (scenarios/phone/module.ts).
on_the_emulator() { E2E_HIDDEN_ROWS=log E2E_GENERATED_TASKS=1 python3 "$WT/phone/scripts/emulator-tests.py" "$@"; }
fail() { echo "$*" >&2; exit 1; }
# The example modules, in the order they are generated (a module after the ones it points at): folder:key
EXAMPLES=("tasks:Tasks" "task-notes:TaskNotes" "products:Products" "quotes:Quotes")
mkdir -p "$WT/api/app/Modules/Custom/Work"
install_engine() {
  cd "$WT/api"
  composer config repositories.generator-engine "{\"type\":\"path\",\"url\":\"$GENERATOR_ENGINE\",\"options\":{\"symlink\":false}}"
  COMPOSER_NO_INTERACTION=1 composer require --dev 'blutrixx/generator-engine:@dev' --no-progress -q
}
if [[ $FIXTURE == 1 ]]; then
  step 'generate the fixture'
  install_engine
  # one run per module, in order: a new process sees the modules generated before it
  for spec in "$ROOT"/tools/examples/fixture/*.generator.json; do
    php artisan generator:module "$spec"
  done
  cp "$ROOT/tools/examples/fixture/fixture.spec.ts" "$WT/web/tests/e2e/fixture.spec.ts"
  step 'export strings'; (cd "$WT/web" && node scripts/export-strings.mjs) # the new lists' CSV headers
  cd "$WT/api"
  touch database/testing_main.sqlite database/testing_logs.sqlite
  step 'pint';      vendor/bin/pint --test app/Modules/Custom
  step 'API tests'; php artisan test --filter='Suite|WorkflowStatusesTest|GlobalSearchTest|Conventions|DeleteRespectsDeleteCheckTest|LocationBearingDeclarationTest'
  cd "$WT/web"
  step 'types';     npm run typecheck
  step 'lint';      npx eslint src/modules tests/e2e/fixture.spec.ts
  step 'strings';   npm run i18n:check
  step 'unit';      npx vitest run tests/unit/modules.spec.ts tests/unit/translationRules.spec.ts tests/unit/exportStrings.spec.ts
  step 'build';     npm run build >/dev/null
  if [[ $E2E == 1 ]]; then
    step 'browser'; HEADLESS=true npx playwright test -c tests/e2e/playwright.config.ts fixture
  fi
  # the modules that opt into the phone
  cp "$ROOT/tools/examples/fixture/phone-fixture.spec.ts" "$WT/phone/ui/tests/e2e/example-fixture.spec.ts"
  cd "$WT/phone/ui"
  step 'phone types'; npm run typecheck
  step 'phone unit';  npx vitest run tests/unit/conventions.spec.ts tests/unit/pickers.spec.ts
  if [[ $E2E == 1 ]]; then
    [[ $EMULATOR == 0 ]] || { step 'phone on the emulator'; npx playwright test -c tests/e2e/playwright.emulator.config.ts example-fixture; }
  fi
  printf '\nThe capability fixture is green.\n'
  exit 0
fi
if [[ $GENERATED == 1 ]]; then
  step 'generate'
  install_engine
  # what the generator writes outside the modules' own folders, which the comparison below does not see (the export
  # headers in api/lang/*/exports.json are not counted: 'export strings' below makes them again from the web modules)
  BEFORE_GEN="$(git -C "$WT" status --porcelain --untracked-files=all | sort)"
  for g in "${EXAMPLES[@]}"; do php artisan generator:module "$ROOT/tools/examples/${g%%:*}/generator.json"; done
  OUTSIDE="$(comm -13 <(echo "$BEFORE_GEN") <(git -C "$WT" status --porcelain --untracked-files=all | sort) \
    | grep -vE ' (api/app/Modules/Custom/Work/|web/src/modules/(tasks|task-notes|products|quotes)/|phone/ui/src/modules/(tasks|task-notes|products|quotes)/|phone/app/Local/Modules/(Tasks|TaskNotes|Products|Quotes)\.php|api/lang/[a-z]+/exports\.json$)' || true)"
  step 'compare with the example'
  for g in "${EXAMPLES[@]}"; do
    dir="${g%%:*}"; key="${g##*:}"
    echo "  $key"
    python3 "$ROOT/tools/examples/compare.py" "$WT/api/app/Modules/Custom/Work/$key" "$ROOT/tools/examples/$dir/api" "$WT/api/vendor/bin/pint"
    python3 "$ROOT/tools/examples/compare.py" "$WT/web/src/modules/$dir" "$ROOT/tools/examples/$dir/web" -
    # The example's hand-written files (tests of its own) go in beside the generated ones
    python3 "$ROOT/tools/examples/compare.py" --extras "$WT/api/app/Modules/Custom/Work/$key" "$ROOT/tools/examples/$dir/api"
  done
  # the example modules on the phone: every example with a phone folder
  for g in "${EXAMPLES[@]}"; do
    dir="${g%%:*}"; key="${g##*:}"
    [[ -d "$ROOT/tools/examples/$dir/phone" ]] || continue
    echo "  $key (phone)"
    python3 "$ROOT/tools/examples/compare.py" "$WT/phone/ui/src/modules/$dir" "$ROOT/tools/examples/$dir/phone" -
    mkdir -p "$TMP/phone-local-$dir" && cp "$WT/phone/app/Local/Modules/$key.php" "$TMP/phone-local-$dir/"
    python3 "$ROOT/tools/examples/compare.py" "$TMP/phone-local-$dir" "$ROOT/tools/examples/$dir/phone-local" "$WT/api/vendor/bin/pint"
  done
  # Every generated file equals its example (any difference stopped above) and nothing else was written: the code is the
  # hand-written example modules' own, which their check tests, so the tests are not run again. EXAMPLE_FULL=1 runs them anyway.
  if [[ -z "$OUTSIDE" && -z "${EXAMPLE_FULL:-}" ]]; then
    printf '\nThe generated example modules equal the hand-written ones, and nothing outside them was written: their tests are the hand-written check'"'"'s (EXAMPLE_FULL=1 runs them here too).\n'
    exit 0
  fi
  [[ -n "$OUTSIDE" ]] && printf '\nThe generator also wrote these, so the tests run on the generated code:\n%s\n' "$OUTSIDE"
else
  for g in "${EXAMPLES[@]}"; do
    cp -r "$ROOT/tools/examples/${g%%:*}/api" "$WT/api/app/Modules/Custom/Work/${g##*:}"
    cp -r "$ROOT/tools/examples/${g%%:*}/web" "$WT/web/src/modules/${g%%:*}"
    if [[ -d "$ROOT/tools/examples/${g%%:*}/phone" ]]; then
      cp -r "$ROOT/tools/examples/${g%%:*}/phone" "$WT/phone/ui/src/modules/${g%%:*}"
      cp "$ROOT/tools/examples/${g%%:*}/phone-local/${g##*:}.php" "$WT/phone/app/Local/Modules/${g##*:}.php"
    fi
  done
fi
# The example product's changes: its own module in each app and its words, never a platform file.
SC="$ROOT/tools/examples/scenarios"
cp -r "$SC/api" "$WT/api/app/Modules/Custom/Work/Scenarios"
cp -r "$SC/web" "$WT/web/src/modules/scenarios"
cp -r "$SC/phone" "$WT/phone/ui/src/modules/scenarios"
mkdir -p "$WT/api/lang/product" "$WT/web/src/product/words" "$WT/phone/ui/src/product/words"
cp "$SC/product/api/"*.json "$WT/api/lang/product/"
cp "$SC/product/web/"*.json "$WT/web/src/product/words/"
cp "$SC/product/phone/"*.json "$WT/phone/ui/src/product/words/"
cp "$SC/phone-scenarios.spec.ts" "$WT/phone/ui/tests/unit/example-scenarios.spec.ts"
step 'the example product edits no platform file'
# a generated run (EXAMPLE_FULL=1 gets here) also has what installing the engine changed (composer.json and its lock)
# and the export headers made again from the web modules: those are the run's, not the example product's
changed="$(git -C "$WT" diff --name-only HEAD)"
if [[ $GENERATED == 1 ]]; then
  changed="$(grep -vxF -f <(printf '%s\n' "$BEFORE_GEN" | cut -c4-) <<<"$changed" | grep -vE '^api/lang/[a-z]+/exports\.json$' || true)"
fi
[[ -z "$changed" ]] || fail $'The install changed platform files:\n'"$changed"
added="$(git -C "$WT" status --porcelain --untracked-files=all | sed -n 's/^?? //p' \
  | grep -vE '^(api/app/Modules/Custom/Work/|api/lang/product/|(web|phone/ui)/src/modules/(tasks|task-notes|products|quotes|scenarios)/|(web|phone/ui)/src/product/words/|phone/app/Local/Modules/(Tasks|TaskNotes|Products|Quotes)\.php$|phone/ui/tests/unit/example-scenarios\.spec\.ts$)' || true)"
[[ -z "$added" ]] || fail $'The install added files to the platform:\n'"$added"
step 'every change the example product makes is listed with its test'; python3 "$WT/tools/examples/scenarios/check.py"
cp "$EXAMPLE/phone-example-tasks.spec.ts" "$WT/phone/ui/tests/e2e/example-tasks.spec.ts"
cp "$EXAMPLE/phone-sync-example-tasks.spec.ts" "$WT/phone/ui/tests/e2e/sync-example-tasks.spec.ts"
cp "$EXAMPLE/phone-mode-example-tasks.spec.ts" "$WT/phone/ui/tests/e2e/phone-example-tasks.spec.ts"
cp "$EXAMPLE/phone-mode-example-lines.spec.ts" "$WT/phone/ui/tests/e2e/phone-example-lines.spec.ts"
# create from a picker (a task note's Task picker), one copy per data mode: the emulator config picks a mode's specs by name
for prefix in example phone-example sync-example; do
  cp "$ROOT/tools/examples/task-notes/phone-example-create-from-picker.spec.ts" "$WT/phone/ui/tests/e2e/$prefix-create-from-picker.spec.ts"
done
cp "$EXAMPLE/example-tasks.spec.ts" "$WT/web/tests/e2e/example-tasks.spec.ts"
cp "$ROOT/tools/examples/quotes/example-quotes.spec.ts" "$WT/web/tests/e2e/example-quotes.spec.ts"

if [[ $PHONE == 1 ]]; then
  step 'phone on the emulator'; on_the_emulator "${PHONE_ARGS[@]}"
  exit 0
fi

step 'export strings'; (cd "$WT/web" && node scripts/export-strings.mjs) # the example modules' CSV headers
cd "$WT/api"
touch database/testing_main.sqlite database/testing_logs.sqlite
step 'pint';      try vendor/bin/pint --test app/Modules/Custom
step 'API tests'; try php artisan test --filter='Tasks|TaskNotes|Products|Quotes|Scenarios|SubscribersAreTold|DocumentLines|DocumentNumber|ImportBlocksAreValid|WorkflowStatusesTest|GlobalSearchTest|Conventions|DeleteRespectsDeleteCheckTest|LocationBearingDeclarationTest'
cd "$WT/web"
step 'types';     try npm run typecheck
step 'lint';      try npx eslint src/modules/tasks src/modules/task-notes src/modules/products src/modules/quotes src/modules/scenarios tests/e2e/example-tasks.spec.ts tests/e2e/example-quotes.spec.ts
step 'strings';   try npm run i18n:check
step 'unit';      try npx vitest run tests/unit/modules.spec.ts tests/unit/translationRules.spec.ts tests/unit/exportStrings.spec.ts src/modules/scenarios
step 'build';     try npm run build >/dev/null
if [[ $E2E == 1 ]]; then
  step 'browser'; HEADLESS=true try npx playwright test -c tests/e2e/playwright.config.ts example-tasks example-quotes
fi
cd "$WT/phone/ui"
step 'phone types'; try npm run typecheck
step 'phone unit';  try npx vitest run tests/unit/makeModuleSlots.spec.ts tests/unit/pickers.spec.ts tests/unit/conventions.spec.ts tests/unit/backend.spec.ts tests/unit/recordActions.spec.ts tests/unit/appQuery.spec.ts tests/unit/example-scenarios.spec.ts tests/unit/productWords.spec.ts
if [[ $E2E == 1 && $EMULATOR == 1 ]]; then
  groups=(modules on-the-phone sync)
  [[ $SCREENS == 1 ]] && groups=() # no names: every group
  step 'phone on the emulator'; try on_the_emulator "${groups[@]}"
fi
if [[ ${#FAILED[@]} -gt 0 ]]; then
  printf '\nFailed:\n'; printf '  %s\n' "${FAILED[@]}"
  exit 1
fi
printf '\nThe example Tasks module is green%s.\n' "$([[ $GENERATED == 1 ]] && echo ' (generated)' || true)"
if [[ $GENERATED == 0 && $FIXTURE == 0 && $E2E == 1 && $EMULATOR == 1 && $EXAMPLE_CLEAN == 1 ]]; then
  mkdir -p "$STAMPS" && date -Is > "$STAMPS/$TREE"
fi
