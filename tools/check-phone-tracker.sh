#!/usr/bin/env bash
# A change to the phone app carries its row in docs/PHONE_PLATFORM.md.
# Usage: tools/check-phone-tracker.sh [base-ref]   (default: the remote's main branch). Skipped when a commit says "Tracker: no change".
set -euo pipefail
cd "$(dirname "$0")/.."
# the remote's main branch, whatever it is called (origin/HEAD, else origin/main or origin/master)
main_branch() { local b; b="$(git symbolic-ref -q --short refs/remotes/origin/HEAD 2>/dev/null)" || b=; for b in $b origin/main origin/master; do git rev-parse -q --verify "$b^{commit}" >/dev/null && { echo "$b"; return; }; done; echo origin/main; }
BASE="${1:-$(main_branch)}"
# --relative: paths from this folder, so a product kept in a folder of a larger repository is checked too
CHANGED="$(git diff --name-only --relative "$BASE"...HEAD; git diff --name-only --relative; git diff --name-only --relative --cached)"
if git log "$BASE"..HEAD --format=%B | grep -qi '^Tracker: no change'; then echo "✓ Tracker: no change (said so)"; exit 0; fi
if printf '%s\n' "$CHANGED" | grep -qE '^phone/' && ! printf '%s\n' "$CHANGED" | grep -q '^docs/PHONE_PLATFORM.md$'; then
  echo "✗ The phone app changed but docs/PHONE_PLATFORM.md did not (say 'Tracker: no change' in a commit if that is right)"; exit 1
fi
echo "✓ The phone tracker moves with the phone app"
