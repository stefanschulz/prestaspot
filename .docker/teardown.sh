#!/usr/bin/env bash
# Removes both stacks of this project including their volumes (irreversible).
# Shared networks (dev-proxy) and images stay. Rebuild with setup.sh.
set -euo pipefail
cd "$(dirname "$0")"

docker compose -f docker-compose.yml down -v --remove-orphans
docker compose -f ci-compose.yml down -v --remove-orphans
