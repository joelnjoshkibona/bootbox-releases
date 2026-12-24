#!/bin/bash
# Usage: composer run deploy [-- --ui|-u | --backend|-b | --all|-a] [--build-only]   (from the api's folder)
# Default (no args): deploys all. --build-only stops before the upload (check what would ship: build.zip).
# Server settings come from the api's .env.deploy (git-ignored; copy .env.deploy.example).
# DEPLOY_TARGET=staging reads .env.deploy.staging instead. SERVER=local rehearses on this machine.
# SKIP_PUSH_CHECK=1 skips asking GitHub that the branch is pushed (it still ships committed code only).
#
# Layout: the api (Laravel) ships with the web app (Vue SPA, built into the API's public/) when the web app sits beside
# it (../web); without one, the api is headless and only --backend deploys. The api is its own folder or the whole
# repository: what ships is the api's folder in git, either way. On the server the API lives in
# $SITE_DIR/system and the SPA is served by it. Never runs db:migrate --fresh (it wipes every table) and never seeds
# the demo organization (DEMO_SEED=false in the server's .env): `db:migrate --seed` only brings the system data
# (permissions, menus, settings) up to date, and runs twice the same. The first install is in docs/guide/11-deploying.md.
set -o pipefail

# ── Configuration ─────────────────────────────────────────────────────────────
cd "$(dirname "$0")/.." || exit 2
# the api's folder inside the repository ("api/" beside the other parts, "" when it is the repository itself)
PREFIX="$(git rev-parse --show-prefix)"
WEB=../web
HAS_WEB=0; [[ -f "$WEB/package.json" ]] && HAS_WEB=1

DEPLOY_ENV_FILE=".env.deploy${DEPLOY_TARGET:+.$DEPLOY_TARGET}"
if [[ ! -f "$DEPLOY_ENV_FILE" ]]; then
  if [[ -f "../$DEPLOY_ENV_FILE" ]]; then
    echo "The deploy settings now live in the api's folder: move ../$DEPLOY_ENV_FILE to $DEPLOY_ENV_FILE"
  else
    echo "Missing $DEPLOY_ENV_FILE -- copy .env.deploy.example and fill it in"
  fi
  exit 2
fi
set -a; source "$DEPLOY_ENV_FILE"; set +a

for v in SERVER SITE_DIR SUPERVISOR QUEUE BACKUP_PREFIX; do
  [[ -n "${!v:-}" ]] || { echo "$v is not set in $DEPLOY_ENV_FILE"; exit 2; }
done
: "${BACKUP_KEEP:=15}" "${WEB_USER:=www:www}" "${SSH_OPTS:=}" "${BRANCH:=main}" "${DB_BACKUP:=}" "${ASSETS_KEEP_DAYS:=14}"
read -r -a SSH_ARGS <<< "$SSH_OPTS"

# ── Mode ──────────────────────────────────────────────────────────────────────
MODE=all; [[ $HAS_WEB == 1 ]] || MODE=backend
BUILD_ONLY=0
for arg in "$@"; do
  case $arg in
    --ui|-u)      MODE=ui ;;
    --backend|-b) MODE=backend ;;
    --all|-a)     MODE=all ;;
    --build-only) BUILD_ONLY=1 ;;
    *)
      echo "Usage: composer run deploy -- [--ui|-u] [--backend|-b] [--all|-a] [--build-only]"
      exit 1 ;;
  esac
done
if [[ $HAS_WEB == 0 && "$MODE" != backend ]]; then
  echo "This product has no web app: only --backend deploys."
  exit 1
fi

# ── Only committed, pushed code goes out ──────────────────────────────────────
# What ships is `git archive` of HEAD, so a local .env, logs, uploads or a stray APK can never reach the server.
[[ "$(git branch --show-current)" == "$BRANCH" ]] || { echo "Switch to $BRANCH first."; exit 1; }
[[ -z "$(git status --porcelain)" ]] || { echo "Commit or stash your changes first: only committed code ships."; exit 1; }
if [[ "${SKIP_PUSH_CHECK:-0}" == 1 ]]; then
  echo "SKIP_PUSH_CHECK=1: not asking GitHub; shipping the committed $BRANCH as it is here."
else
  echo "Checking GitHub that $BRANCH is pushed…"
  timeout 20 git fetch -q origin "$BRANCH" || { echo "GitHub did not answer within 20 s. Try again, or run SKIP_PUSH_CHECK=1 composer run deploy to ship the committed $BRANCH without asking."; exit 1; }
  [[ "$(git rev-parse HEAD)" == "$(git rev-parse "origin/$BRANCH")" ]] || { echo "$BRANCH is not the same as origin/$BRANCH: pull or push first."; exit 1; }
