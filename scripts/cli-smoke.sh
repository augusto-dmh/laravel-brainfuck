#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."

php artisan bf:hello
php artisan bf:run programs/hello.bf
php artisan bf:eval ',[.,]' --input='tape goes here'

compiled="$(mktemp)"
trap 'rm -f "$compiled"' EXIT

php artisan bf:compile programs/hello.bf --output="$compiled"
printf 'compiled bytes: '
wc -c <"$compiled"

php artisan bf:run "$compiled"
php artisan bf:route:list | head -n 5

php artisan migrate --seed >/dev/null
digest="$(php artisan blog:digest)"
echo "$digest"
case "$digest" in
    Digested*|No\ posts*) ;;
    *) echo "FAIL: blog:digest returned unexpected output: ${digest}" >&2; exit 1 ;;
esac

echo "CLI smoke test passed."
