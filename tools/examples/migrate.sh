#!/usr/bin/env bash
# new_product.py --migrate carries a product made from an older Bootbox across to this one:
#
#   bash tools/examples/migrate.sh [OLD_COMMIT]     (default: the last commit before the parts became complete projects)
#
# The old commit's own generator makes products (a full one, the phone app alone, the web app alone, and a full one
# that keeps its phone app as MOBILE_APP/, and a phone app alone kept in MOBILE_APP/ of a web product's repository), each with a module of its own in each app that imports the old shared
# package. Each is migrated to HEAD (commit first; to an annotated tag naming it, as a release is) and must then hold exactly the files of a product made at HEAD, plus
# its own module, moved with the folders and its imports rewritten; Bootbox's files with the same contents as a product
# made at HEAD (apart from those the product owns or regenerates); kit.json naming HEAD; and no conflict. --dry-run
# writes nothing.
set -euo pipefail
ROOT="$(git -C "$(dirname "$0")" rev-parse --show-toplevel)"
OLD="${1:-d84c3d40}"
HEAD_SHA="$(git -C "$ROOT" rev-parse HEAD)"
# a release is an annotated tag: the products go up to one that names HEAD (an object of its own, with no ref: nothing
# else sees it), and kit.json must then name the commit, never the tag
HEAD_TAG="$(printf 'object %s\ntype commit\ntag migrate-check\ntagger examples <examples@localhost> 0 +0000\n\nHEAD, as a release names it\n' "$HEAD_SHA" | git -C "$ROOT" mktag)"
TMP="$(mktemp -d "$(dirname "$ROOT")/.bootbox-migrate-XXXXXX")"
cleanup() {
  if [[ -n "${EXAMPLE_KEEP:-}" ]]; then printf '\nKept (EXAMPLE_KEEP): %s\n' "$TMP"; return; fi
  git -C "$ROOT" worktree remove --force "$TMP/old" >/dev/null 2>&1 || true
  git -C "$ROOT" worktree remove --force "$TMP/new" >/dev/null 2>&1 || true
  rm -rf -- "$TMP"
}
trap cleanup EXIT
step() { printf '\n== %s\n' "$1"; }
fail() { echo "$*" >&2; exit 1; }
git -C "$ROOT" worktree add --detach "$TMP/old" "$OLD" >/dev/null
git -C "$ROOT" worktree add --detach "$TMP/new" HEAD >/dev/null

COMMON=(--name "Example Tasks" --slug example-tasks --accent blue --app-id com.example.tasks --data-mode connected)
SWITCHES=(--approvals on --reports on --announcements on --phone-releases on)
args_for() {  # the answers each set of parts needs
  case "$1" in
    full) echo "--parts api,web,phone ${SWITCHES[*]}" ;;
    phone) echo "--parts phone --api-url https://api.example.com/api" ;;
    web) echo "--parts web --api-url https://api.example.com/api" ;;
  esac
}
make() {  # make <generator worktree> <kind> <folder>
  # shellcheck disable=SC2046
  (cd "$1" && python3 tools/new-product/new_product.py "${COMMON[@]}" $(args_for "$2") --to "$3" </dev/null >/dev/null)
}
commit() { git -C "$1" add -A && git -C "$1" -c user.name=examples -c user.email=examples@localhost commit -qm "$2"; }

