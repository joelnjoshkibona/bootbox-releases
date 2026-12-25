#!/usr/bin/env bash
# The API's tests on MySQL 8, as production runs, on a private server of its own: a new data folder in a temp folder, a
# free port from 3417 up (never a MySQL already running here, which belongs to other work), stopped and removed at the
# end. The normal suite runs on SQLite, which cannot show what only MySQL does (an UPDATE that changes nothing counts
# 0 rows unless the connections ask for the rows found).
#
#   scripts/test-mysql.sh                      the Feature suite on MySQL, in 4 processes (phpunit.mysql.xml)
#   scripts/test-mysql.sh --filter=ListExport  some of it, in one process; any other Pest options pass on
#
# Needs mysqld (8.0) and mysqladmin. Without them it says so and stops with success, so a machine without MySQL can
# still run every job. MYSQL_TEST_PORT picks the port; MYSQLD picks the server binary.
set -euo pipefail
cd "$(dirname "$0")/.."

MYSQLD=${MYSQLD:-$(command -v mysqld || { [[ -x /usr/sbin/mysqld ]] && echo /usr/sbin/mysqld; } || true)}
if [[ ! -x "$MYSQLD" ]] || ! command -v mysqladmin >/dev/null; then
  echo "Skipped: no mysqld or mysqladmin here, so the tests on MySQL did not run."
  exit 0
fi

TMP=$(mktemp -d "${TMPDIR:-/tmp}/bootbox-mysql.XXXXXX")
SOCK="$TMP/mysql.sock"
started=
cleanup() {
  [[ -n "$started" ]] && mysqladmin -S "$SOCK" -u root shutdown >/dev/null 2>&1 || true
  for f in "${XDG_CACHE_HOME:-$HOME/.cache}/test-ports"/*; do # this script's port reservation, below
    [[ -f "$f" && "$(cat "$f" 2>/dev/null)" == "$$" ]] && rm -f -- "$f"
  done
  rm -rf "$TMP"
}
trap cleanup EXIT

# The first port free here, reserved for this script in ~/.cache/test-ports as the tests' ports.ts and tools/ci/run.py
# do, so two runs started together never take the same one. A port the runner reserved (MYSQL_TEST_PORT) is used as it is.
PORT=${MYSQL_TEST_PORT:-$(python3 - "$$" 3417 <<'PY'
import os, socket, sys
owner, port = sys.argv[1], int(sys.argv[2])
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
while not (reserve(port) and free(port)):
    port += 100
print(port)
PY
)}

echo "MySQL: $("$MYSQLD" --version | sed 's/^.*Ver //') on 127.0.0.1:$PORT, data in $TMP"
"$MYSQLD" --no-defaults --initialize-insecure --datadir="$TMP/data" --user="$(whoami)" --log-error="$TMP/init.log"
# small and fast: a test server keeps nothing worth a flush to disk
"$MYSQLD" --no-defaults --datadir="$TMP/data" --user="$(whoami)" --port="$PORT" --bind-address=127.0.0.1 \
  --socket="$SOCK" --mysqlx=OFF --pid-file="$TMP/mysqld.pid" --log-error="$TMP/mysqld.log" --skip-log-bin \
  --innodb-buffer-pool-size=256M --innodb-flush-log-at-trx-commit=0 --innodb-doublewrite=OFF --max-connections=200 &
started=1
for _ in $(seq 60); do
  mysqladmin -S "$SOCK" -u root ping >/dev/null 2>&1 && break
  sleep 1
done
mysqladmin -S "$SOCK" -u root ping >/dev/null || { cat "$TMP/mysqld.log"; exit 1; }

# phpunit.mysql.xml leaves the host, port and account to the shell
export DB_HOST=127.0.0.1 DB_PORT=$PORT DB_USERNAME=root DB_PASSWORD=
export LOGS_DB_HOST=127.0.0.1 LOGS_DB_PORT=$PORT LOGS_DB_USERNAME=root LOGS_DB_PASSWORD=
php artisan config:clear >/dev/null # a cached configuration would keep the SQLite databases
# Pest itself: `php artisan test` always runs phpunit.xml, whatever configuration it is given
if [[ $# -eq 0 ]]; then
  vendor/bin/pest --configuration=phpunit.mysql.xml --testsuite=Feature --parallel --processes=4
else
  vendor/bin/pest --configuration=phpunit.mysql.xml "$@"
fi
