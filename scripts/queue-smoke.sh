#!/usr/bin/env bash
set -e
cd "$(dirname "$0")/.."
php scripts/queue-smoke.php