fi
VERSION="$(git rev-parse --short HEAD)"

echo "Build started at $(date) — mode=$MODE, $VERSION, target=$SERVER:$SITE_DIR"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
rm -f ./build.zip

# ── Frontend ──────────────────────────────────────────────────────────────────
if [[ "$MODE" == ui || "$MODE" == all ]]; then
  echo "Building frontend at $(date)"
  # Same origin as the API (served from the API's public/); set here so a local web/.env can't leak into the build.
  # Its ~1,300 lines go to a log; they are shown only if the build fails.
  (cd "$WEB" && npm ci --no-audit --no-fund && VITE_API_URL=/api npm run build) > "$STAGE/web-build.log" 2>&1 \
    || { tail -40 "$STAGE/web-build.log"; echo "The web build failed (above): nothing was uploaded."; exit 1; }
  echo "Frontend built at $(date)"
fi

# ── Zip: the dist alone (ui), or the API from git with the dist in public/ (backend, all) ──
if [[ "$MODE" == ui ]]; then
  (cd "$WEB/dist" && zip -qr "$OLDPWD/build.zip" .) || exit 1
else
  # from the repository's top: HEAD:<the api's folder> is that folder's own tree, at the root of the archive
  git -C "$(git rev-parse --show-toplevel)" archive "HEAD${PREFIX:+:${PREFIX%/}}" | tar -x -C "$STAGE" || exit 1
  [[ "$MODE" == all ]] && cp -r "$WEB/dist/." "$STAGE/public/"
  echo "$VERSION" > "$STAGE/VERSION"
  (cd "$STAGE" && zip -qr "$OLDPWD/build.zip" .) || exit 1
fi
echo "Zipped at $(date): build.zip, $(du -h build.zip | cut -f1)"

if [[ "$BUILD_ONLY" == 1 ]]; then
  echo "Build only: nothing uploaded. Inspect it with: unzip -l build.zip"
  exit 0
fi

