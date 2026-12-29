#!/usr/bin/env bash
# tools/guide/check.sh's own test: a repository with a main branch, and one pull request per case.
set -uo pipefail
here="$(cd "$(dirname "$0")" && pwd)"
tmp="$(mktemp -d)"; trap 'rm -rf "$tmp"' EXIT
fail() { echo "✗ $1"; [ -n "${2:-}" ] && echo "$2"; exit 1; }
cd "$tmp" && git init -q -b main && git config user.email t@example.test && git config user.name Test
mkdir -p tools/guide docs/guide docs/help web/src/modules/tasks/pages api/app
cp "$here/../check.sh" tools/guide/check.sh
echo a > docs/guide/1.md; echo a > docs/help/a.md; echo a > web/src/modules/tasks/pages/TasksPage.vue; echo a > api/app/A.php
git add -A && git commit -qm main
# case NAME, then files to change; the commit message is $msg; expect $want (pass|fail) and, on a failure, $says
case_() {
  local name="$1"; shift
  git checkout -q main && git checkout -qb "$name"
  for f in "$@"; do mkdir -p "$(dirname "$f")"; echo "$name" >> "$f"; done
  git add -A && git commit -qm "$msg"
  out="$(bash tools/guide/check.sh main 2>&1)"; rc=$?
  if [ "$want" = pass ] && [ $rc != 0 ]; then fail "$name: should pass" "$out"; fi
  if [ "$want" = fail ]; then [ $rc != 0 ] || fail "$name: should fail" "$out"; grep -qF "$says" <<<"$out" || fail "$name: does not say \"$says\"" "$out"; fi
}
msg=x want=fail says='Code changed but not the guide' case_ code-alone api/app/A.php
msg=x want=pass case_ code-with-guide api/app/A.php docs/guide/1.md
msg=$'Refactor\n\nGuide: no change' want=pass case_ code-said-no-change api/app/A.php
msg=x want=fail says='Screens changed but not their help articles' case_ screen-alone web/src/modules/tasks/pages/TasksPage.vue docs/guide/1.md
msg=x want=pass case_ screen-with-help web/src/modules/tasks/pages/TasksPage.vue docs/guide/1.md docs/help/a.md
msg=$'Spacing\n\nHelp: no change' want=pass case_ screen-said-no-change web/src/modules/tasks/pages/TasksPage.vue docs/guide/1.md
msg=x want=pass case_ docs-only docs/guide/1.md
git checkout -q main && echo plan > docs/IMPLEMENTATION_PLAN.md && echo rows > docs/PROGRESS.md && git add -A && git commit -qm plan
msg=x want=fail says='not its progress tracker row' case_ product-without-tracker api/app/A.php docs/guide/1.md docs/IMPLEMENTATION_PLAN.md
msg=x want=pass case_ product-with-all api/app/A.php docs/guide/1.md docs/IMPLEMENTATION_PLAN.md docs/PROGRESS.md
# a product of one part: its part's files are at its root
one="$tmp/one" && mkdir -p "$one/tools/guide" "$one/docs/guide" "$one/src/modules/tasks/pages" && cd "$one" && git init -q -b main && git config user.email t@example.test && git config user.name Test
cp "$here/../check.sh" tools/guide/check.sh; echo a > docs/guide/1.md; echo a > src/modules/tasks/pages/TasksPage.vue; echo a > docs/help.md
git add -A && git commit -qm main
msg=x want=fail says='Code changed but not the guide' case_ one-part-code-alone src/modules/tasks/pages/TasksPage.vue
msg=x want=fail says='Screens changed but not their help articles' case_ one-part-screen-alone src/modules/tasks/pages/TasksPage.vue docs/guide/1.md
msg=$'Spacing\n\nHelp: no change' want=pass case_ one-part-screen-said src/modules/tasks/pages/TasksPage.vue docs/guide/1.md
msg=x want=pass case_ one-part-tools-only tools/guide/x.sh
# with no base named, the remote's main branch, whatever it is called
git checkout -q main && git branch -q -m main master && git update-ref refs/remotes/origin/master master && git symbolic-ref refs/remotes/origin/HEAD refs/remotes/origin/master
git checkout -qb no-base-named && echo x >> src/modules/tasks/pages/TasksPage.vue && git commit -qam x
out="$(bash tools/guide/check.sh 2>&1)" && fail "no-base-named: should fail against origin/master" "$out"
grep -qF 'Code changed but not the guide' <<<"$out" || fail "no-base-named: does not name the guide" "$out"
# a product kept in a folder of a larger repository: its paths are read from its own folder
big="$tmp/big" && mkdir -p "$big/system/tools/guide" "$big/system/docs/guide" "$big/system/api/app" "$big/old" && cd "$big" && git init -q -b main && git config user.email t@example.test && git config user.name Test
cp "$here/../check.sh" system/tools/guide/check.sh; echo a > system/docs/guide/1.md; echo a > system/api/app/A.php; echo a > old/a.txt
git add -A && git commit -qm main && cd system
msg=x want=fail says='Code changed but not the guide' case_ in-a-folder-code-alone api/app/A.php
msg=x want=pass case_ in-a-folder-with-guide api/app/A.php docs/guide/1.md
msg=x want=pass case_ in-a-folder-other-work ../old/a.txt
echo "✓ code without its guide, screens without their help and a product's plan or tracker left behind fail and are named, in a product of one part too against a main branch of another name and inside a larger repository"
