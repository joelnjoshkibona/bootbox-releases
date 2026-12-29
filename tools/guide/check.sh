#!/usr/bin/env bash
# a change to the code carries its guide, and (when the repository keeps them) its plan step and tracker row.
# a change to a screen carries its help articles, and the help outputs are up to date.
# Usage: tools/guide/check.sh [base-ref]   (default: the remote's main branch). CI runs it on every pull request; run it before you open one.
# A commit line "Guide: no change" or "Help: no change" says why a part is left as it is (a refactor, a test, a fix that
# changes nothing a user reads or does).
set -euo pipefail
cd "$(dirname "$0")/../.."
# the remote's main branch, whatever it is called (origin/HEAD, else origin/main or origin/master)
main_branch() { local b; b="$(git symbolic-ref -q --short refs/remotes/origin/HEAD 2>/dev/null)" || b=; for b in $b origin/main origin/master; do git rev-parse -q --verify "$b^{commit}" >/dev/null && { echo "$b"; return; }; done; echo origin/main; }
BASE="${1:-$(main_branch)}"
# --relative: paths from this folder, so a product kept in a folder of a larger repository is checked too
CHANGED="$(git diff --name-only --relative "$BASE"...HEAD; git diff --name-only --relative; git diff --name-only --relative --cached; git ls-files --others --exclude-standard)"
SAID="$(git log --format=%B "$BASE"..HEAD 2>/dev/null || true)"
changed() { printf '%s\n' "$CHANGED" | grep -qE "$1"; }
said() { printf '%s\n' "$SAID" | grep -qi "^$1: no change"; }
fail=0
# the repository's own guide: Bootbox's, or in a product its build guide (Bootbox's is in docs/bootbox/ there). Kept
# without its slash, as a product made from Bootbox points Bootbox's paths docs/guide/… at docs/bootbox/guide/…
GUIDE=docs/guide

# the code: each part's folder; a product of one part has that part's files at its root, so there it is every file but
# the docs, the tools and the files at the root
if [ -d api ] || [ -d web ] || [ -d phone ]; then CODE='^(api|web|phone)/'; else CODE='^[^/]+/' ; fi
code_changed() { printf '%s\n' "$CHANGED" | grep -E "$CODE" | grep -qvE '^(docs|tools)/'; }
if code_changed; then
  # the plan and the tracker, when the repository keeps them (a product's docs/IMPLEMENTATION_PLAN.md, docs/PROGRESS.md)
  for need in "docs/IMPLEMENTATION_PLAN.md|its implementation plan step" "docs/PROGRESS.md|its progress tracker row"; do
    file="${need%%|*}"; what="${need#*|}"
    if [ -f "$file" ] && ! changed "^$file\$"; then echo "✗ Code changed but not $what ($file)"; fail=1; fi
  done
  if [ -d "$GUIDE" ] && ! changed "^$GUIDE/" && ! said Guide; then
    echo "✗ Code changed but not the guide ($GUIDE): update the chapter that explains it, or say why not with a line \"Guide: no change\" in a commit message"; fail=1
  fi
fi

# a screen: a web page, or a phone screen or sheet
if changed '^((web/)?src/modules/[^/]+/pages/|(phone/)?ui/src/modules/[^/]+/(screens|sheets)/)' && ! changed '^(docs/help/|(api/)?app/Modules/[^/]+/[^/]+/[^/]+/Help/)' && ! said Help; then
  echo "✗ Screens changed but not their help articles (docs/help/, or the module's Help/): update them, or say why not with a line \"Help: no change\" in a commit message"; fail=1
fi
if [ -f tools/help/build.js ] && changed '^(docs/help/|tools/help/|(api/)?app/Modules/[^/]+/[^/]+/[^/]+/Help/)'; then
  node tools/help/build.js --check || fail=1
fi

# a product's build guide: its page is made from its chapters (tools/guide/build.py), so it must be rebuilt with them
if [ -f tools/guide/build.py ] && [ -d "$GUIDE/chapters" ]; then
  page="$(mktemp)"; cp "$GUIDE/index.html" "$page" 2>/dev/null || true
  python3 tools/guide/build.py >/dev/null
  if ! cmp -s "$page" "$GUIDE/index.html"; then echo "✗ $GUIDE/index.html was out of date with its chapters; it is rebuilt now: commit it"; fail=1; fi
  rm -f "$page"
fi

# the agents and the guide builder a new product gets are the kit's, when the kit is cloned beside Bootbox
records=tools/new-product/templates/records; kit="${KIT_DIR:-../platform-shell-kit}"
if [ -d "$records" ] && [ -d "$kit/templates/agents" ]; then
  for pair in "$records/.claude/agents|$kit/templates/agents" "$records/tools/guide/build.py|$kit/tools/guide/build.py"; do
    if ! diff -rq "${pair%%|*}" "${pair#*|}" >/dev/null; then
      echo "✗ ${pair%%|*} differs from the kit's ${pair#*|}: copy the kit's again (cp -r), or change the kit first"; fail=1
    fi
  done
fi

# every path Bootbox's guide names is there (a product has its own guide, and not this check)
if [ -f tools/guide/paths.py ] && changed '^(docs/guide/|tools/guide/paths\.py$)|^(api|web|phone|tools)/'; then
  python3 tools/guide/paths.py | grep -v '^✓' || true
  python3 tools/guide/paths.py >/dev/null || fail=1
fi

# the kit's glossary kept in Bootbox (tools/glossary/kit.json) is the kit's, when the kit is cloned beside it
if [ -f tools/glossary/build.mjs ]; then
  node tools/glossary/build.mjs --check || fail=1
fi

if [ "$fail" = 0 ]; then echo "✓ The guide and the help move with the code"; fi
exit $fail
