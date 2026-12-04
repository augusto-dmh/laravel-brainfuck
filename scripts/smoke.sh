#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."

HOST="${HOST:-127.0.0.1}"
PORT="${PORT:-8099}"
BASE="http://${HOST}:${PORT}"
LOG="$(mktemp)"
BODY="$(mktemp)"
HEADERS="$(mktemp)"
DB_FILE="$(mktemp)"
export DB_DATABASE="$DB_FILE"

cleanup() {
    if [[ -n "${SERVER_PID:-}" ]]; then
        kill "${SERVER_PID}" 2>/dev/null || true
        wait "${SERVER_PID}" 2>/dev/null || true
    fi
    rm -f "$LOG" "$BODY" "$HEADERS" "$DB_FILE"
}
trap cleanup EXIT

php artisan migrate --seed >"$LOG" 2>&1 || {
    echo "FAIL: could not migrate and seed the smoke database" >&2
    cat "$LOG" >&2
    exit 1
}

php -S "${HOST}:${PORT}" -t public >"$LOG" 2>&1 &
SERVER_PID=$!

for _ in $(seq 1 40); do
    if curl -fsS "${BASE}/health" >/dev/null 2>&1; then
        break
    fi
    sleep 0.15
done

assert_body() {
    local label="$1" expected="$2" url="$3"
    curl -fsS "$url" -o "$BODY"
    if ! grep -qF "$expected" "$BODY"; then
        echo "FAIL: ${label}: expected '${expected}' in ${url}" >&2
        echo "--- body ---" >&2
        head -c 500 "$BODY" >&2
        exit 1
    fi
    echo "ok: ${label}"
}

assert_body "landing is BF-rendered" "This page is Brainfuck" "${BASE}/"
assert_body "hello injects a parameter" "Hello, Augusto Henriques!" "${BASE}/hello/Augusto%20Henriques"
assert_body "hello escapes HTML" "&lt;script&gt;" "${BASE}/hello/%3Cscript%3E"
assert_body "hello world program" "Hello World!" "${BASE}/programs/hello"
assert_body "health is JSON" '"instructions":8' "${BASE}/health"
assert_body "api group works" '"message":"Hello, Augusto!"' "${BASE}/api/hello/Augusto"
assert_body "blog lists seeded posts" "Brainfuck is a full-stack language now" "${BASE}/blog"
assert_body "blog shows a post and its comments" "A concerned reader" "${BASE}/blog/1"

status="$(curl -s -o "$BODY" -w '%{http_code}' "${BASE}/nope")"
[[ "$status" == "404" ]] && echo "ok: 404 fallback" || { echo "FAIL: 404 returned ${status}" >&2; exit 1; }
grep -qF "pointer left the tape" "$BODY" \
    && echo "ok: 404 fallback is Brainfuck-rendered" \
    || { echo "FAIL: 404 body was not the fallback page" >&2; exit 1; }

status="$(curl -s -o "$BODY" -w '%{http_code}' -X POST "${BASE}/")"
[[ "$status" == "405" ]] && echo "ok: 405 for wrong method" || { echo "FAIL: 405 returned ${status}" >&2; exit 1; }

status="$(curl -s -o "$BODY" -w '%{http_code}' "${BASE}/guarded")"
[[ "$status" == "401" ]] && echo "ok: middleware rejects" || { echo "FAIL: guarded returned ${status}" >&2; exit 1; }

status="$(curl -s -o "$BODY" -w '%{http_code}' -H 'X-Brainfuck: yes' "${BASE}/guarded")"
[[ "$status" == "200" ]] && echo "ok: middleware accepts" || { echo "FAIL: guarded returned ${status}" >&2; exit 1; }

printf 'keep\nthis' >"$BODY"
expected_echo="$(cat "$BODY")"
echoed="$(curl -fsS -X POST --data-binary @"$BODY" "${BASE}/echo")"
[[ "$echoed" == "$expected_echo" ]] \
    && echo "ok: echo route returns the request body" \
    || { echo "FAIL: echo route returned '${echoed}'" >&2; exit 1; }

curl -fsS -I "${BASE}/" -o "$HEADERS"
grep -qi '^content-type: text/html; charset=UTF-8' "$HEADERS" \
    && echo "ok: landing content type" \
    || { echo "FAIL: landing content type" >&2; cat "$HEADERS" >&2; exit 1; }

echo "Smoke test passed against ${BASE}."
