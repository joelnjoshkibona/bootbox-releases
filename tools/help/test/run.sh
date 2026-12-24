#!/usr/bin/env bash
# The help tool's own test: a broken article fails the build and is named; --check fails on a missing picture and
# on an output that is out of date. (A marker whose element is missing is checked with --app against the running app.)
set -uo pipefail
cd "$(dirname "$0")"
tmp="$(mktemp -d)"; trap 'rm -rf "$tmp"' EXIT
fail() { echo "✗ $1"; [ -n "${2:-}" ] && echo "$2"; exit 1; }

out="$(node ../build.js --articles articles --out "$tmp/a" 2>&1)" && fail "a related id that is not an article did not fail the build"
grep -qF 'related "no-such-article" is not an article' <<<"$out" || fail "the failure does not name the broken related id:" "$out"

node ../build.js --articles missing-shot --out "$tmp/b" >/dev/null 2>&1
out="$(node ../build.js --articles missing-shot --out "$tmp/b" --check 2>&1)" && fail "a missing picture did not fail --check"
grep -qF 'no-picture.md shot 1 (desktop, light): no screenshot yet' <<<"$out" || fail "the failure does not name the missing picture:" "$out"

mkdir -p "$tmp/c/shots" && touch "$tmp/c/shots/no-picture-1__desktop-light.png" "$tmp/c/shots/no-picture-1__desktop-dark.png"
node ../build.js --articles missing-shot --out "$tmp/c" >/dev/null 2>&1 || fail "a complete article did not build"
node ../build.js --articles missing-shot --out "$tmp/c" --check >/dev/null 2>&1 || fail "--check failed on outputs that are up to date"
echo '[]' > "$tmp/c/help.json"
out="$(node ../build.js --articles missing-shot --out "$tmp/c" --check 2>&1)" && fail "an out-of-date help.json did not fail --check"
grep -qF 'help.json is out of date' <<<"$out" || fail "the failure does not name help.json:" "$out"
echo "✓ broken articles, missing pictures and stale outputs fail the build and are named"
