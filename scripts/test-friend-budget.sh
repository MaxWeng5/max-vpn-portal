#!/bin/sh
set -eu

# Test-only: no ports, no node credentials, no network, no writable source mount.
project_dir=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
test_image='composer@sha256:9715c7f69044da2a212a5fbde29ee7da24e364d426560ae6367b060236f847d7'

test -f "$project_dir/backend/vendor/autoload.php" || {
    printf '%s\n' 'Install locked Composer dependencies with --no-scripts --no-plugins first.' >&2
    exit 1
}

docker run --rm --network none --read-only \
    --cap-drop ALL --security-opt no-new-privileges \
    --tmpfs /tmp --tmpfs /app/bootstrap/cache \
    --mount "type=bind,source=$project_dir/backend,target=/app,readonly" \
    --workdir /app "$test_image" \
    php vendor/bin/phpunit --configuration phpunit.budget.xml --do-not-cache-result
