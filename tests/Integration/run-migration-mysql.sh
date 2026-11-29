#!/usr/bin/env bash
set -euo pipefail

# The MySQL container is disposable; no existing Joomla database is touched.
root_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
container="bfng-migration-test-$$"
cleanup() { docker stop "${container}" >/dev/null 2>&1 || true; }
trap cleanup EXIT

docker run -d --rm --name "${container}" \
    -e MYSQL_ROOT_PASSWORD=migration-test -e MYSQL_DATABASE=migration_test mysql:8.4 >/dev/null

for attempt in {1..90}; do
    if docker exec -e MYSQL_PWD=migration-test "${container}" mysqladmin ping \
        --protocol=tcp -h 127.0.0.1 -uroot --silent >/dev/null 2>&1; then
        docker run --rm --network "container:${container}" \
            -v "${root_dir}:/workspace:ro" --entrypoint php \
            joomla:6.2.0-php8.4-apache /workspace/tests/Integration/MigrationMysqlSmoke.php
        exit 0
    fi
    sleep 1
done

echo 'Disposable MySQL database did not become ready.' >&2
exit 1
