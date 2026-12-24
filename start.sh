#!/usr/bin/env bash
# Runs Bootbox on this machine, whichever parts this folder has:
#   the API: the server, its queue worker, scheduler and logs (and Mailpit for its mail);
#   the web app: its dev server, pointed at the API;
#   the phone app: its screens in a browser (and, when its data is on the phone, the phone's own Laravel).
# Ctrl+C stops all of it. Ports come from .devhost.env when there is one (devhost stack init bootbox.dev $(pwd)).
#   PARTS=api,web ./start.sh   runs only those parts
#   PHONE_API_URL=https://…/api ./start.sh   points the phone's screens at another server instead of the local API
cd "$(dirname "$0")"

# ── Which parts are here: each in its folder, or at the root when it is the product's only part ──
PHONE_DIR=""
for d in phone */; do d=${d%/}; [[ -f "$d/ui/package.json" && -f "$d/artisan" ]] && { PHONE_DIR=$d; break; }; done
[[ -z "$PHONE_DIR" && -f ui/package.json && -f artisan ]] && PHONE_DIR=.
API_DIR=""
if [[ -f api/artisan ]]; then API_DIR=api; elif [[ -f artisan && "$PHONE_DIR" != . ]]; then API_DIR=.; fi
WEB_DIR=""
if [[ -f web/package.json ]]; then WEB_DIR=web; elif [[ -f package.json && -f vite.config.ts && -d src && ! -f artisan ]]; then WEB_DIR=.; fi

want() { [[ -z "$PARTS" || ",$PARTS," == *",$1,"* ]]; }
want api || API_DIR=""
want web || WEB_DIR=""
want phone || PHONE_DIR=""
[[ -n "$API_DIR$WEB_DIR$PHONE_DIR" ]] || { echo "Nothing to run here: no api, web or phone app found${PARTS:+ (PARTS=$PARTS)}"; exit 1; }

# a part's .env value (KEY=value; quotes dropped)
env_of() { [[ -f "$1/.env" ]] && sed -n "s/^$2=//p" "$1/.env" | tail -1 | tr -d '"'"'"; }
need_env() { [[ -f "$1/.env" ]] || { echo "No $1/.env yet: cp .env.example .env && php artisan key:generate (in $1)"; exit 1; }; }
[[ -n "$API_DIR" ]] && need_env "$API_DIR"
[[ -n "$PHONE_DIR" ]] && need_env "$PHONE_DIR"

source .devhost.env 2>/dev/null || {
  echo "Note: no .devhost.env -- using the default ports"
  echo "      (devhost stack init bootbox.dev \$(pwd) gives this project its own)"
}

HOST_IP=$(hostname -I 2>/dev/null | awk '{print $1}')
BACKEND_PORT=${DEVHOST_BACKEND_PORT:-8000}
VITE_PORT=${DEVHOST_VITE_PORT:-5173}
PHONE_PORT=${DEVHOST_PHONE_PORT:-5174}
PHONE_LOCAL_PORT=${DEVHOST_PHONE_LOCAL_PORT:-$((BACKEND_PORT + 20))}
MAIL_HTTP=${DEVHOST_MAILPIT_HTTP_PORT:-8025}
MAIL_SMTP=${DEVHOST_MAILPIT_SMTP_PORT:-1025}

# ── Free our ports: a run closed without Ctrl+C leaves artisan serve / vite behind ──
free_port() {
  local pids parents
  # listening sockets only: a browser tab connected to the port is not ours to stop
  pids=$(ss -ltnp 2>/dev/null | awk -v p=":$1" '$4 ~ p"$"' | grep -oP 'pid=\K[0-9]+' | sort -u)
  [[ -z "$pids" ]] && return
  # artisan serve forks a php -S child that holds the port; stop its parent too
  parents=$(ps -o ppid= -p $pids 2>/dev/null | tr -d ' ')
  echo "-> Freeing port $1"
  kill $pids $parents 2>/dev/null
  sleep 0.5
}

cmds=(); names=()
add() { names+=("$1"); cmds+=("$2"); }