check() {  # check <kind> <phone folder in the old product> [--path OLD=NEW]
  local kind="$1" phone="$2"; shift 2
  local p="$TMP/$kind${1:+-own}" f="$TMP/$kind-fresh${1:+-own}" outer=''
  if [[ -n "${INSIDE:-}" ]]; then  # kept in MOBILE_APP/ of a web product's repository, a product of its own
    outer="$TMP/$kind-inside"; p="$outer/MOBILE_APP"; f="$TMP/$kind-fresh-inside"
  fi
  step "$kind${1:+ ($*)}${outer:+ (in MOBILE_APP/ of a web product)}: made at $OLD, migrated to HEAD"
  if [[ -n "$outer" ]]; then make "$TMP/old" web "$outer" && git -C "$outer" init -q; fi
  make "$TMP/old" "$kind" "$p"
  if [[ -n "$outer" ]]; then rm -rf "$p/.git"; else git -C "$p" init -q; fi  # inside: a folder of the outer repository
  # the product's own module in each app, importing the old shared package
  local web_mod phone_mod
  case "$kind" in
    full) web_mod="web/src/modules/orders"; phone_mod="$phone/resources/spa/src/modules/orders" ;;
    phone) phone_mod="resources/spa/src/modules/orders" ;;
    web) web_mod="src/modules/orders" ;;
  esac
  if [[ "$phone" != mobile && -n "${phone_mod:-}" ]]; then mv "$p/mobile" "$p/$phone"; fi
  for m in ${web_mod:-} ${phone_mod:-}; do
    mkdir -p "$p/$m"
    printf "import { api } from '@bootbox/shared/api'\nimport { emptyPage } from '@bootbox/shared/payload'\n\nexport const listOrders = () => api.get('/orders/list') ?? emptyPage\n" > "$p/$m/api.ts"
  done
  # its own model in the API, naming Bootbox's PHP by the names it had before the kit's words
  if [[ "$kind" == full ]]; then
    mkdir -p "$p/api/app/Modules/Custom/Orders"
    printf '<?php\n\nnamespace App\\Modules\\Custom\\Orders;\n\nuse App\\Modules\\Core\\People\\Users\\UsersModel;\nuse App\\Modules\\Kernel\\Tenancy\\Organizations\\Traits\\BelongsToOrganization;\nuse App\\Modules\\Kernel\\Access\\ApiKeys\\ApiKeysModel;\nuse App\\Modules\\Core\\Approvals\\Requests\\NotificationDeliveriesModel;\n\nclass OrdersModel {}\n' > "$p/api/app/Modules/Custom/Orders/OrdersModel.php"  # glossary: allow (the old names)
  fi
  # and an edit of its own to a Bootbox file that both moves and changes on the way (it must survive the merge)
  local edited=''
  if [[ -n "${phone_mod:-}" ]]; then
    edited="${phone_mod%/src/modules/orders}/src/modules/approvals/screens/RequestPage.vue"
    sed -i '1a // the product: requests open on their history' "$p/$edited"
  fi
  commit "$p" 'made at the old commit, with its own module'

  if [[ -n "$outer" ]]; then  # the outer product first: it migrates and leaves the product inside it alone
    local inner_before; inner_before="$(git -C "$p" ls-files -s | git hash-object --stdin)"
    (cd "$ROOT" && python3 tools/new-product/new_product.py --migrate "$outer/product.json" --upto "$HEAD_TAG" > "$TMP/$kind-outer.report") \
      || { cat "$TMP/$kind-outer.report"; fail "$kind: the outer product's migration left conflicts"; }
    grep -q 'Left alone: MOBILE_APP/' "$TMP/$kind-outer.report" || fail "$kind: the outer report does not name MOBILE_APP/ as left alone"
    [[ -z "$(git -C "$p" status --porcelain -- .)" && "$(git -C "$p" ls-files -s | git hash-object --stdin)" == "$inner_before" ]] \
      || fail "$kind: migrating the outer product changed MOBILE_APP/"
    commit "$outer" 'the outer product migrated'
  fi

  (cd "$ROOT" && python3 tools/new-product/new_product.py --migrate "$p/product.json" --upto "$HEAD_TAG" --dry-run "$@" >/dev/null) || true
  [[ -z "$(git -C "$p" status --porcelain)" ]] || fail "$kind: --dry-run changed the product"
  if ! (cd "$ROOT" && python3 tools/new-product/new_product.py --migrate "$p/product.json" --upto "$HEAD_TAG" "$@" > "$TMP/$kind.report"); then
    cat "$TMP/$kind.report"; fail "$kind: the migration left conflicts"
  fi

  make "$TMP/new" "$kind" "$f"
  python3 - "$p" "$f" "$kind" "$HEAD_SHA" <<'PY'
import json, os, subprocess, sys
p, f, kind, head = sys.argv[1:]
# the product's edit, now in the moved file
edited = {'full': 'phone/ui/src/modules/approvals/screens/RequestPage.vue', 'phone': 'ui/src/modules/approvals/screens/RequestPage.vue'}.get(kind)
tracked = set(subprocess.run(['git', 'ls-files'], cwd=p, capture_output=True, text=True, check=True).stdout.split())
fresh = set()
for d, dirs, files in os.walk(f):
    dirs[:] = [x for x in dirs if x != '.git']
    fresh.update(os.path.relpath(os.path.join(d, x), f) for x in files)
