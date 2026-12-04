#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."

PORT="${PORT:-8097}"
LOG="$(mktemp)"
BODY="$(mktemp)"

cleanup() {
    if [[ -n "${SERVER_PID:-}" ]]; then
        kill -- "-${SERVER_PID}" 2>/dev/null || kill "$SERVER_PID" 2>/dev/null || true
        wait "$SERVER_PID" 2>/dev/null || true
    fi
    rm -f "$LOG" "$BODY"
}
trap cleanup EXIT

setsid php artisan bf:serve --port="$PORT" >"$LOG" 2>&1 &
SERVER_PID=$!

for _ in $(seq 1 40); do
    if curl -fsS "http://127.0.0.1:${PORT}/health" >/dev/null 2>&1; then
        break
    fi
    sleep 0.15
done

curl -fsS "http://127.0.0.1:${PORT}/" -o "$BODY"
grep -qF "This page is Brainfuck" "$BODY" \
    || { echo "FAIL: bf:serve did not render the landing page" >&2; exit 1; }

status="$(curl -s -o /dev/null -w '%{http_code}' "http://127.0.0.1:${PORT}/health")"
[[ "$status" == "200" ]] \
    || { echo "FAIL: /health returned ${status} via bf:serve" >&2; exit 1; }

echo "bf:serve smoke test passed on port ${PORT}."
