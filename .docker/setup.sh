#!/usr/bin/env bash
# Builds the dev stack from nothing: containers, PrestaShop with the test
# fixtures, WordPress with the plugin and the manual test pages, and the
# WordPress PHPUnit library. Safe to run again on an existing stack.
set -euo pipefail

cd "$(dirname "$0")/.."

export COMPOSE_FILE=.docker/docker-compose.yml
export CI_PS_HOST=host.docker.internal
export CI_PS_PORT=8171
# Dev-sandbox-only key; tests/bootstrap-integration.php uses it by default.
export PRESTASPOT_TEST_API_KEY=GTT75HR58LMXV22EKVRVWAKDLVGXLIR9

# Only for docker calls that pass container paths (Git Bash would rewrite them).
dc_exec() { MSYS_NO_PATHCONV=1 docker compose exec -T "$@"; }

docker network inspect dev-proxy >/dev/null 2>&1 || docker network create dev-proxy

docker compose up -d

if [[ "$(dc_exec ps-db mariadb -uroot -proot prestashop -N -e "SELECT COUNT(*) FROM ps_lang WHERE iso_code = 'de'" 2>/dev/null || echo 0)" == "1" ]]; then
    echo "PrestaShop is already seeded."
else
    bash bin/ci-seed-prestashop.sh
fi

echo "Waiting for WordPress..."
deadline=$((SECONDS + 180))
until dc_exec wordpress sh -c 'test -f /var/www/html/wp-config.php && curl -sf -o /dev/null -L http://localhost/wp-admin/install.php' 2>/dev/null; do
    if (( SECONDS > deadline )); then
        echo "WordPress did not become ready in time" >&2
        docker compose logs --tail=60 wordpress >&2
        exit 1
    fi
    sleep 5
done

dc_exec wordpress php /repo/.docker/seed-wordpress.php

dc_exec wp-db mysql -uroot -proot -e "CREATE DATABASE IF NOT EXISTS wordpress_test; GRANT ALL PRIVILEGES ON wordpress_test.* TO 'wordpress'@'%'; FLUSH PRIVILEGES;"
dc_exec wordpress bash /repo/bin/install-wp-tests.sh wordpress_test wordpress wordpress wp-db

docker ps --format '{{.Names}}' | grep -qi traefik \
    || echo "NOTE: no Traefik container is running - http://prestaspot.localhost (used by the E2E tests) won't resolve to the stack."
[[ -d vendor ]] || echo "NOTE: run 'composer install' before the tests."

echo
echo "Ready:"
echo "  WordPress   http://prestaspot.localhost/wp-admin/   (admin / Admin1234!secure)"
echo "  PrestaShop  http://host.docker.internal:8171/"
