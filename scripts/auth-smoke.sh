#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."

PORT="${PORT:-8098}"
LOG="$(mktemp)"
COOKIES="$(mktemp)"
LOGIN_PAGE="$(mktemp)"
DASHBOARD="$(mktemp)"

cleanup() {
    if [[ -n "${SERVER_PID:-}" ]]; then
        kill -- "-${SERVER_PID}" 2>/dev/null || kill "$SERVER_PID" 2>/dev/null || true
        wait "$SERVER_PID" 2>/dev/null || true
    fi
    rm -f "$LOG" "$COOKIES" "$LOGIN_PAGE" "$DASHBOARD"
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

base="http://127.0.0.1:${PORT}"

status="$(curl -s -o "$LOGIN_PAGE" -c "$COOKIES" -w '%{http_code}' "${base}/login")"
[[ "$status" == "200" ]] || { echo "FAIL: /login returned ${status}" >&2; exit 1; }
grep -qF "Sign in" "$LOGIN_PAGE" || { echo "FAIL: /login did not render the form" >&2; exit 1; }

token="$(grep -o 'name="_token" value="[a-f0-9]*"' "$LOGIN_PAGE" | head -1 | sed 's/.*value="//;s/"$//')"
[[ "${#token}" == "64" ]] || { echo "FAIL: /login did not render a CSRF token" >&2; exit 1; }

status="$(curl -s -o /dev/null -b "$COOKIES" -w '%{http_code}' -X POST "${base}/login" -d 'email=demo@example.com&password=password')"
[[ "$status" == "419" ]] || { echo "FAIL: a POST without a CSRF token returned ${status}" >&2; exit 1; }

status="$(curl -s -o /dev/null -b "$COOKIES" -c "$COOKIES" -w '%{http_code}' -X POST "${base}/login" \
    --data-urlencode "_token=${token}" \
    --data-urlencode 'email=demo@example.com' \
    --data-urlencode 'password=password')"
[[ "$status" == "302" ]] || { echo "FAIL: login returned ${status}" >&2; exit 1; }

status="$(curl -s -o "$DASHBOARD" -b "$COOKIES" -w '%{http_code}' "${base}/dashboard")"
[[ "$status" == "200" ]] || { echo "FAIL: /dashboard returned ${status}" >&2; exit 1; }
grep -qF "demo@example.com" "$DASHBOARD" || { echo "FAIL: /dashboard did not show the signed-in user" >&2; exit 1; }

token="$(grep -o 'name="_token" value="[a-f0-9]*"' "$DASHBOARD" | head -1 | sed 's/.*value="//;s/"$//')"
status="$(curl -s -o /dev/null -b "$COOKIES" -c "$COOKIES" -w '%{http_code}' -X POST "${base}/logout" --data-urlencode "_token=${token}")"
[[ "$status" == "302" ]] || { echo "FAIL: logout returned ${status}" >&2; exit 1; }

status="$(curl -s -o /dev/null -b "$COOKIES" -w '%{http_code}' "${base}/dashboard")"
[[ "$status" == "302" ]] || { echo "FAIL: /dashboard after logout returned ${status}" >&2; exit 1; }

email="smoke-$(date +%s)@example.com"
curl -s -o "$LOGIN_PAGE" -c "$COOKIES" "${base}/register"
token="$(grep -o 'name="_token" value="[a-f0-9]*"' "$LOGIN_PAGE" | head -1 | sed 's/.*value="//;s/"$//')"

status="$(curl -s -o /dev/null -b "$COOKIES" -c "$COOKIES" -w '%{http_code}' -X POST "${base}/register" \
    --data-urlencode "_token=${token}" \
    --data-urlencode 'name=Smoke Tester' \
    --data-urlencode "email=${email}" \
    --data-urlencode 'password=tape-memory-42' \
    --data-urlencode 'password_confirmation=tape-memory-42')"
[[ "$status" == "302" ]] || { echo "FAIL: registration returned ${status}" >&2; exit 1; }

status="$(curl -s -o "$DASHBOARD" -b "$COOKIES" -w '%{http_code}' "${base}/dashboard")"
[[ "$status" == "200" ]] || { echo "FAIL: /dashboard after registration returned ${status}" >&2; exit 1; }
grep -qF "$email" "$DASHBOARD" || { echo "FAIL: the new account was not signed in" >&2; exit 1; }

echo "auth smoke test passed on port ${PORT}."
