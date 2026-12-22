#!/usr/bin/env bash
# Lingkungan uji terisolasi untuk `web-check` (tool lokal pemeriksa UI).
#   scripts/web-check-env.sh start|stop|status
# - Memakai database *_test (di-reset + seed data PALSU setiap start) — tidak menyentuh DB utama.
# - Port 8768, tanpa efek samping luar. Jangan dijalankan bersamaan dengan `php artisan test` (sama-sama memakai DB test).
set -eu
ROOT="$(cd "$(dirname "$0")/.." && pwd)"; PORT=8768
PID=/tmp/eservis-webcheck.pid; LOG=/tmp/eservis-webcheck.log
export DB_DATABASE=eservis_tpwf_test APP_ENV=local APP_DEBUG=false
case "${DB_DATABASE}" in *_test) ;; *) echo "menolak: DB bukan *_test"; exit 1;; esac
case "${1:-}" in
  start)
    cd "$ROOT"
    php artisan migrate:fresh --seed --force >/dev/null
    nohup php artisan serve --host=127.0.0.1 --port=$PORT >"$LOG" 2>&1 &
    echo $! >"$PID"
    for _ in $(seq 1 30); do curl -fsS -o /dev/null "http://127.0.0.1:$PORT/login" && exit 0; sleep 0.5; done
    echo "server tidak naik, lihat $LOG"; exit 1 ;;
  stop)
    [ -f "$PID" ] && kill "$(cat "$PID")" 2>/dev/null || true
    pkill -f "php -S 127.0.0.1:$PORT" 2>/dev/null || true
    rm -f "$PID" ;;
  status) curl -fsS -o /dev/null "http://127.0.0.1:$PORT/login" && echo up || echo down ;;
  *) echo "pakai: $0 start|stop|status"; exit 2 ;;
esac