# ── Deploy ────────────────────────────────────────────────────────────────────
# The server's steps, written out first and checked here: a mistake stops the deploy before anything is uploaded.
REMOTE_SCRIPT=$(cat << EOF
  set -o pipefail
  echo "Deploy started at \$(date) — mode=$MODE, $VERSION"
  cd "$SITE_DIR" || exit 1
  mkdir -p backups system
  SYSTEM_FILE="$SITE_DIR/backups/$BACKUP_PREFIX-$MODE-\$(date +%Y%m%d_%H%M%S)-$VERSION.zip"
  cp build.zip "\$SYSTEM_FILE"
  echo "Kept the upload as \$SYSTEM_FILE"
  # Keep the BACKUP_KEEP most recent uploads (across all modes): rolling back is unzipping one of them again.
  ls -t "$SITE_DIR"/backups/*.zip 2>/dev/null | tail -n +$((BACKUP_KEEP + 1)) | xargs -r rm -f
  FIRST=0; [[ -f "$SITE_DIR/system/.env" ]] || FIRST=1

  if [[ "$MODE" != ui && \$FIRST == 0 ]]; then
    cd "$SITE_DIR/system"
    # No cached config: the site's .env is the one place its settings live, so a stale cache can never hide a change.
    rm -f bootstrap/cache/config.php
    php artisan down --retry=15 || true
    "$SUPERVISOR" stop "$QUEUE"
    # The databases first: a migration that goes wrong is undone from this dump.
    if [[ -n "\$DB_BACKUP" ]]; then
      eval "\$DB_BACKUP" || { echo "Database backup failed: stopping before any change."; php artisan up; "$SUPERVISOR" start "$QUEUE"; exit 1; }
      echo "Databases backed up at \$(date)"
    else
      echo "No DB_BACKUP set: migrating without a fresh database dump."
    fi
  fi

  # Old asset files stay (open tabs on the previous build still fetch their on-demand editor and icons);
  # those not refreshed for ASSETS_KEEP_DAYS days are pruned. index.html and app.js/app.css are always replaced.
  if [[ "$MODE" == ui ]]; then
    unzip -qo "\$SYSTEM_FILE" -d "$SITE_DIR/system/public/"
  else
    unzip -qo "\$SYSTEM_FILE" -d "$SITE_DIR/system/"
    # Unzipping only adds: a code file the build no longer has (deleted, renamed, a moved module) would stay and still
    # load, so code folders keep exactly the build's files. .env, storage/, vendor/, bootstrap/cache and public/ are left.
    if [[ \$FIRST == 0 ]]; then
      cd "$SITE_DIR/system"
      unzip -Z1 "\$SYSTEM_FILE" | grep -v '/\$' | sort > "$SITE_DIR/backups/.shipped"
      find app bootstrap config database lang resources routes tests packages -type f -not -path 'bootstrap/cache/*' 2>/dev/null | sort \
        | comm -23 - "$SITE_DIR/backups/.shipped" > "$SITE_DIR/backups/.stale"
      if [[ -s "$SITE_DIR/backups/.stale" ]]; then
        echo "Removing \$(wc -l < "$SITE_DIR/backups/.stale") file(s) the build no longer has:"; head -20 "$SITE_DIR/backups/.stale"
        xargs -d '\n' rm -f < "$SITE_DIR/backups/.stale"
        find app config database lang resources routes tests packages -type d -empty -delete 2>/dev/null
      fi
      rm -f "$SITE_DIR/backups/.shipped" "$SITE_DIR/backups/.stale"
    fi
  fi
  find "$SITE_DIR/system/public/assets" -type f -mtime +$ASSETS_KEEP_DAYS -delete 2>/dev/null
  chown "$WEB_USER" -R "$SITE_DIR/system/"

  if [[ "$MODE" != ui ]]; then
    cd "$SITE_DIR/system"
    # install, not update: production gets exactly the versions in composer.lock that the tests ran against.
    # The first upload has no .env yet, and package discovery boots the app (which reads the database): skip scripts then.
    NO_SCRIPTS=""; [[ \$FIRST == 1 ]] && NO_SCRIPTS="--no-scripts"
    composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-progress -q \$NO_SCRIPTS || exit 1
    echo "Composer installed at \$(date)"
  fi

  if [[ \$FIRST == 1 ]]; then
    echo "First upload: $SITE_DIR/system/.env does not exist yet. Finish the first install (docs/guide/11-deploying.md), then deploy again."
    exit 0
  fi

  if [[ "$MODE" != ui ]]; then
    # Two lines per module seeder are noise: keep the migrations and any error, drop the seeder lines.
    php artisan db:migrate --seed 2>&1 | grep -vE "Seeder |^\s*\$" ; [[ \${PIPESTATUS[0]} == 0 ]] || exit 1
    php artisan optimize:clear
    php artisan storage:link >/dev/null 2>&1 || true
    # artisan ran as the SSH user: hand storage and the bootstrap cache back to the web user (the scheduler writes there).
    chown "$WEB_USER" -R "$SITE_DIR/system/storage" "$SITE_DIR/system/bootstrap/cache"
    php artisan queue:restart
    "$SUPERVISOR" start "$QUEUE"
    # The app must reach its database before the site comes back.
    php artisan tinker --execute="DB::select('select 1'); echo 'database ok';" || { echo "The app cannot reach its database: the site stays down."; exit 1; }
    php artisan bootbox:developer-password --check || { echo "The developer account is not set up: the site stays down. Do the above in \$PWD, then run php artisan up."; exit 1; }
    php artisan up
    echo "Migrated, seeded the system data and cleared the caches at \$(date)"
  fi

  echo "$VERSION" > "$SITE_DIR/VERSION"
  echo "Deploy complete at \$(date): $VERSION"
EOF
)
bash -n <<< "$REMOTE_SCRIPT" || { echo "The server script has a syntax error (above): nothing was uploaded."; exit 1; }

# SERVER=local runs the same steps on this machine (a rehearsal, or a staging copy on one box). DB_BACKUP travels as a
# variable and is expanded on the server.
DB_BACKUP_Q=$(printf '%q' "$DB_BACKUP")
remote() { if [[ "$SERVER" == local ]]; then DB_BACKUP="$DB_BACKUP" bash -s; else ssh "${SSH_ARGS[@]}" "$SERVER" "DB_BACKUP=$DB_BACKUP_Q bash -s"; fi; }
echo "Uploading to server at $(date)"
if [[ "$SERVER" == local ]]; then mkdir -p "$SITE_DIR" && cp ./build.zip "$SITE_DIR/build.zip"; else rsync -azP -e "ssh ${SSH_OPTS}" ./build.zip "$SERVER:$SITE_DIR/build.zip"; fi || exit 1
remote <<< "$REMOTE_SCRIPT"
STATUS=$?
[[ $STATUS == 0 ]] && echo "Deployed $VERSION at $(date)" || echo "Deploy FAILED ($STATUS). The site may still show 'Service unavailable': ssh in and run php artisan up in $SITE_DIR/system once fixed."
exit $STATUS
