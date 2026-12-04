#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."

PORT="${PORT:-8098}"
LOG="$(mktemp)"
COOKIES="$(mktemp)"
RESET_COOKIES="$(mktemp)"
LOGIN_PAGE="$(mktemp)"
DASHBOARD="$(mktemp)"
MAIL_LOG="storage/logs/mail.log"

cleanup() {
    if [[ -n "${SERVER_PID:-}" ]]; then
        kill -- "-${SERVER_PID}" 2>/dev/null || kill "$SERVER_PID" 2>/dev/null || true
        wait "$SERVER_PID" 2>/dev/null || true
    fi
    rm -f "$LOG" "$COOKIES" "$RESET_COOKIES" "$LOGIN_PAGE" "$DASHBOARD"
}
trap cleanup EXIT

setsid env APP_URL="http://127.0.0.1:${PORT}" php artisan bf:serve --port="$PORT" >"$LOG" 2>&1 &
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
grep -qF "Not verified" "$DASHBOARD" || { echo "FAIL: a fresh account was already marked verified" >&2; exit 1; }

verify_url="$(grep -o 'http[^ ]*/email/verify/[a-f0-9]*?email=[^ ]*' "$MAIL_LOG" | tail -1)"
[[ -n "$verify_url" ]] || { echo "FAIL: no verification link was written to the mail log" >&2; exit 1; }

status="$(curl -s -o /dev/null -b "$COOKIES" -w '%{http_code}' "$verify_url")"
[[ "$status" == "302" ]] || { echo "FAIL: email verification returned ${status}" >&2; exit 1; }

status="$(curl -s -o "$DASHBOARD" -b "$COOKIES" -w '%{http_code}' "${base}/dashboard")"
[[ "$status" == "200" ]] || { echo "FAIL: /dashboard after verification returned ${status}" >&2; exit 1; }
grep -qF "Verified" "$DASHBOARD" || { echo "FAIL: the dashboard did not show the verified email" >&2; exit 1; }

status="$(curl -s -o "$LOGIN_PAGE" -c "$RESET_COOKIES" -w '%{http_code}' "${base}/forgot-password")"
[[ "$status" == "200" ]] || { echo "FAIL: /forgot-password returned ${status}" >&2; exit 1; }

token="$(grep -o 'name="_token" value="[a-f0-9]*"' "$LOGIN_PAGE" | head -1 | sed 's/.*value="//;s/"$//')"
status="$(curl -s -o /dev/null -b "$RESET_COOKIES" -c "$RESET_COOKIES" -w '%{http_code}' -X POST "${base}/forgot-password" \
    --data-urlencode "_token=${token}" \
    --data-urlencode "email=${email}")"
[[ "$status" == "302" ]] || { echo "FAIL: requesting a reset link returned ${status}" >&2; exit 1; }

reset_url="$(grep -o 'http[^ ]*/reset-password/[a-f0-9]*?email=[^ ]*' "$MAIL_LOG" | tail -1)"
[[ -n "$reset_url" ]] || { echo "FAIL: no reset link was written to the mail log" >&2; exit 1; }

status="$(curl -s -o "$LOGIN_PAGE" -b "$RESET_COOKIES" -w '%{http_code}' "$reset_url")"
[[ "$status" == "200" ]] || { echo "FAIL: the reset form returned ${status}" >&2; exit 1; }
grep -qF "Choose a new password" "$LOGIN_PAGE" || { echo "FAIL: the reset form did not render" >&2; exit 1; }

csrf="$(grep -o 'name="_token" value="[a-f0-9]*"' "$LOGIN_PAGE" | head -1 | sed 's/.*value="//;s/"$//')"
reset_token="$(grep -o 'name="token" value="[a-f0-9]*"' "$LOGIN_PAGE" | head -1 | sed 's/.*value="//;s/"$//')"
[[ "${#reset_token}" == "64" ]] || { echo "FAIL: the reset form lost the token" >&2; exit 1; }

status="$(curl -s -o /dev/null -b "$RESET_COOKIES" -c "$RESET_COOKIES" -w '%{http_code}' -X POST "${base}/reset-password" \
    --data-urlencode "_token=${csrf}" \
    --data-urlencode "token=${reset_token}" \
    --data-urlencode "email=${email}" \
    --data-urlencode 'password=tape-memory-99' \
    --data-urlencode 'password_confirmation=tape-memory-99')"
[[ "$status" == "302" ]] || { echo "FAIL: resetting the password returned ${status}" >&2; exit 1; }

curl -s -o "$LOGIN_PAGE" -c "$RESET_COOKIES" "${base}/login"
token="$(grep -o 'name="_token" value="[a-f0-9]*"' "$LOGIN_PAGE" | head -1 | sed 's/.*value="//;s/"$//')"
status="$(curl -s -o /dev/null -b "$RESET_COOKIES" -c "$RESET_COOKIES" -w '%{http_code}' -X POST "${base}/login" \
    --data-urlencode "_token=${token}" \
    --data-urlencode "email=${email}" \
    --data-urlencode 'password=tape-memory-99')"
[[ "$status" == "302" ]] || { echo "FAIL: login with the reset password returned ${status}" >&2; exit 1; }

status="$(curl -s -o "$DASHBOARD" -b "$RESET_COOKIES" -w '%{http_code}' "${base}/dashboard")"
[[ "$status" == "200" ]] || { echo "FAIL: /dashboard after the password reset returned ${status}" >&2; exit 1; }
grep -qF "$email" "$DASHBOARD" || { echo "FAIL: the reset account could not sign in" >&2; exit 1; }

echo "auth smoke test passed on port ${PORT}."
