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

echo "CLI smoke test passed."