own = {x for x in tracked if '/modules/orders/' in x or x.startswith('api/app/Modules/Custom/Orders/') or x.startswith('src/modules/orders/') or x.startswith('ui/src/modules/orders/')}
lock = lambda x: x.endswith(('.lock', 'package-lock.json'))
problems = []
extra, missing = sorted(tracked - fresh - own), sorted(x for x in fresh - tracked if not lock(x))
if extra: problems.append('files a product made at HEAD does not have: ' + ', '.join(extra[:15]))
if missing: problems.append('files missing: ' + ', '.join(missing[:15]))
want = {'full': ['web/src/modules/orders/api.ts', 'phone/ui/src/modules/orders/api.ts'], 'phone': ['ui/src/modules/orders/api.ts'], 'web': ['src/modules/orders/api.ts']}[kind]
for x in want:
    if x not in tracked:
        problems.append(f'its own module is not at {x}')
    elif '@/app/lib/api' not in open(os.path.join(p, x)).read() or '@bootbox/shared' in open(os.path.join(p, x)).read():
        problems.append(f'{x}: its imports were not rewritten')
if kind == 'full':  # its own PHP names Bootbox's renamed folders by their new names
    php = open(os.path.join(p, 'api/app/Modules/Custom/Orders/OrdersModel.php')).read()
    if 'Kernel\\Users\\Users\\UsersModel' not in php or 'Kernel\\Organizations\\Organizations\\Traits' not in php or 'Core\\Access\\ApiKeys\\ApiKeysModel' not in php or 'Kernel\\Messages\\Notifications\\NotificationDeliveriesModel' not in php:
        problems.append('api/app/Modules/Custom/Orders/OrdersModel.php: its imports of the renamed folders and the modules moved to their tier were not rewritten')
# the product's own files, and what each app's brand step makes from the product's mark, may differ
regen = ('/brand/mark.ts', 'mark.ts', '.lottie')
owned = ('CLAUDE.md', 'README.md', 'kit.json', 'product.json', 'bootbox-files.txt')
# the list of Bootbox's files (the wording tests read only these): Bootbox's, never the product's own module
listed = set(open(os.path.join(p, 'bootbox-files.txt')).read().split()) if os.path.isfile(os.path.join(p, 'bootbox-files.txt')) else set()
made_list = set(open(os.path.join(f, 'bootbox-files.txt')).read().split()) if os.path.isfile(os.path.join(f, 'bootbox-files.txt')) else set()
# the tests that read the list look for it by its own name, never the product's
for x in ('api/tests/Support/BootboxFiles.php', 'tests/Support/BootboxFiles.php', 'web/tests/unit/terms.spec.ts', 'tests/unit/terms.spec.ts'):
    if os.path.isfile(os.path.join(p, x)) and 'bootbox-files.txt' not in open(os.path.join(p, x)).read():
        problems.append(f'{x} does not look for bootbox-files.txt (the product rename reached it)')
if not listed or not made_list:
    problems.append('bootbox-files.txt is missing' + (' after the migration' if not listed else ' from a product made at HEAD'))
if listed & own:
    problems.append('bootbox-files.txt lists the product\'s own module: ' + ', '.join(sorted(listed & own)[:5]))
if listed - tracked:
    problems.append('bootbox-files.txt lists files the product does not have: ' + ', '.join(sorted(listed - tracked)[:5]))
if listed - made_list:  # the product's records, the files the generator writes for it: its own from its first commit
    problems.append('bootbox-files.txt lists files a product made at HEAD has as its own: ' + ', '.join(sorted(listed - made_list)[:5]))
if (made_list - listed) - {x for x in made_list if lock(x) or x.endswith(regen)}:
    problems.append('bootbox-files.txt leaves out Bootbox files: ' + ', '.join(sorted(made_list - listed)[:5]))
for x in sorted(tracked & fresh):
    if x in owned or x.endswith(regen) or lock(x):
        continue
    mine, made = open(os.path.join(p, x), 'rb').read(), open(os.path.join(f, x), 'rb').read()
    if x == edited:
        if mine.replace(b'// the product: requests open on their history\n', b'', 1) != made:
            problems.append(f'{x}: the product\'s edit was not kept beside Bootbox\'s changes')
    elif mine != made:
        problems.append(f'{x} differs from a product made at HEAD')
kit = json.load(open(os.path.join(p, 'kit.json')))
if kit.get('bootbox_commit') != head:
    problems.append(f"kit.json names {kit.get('bootbox_commit')}, not HEAD")
if problems:
    sys.exit(f'{kind}:\n  ' + '\n  '.join(problems[:30]))
print(f'{kind}: {len(tracked)} files, as a product made at HEAD, and its own module carried across')
PY
}

check full mobile
check phone mobile
check web mobile
check full MOBILE_APP --path MOBILE_APP=mobile
INSIDE=1 check phone mobile
step 'every product made at the old commit migrates to a product made at HEAD'
