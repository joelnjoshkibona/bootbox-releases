#!/usr/bin/env bash
# the native side of the phone app, as one hash. A bundle update replaces only the app's Laravel files; anything
# that ends up in native code or Android resources needs an APK. scripts/release.sh records this hash with every APK in
# release-shell.json and refuses --bundle once it has changed:
#   - nativephp.lock (the PHP runtime) and the installed nativephp/* and blutrixx/* packages (composer.lock: plugins);
#   - config/nativephp.php (permissions, app id) and any splash config (config/*splash*.php);
#   - google-services.json (push), resources/animations (the native splash), public/icon.png and public/splash*.png.
# A product with other native inputs adds them here. --list prints what is hashed.
set -euo pipefail
cd "$(dirname "$0")/.."
{
  python3 - <<'PY'
import json, os
lock = json.load(open("composer.lock")) if os.path.exists("composer.lock") else {}
for p in sorted(lock.get("packages", []), key=lambda p: p["name"]):
    if p["name"].startswith(("nativephp/", "blutrixx/")):
        print(p["name"], p.get("version"), (p.get("dist") or {}).get("reference") or (p.get("source") or {}).get("reference"))
PY
  for f in nativephp.lock config/nativephp.php config/*splash*.php google-services.json public/icon.png public/splash*.png; do
    [ -f "$f" ] && printf '%s %s\n' "$f" "$(sha256sum "$f" | cut -d' ' -f1)"
  done
  find resources/animations -type f 2>/dev/null | sort | while read -r f; do printf '%s %s\n' "$f" "$(sha256sum "$f" | cut -d' ' -f1)"; done
} | if [ "${1:-}" = "--list" ]; then cat; else sha256sum | cut -c1-16; fi