# ── The API ──
if [[ -n "$API_DIR" ]]; then
  free_port "$BACKEND_PORT"
  # the shell wins over .env (createImmutable), so nothing is edited
  export APP_URL="http://localhost:${BACKEND_PORT}"
  export APP_PORT="${BACKEND_PORT}"
  export FRONTEND_URL="http://localhost:${VITE_PORT}"
  export SANCTUM_STATEFUL_DOMAINS="localhost,localhost:${VITE_PORT},127.0.0.1,127.0.0.1:${VITE_PORT}"
  # the phone's screens run on their own port: let any local origin call this API (config/cors.php)
  export CORS_ALLOWED_ORIGINS_PATTERN='#^http://(localhost|127\.0\.0\.1)(:\d+)?$#'
  echo "-> API        = http://localhost:${BACKEND_PORT}${HOST_IP:+  (on the network: http://${HOST_IP}:${BACKEND_PORT})}"
  echo "-> Mail       = http://localhost:${MAIL_HTTP}"

  if ! command -v mailpit > /dev/null; then
    echo "-> No mailpit installed: mail goes nowhere you can read it"
  elif pgrep -x mailpit > /dev/null 2>&1; then
    echo "-> Mailpit already running on :${MAIL_SMTP} (SMTP) / :${MAIL_HTTP} (HTTP)"
  else
    echo "-> Starting mailpit on :${MAIL_SMTP} (SMTP) / :${MAIL_HTTP} (HTTP)"   # one shared instance for every project
    mailpit --smtp=":${MAIL_SMTP}" --listen=":${MAIL_HTTP}" > /dev/null 2>&1 &
  fi

  add server "cd $API_DIR && exec php artisan serve --host=localhost --port=$BACKEND_PORT"
  # phones on the same network reach the API here
  [[ -n "$HOST_IP" ]] && add network_server "cd $API_DIR && exec php artisan serve --host=$HOST_IP --port=$BACKEND_PORT"
  add queue "cd $API_DIR && exec php artisan queue:work -v --tries=1 --queue=high,notifications,logs,default --name=bootbox_worker"
  add scheduler "cd $API_DIR && exec php artisan schedule:work"
  add logs "cd $API_DIR && exec php artisan pail --timeout=0 -vv"
fi

# ── The web app: the local API when there is one, otherwise its own .env (VITE_API_URL) ──
if [[ -n "$WEB_DIR" ]]; then
  free_port "$VITE_PORT"
  web_api=${API_DIR:+http://localhost:${BACKEND_PORT}/api}
  echo "-> Web app    = http://localhost:${VITE_PORT}  (API: ${web_api:-VITE_API_URL in its .env})"
  add web "cd $WEB_DIR && ${web_api:+VITE_API_URL=$web_api }exec npx vite --port=$VITE_PORT --strictPort --host"
fi

# ── The phone app's screens in a browser: the local API when there is one, otherwise its server (BOOTBOX_API_URL) ──
if [[ -n "$PHONE_DIR" ]]; then
  free_port "$PHONE_PORT"
  phone_api=${PHONE_API_URL:-${API_DIR:+http://localhost:${BACKEND_PORT}/api}}
  phone_api=${phone_api:-$(env_of "$PHONE_DIR" BOOTBOX_API_URL)}
  mode=$(env_of "$PHONE_DIR" APP_DATA_MODE); mode=${mode:-connected}
  echo "-> Phone app  = http://localhost:${PHONE_PORT}  (API: ${phone_api:-none}; data: $mode)"
  local_proxy=""
  if [[ "$mode" != connected ]]; then
    # its data is on the phone: the phone's own Laravel answers /api/local, as the app's web view does on a phone
    free_port "$PHONE_LOCAL_PORT"
    add phone_local "cd $PHONE_DIR && exec php artisan serve --host=127.0.0.1 --port=$PHONE_LOCAL_PORT"
    local_proxy="E2E_LOCAL_URL=http://127.0.0.1:$PHONE_LOCAL_PORT "
  fi
  add phone "cd $PHONE_DIR/ui && VITE_API_URL=$phone_api VITE_DATA_MODE=$mode ${local_proxy}exec npx vite --port=$PHONE_PORT --strictPort --host"
fi

# ── Run them together. Ctrl+C stops all; one that fails (the queue, when Redis is down) leaves the rest running ──
colors="#93c5fd,#13c5fd,#c4b5fd,#fb7185,#facc15,#4ade80,#f472b6,#fdba74"
exec npx --yes concurrently -c "$colors" --names="$(IFS=,; echo "${names[*]}")" "${cmds[@]}"
