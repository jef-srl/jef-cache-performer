#!/bin/bash
# Prova completa in Docker: installa lo zip come farebbe un utente e controlla ogni funzione.
#   tests/run.sh           PHP=8.5 tests/run.sh          TIENI=1 tests/run.sh (lascia acceso il sito)
cd "$(dirname "$0")" || exit 1
export MSYS_NO_PATHCONV=1 COMPOSE_PROJECT_NAME="jefcache${PHP//./}"
[ -d ../vendor ] || { echo "Prima: composer install --no-dev"; exit 1; }
trap '[ -n "$TIENI" ] || docker compose down -v --rmi local >/dev/null 2>&1' EXIT
docker compose down -v >/dev/null 2>&1 # sempre da zero
docker compose up -d --build --quiet-pull >/dev/null 2>/tmp/jef-build.log || { cat /tmp/jef-build.log; exit 1; }
docker compose exec -T sito bash /repo/tests/prova.sh
