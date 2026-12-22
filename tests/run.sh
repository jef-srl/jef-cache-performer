#!/bin/bash
# Prova completa in Docker: installa lo zip come farebbe un utente e controlla ogni funzione.
#   tests/run.sh           PHP=8.5 tests/run.sh          TIENI=1 tests/run.sh (lascia accesi i siti)
cd "$(dirname "$0")" || exit 1
export MSYS_NO_PATHCONV=1 PHP="${PHP:-8.3}"
[ -d ../vendor ] || { echo "Prima: composer install --no-dev"; exit 1; }
T=$(mktemp -d); P="jefcache${PHP//./}"
via() { for i in 1 2; do docker compose -p "$P-$i" down -v >/dev/null 2>&1 & done; wait; }
trap '[ -n "$TIENI" ] || { via; docker rmi "jefcache-sito:$PHP" >/dev/null 2>&1; }; rm -rf "$T"' EXIT
via # sempre da zero
docker compose -p "$P-1" build -q >"$T/build" 2>&1 || { cat "$T/build"; exit 1; }
parte() { docker compose -p "$P-$1" up -d --quiet-pull 2>&1 | grep -iE 'error|failed'; docker compose -p "$P-$1" exec -T sito bash /repo/tests/prova.sh "$1"; }
parte 1 >"$T/1" 2>&1 & A=$!; parte 2 >"$T/2" 2>&1 & B=$!
wait $A; A=$?; wait $B; B=$?; cat "$T/1" "$T/2"
[ $A$B = 00 ]
