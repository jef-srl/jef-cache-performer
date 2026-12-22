#!/bin/bash
# Crea jef-cache-performer.zip e info.json nella cartella indicata. Uso: scripts/pacchetto.sh dist [versione]
set -e
cd "$(dirname "$0")/.."
OUT=$1; V=$(sed -nE 's/^ \* Version: +//p' jef-cache-performer.php)
C=$(sed -nE "s/^const JEF_CACHE_VER +?= '([^']+)'.*/\1/p" includes/avvio.php)
[ "$V" = "$C" ] || { echo "Versione diversa: jef-cache-performer.php $V, includes/avvio.php $C"; exit 1; }
[ -z "$2" ] || [ "$V" = "$2" ] || { echo "Il tag dice $2, il plugin $V"; exit 1; }
[ -f vendor/autoload.php ] || { echo "Manca vendor: composer install --no-dev"; exit 1; }
T=$(mktemp -d); mkdir -p "$OUT" "$T/jef-cache-performer"; OUT=$(cd "$OUT" && pwd)
cp -r jef-cache-performer.php uninstall.php includes mu nginx vendor "$T/jef-cache-performer/"
rm -f "$OUT/jef-cache-performer.zip"; (cd "$T" && zip -qr "$OUT/jef-cache-performer.zip" jef-cache-performer); rm -rf "$T"
campo() { sed -nE "s/^ \* $1: +//p" jef-cache-performer.php; }
cat > "$OUT/info.json" <<J
{
  "name": "JEF Cache Performer",
  "slug": "jef-cache-performer",
  "version": "$V",
  "homepage": "https://github.com/jef-srl/jef-cache-performer",
  "download_url": "https://github.com/jef-srl/jef-cache-performer/releases/download/v$V/jef-cache-performer.zip",
  "requires": "$(campo 'Requires at least')",
  "requires_php": "$(campo 'Requires PHP')",
  "last_updated": "$(date -u '+%F %T')",
  "author": "JEF",
  "sections": {
    "description": "Misura quante pagine nginx serve senza PHP e corregge ciò che lo impedisce.",
    "changelog": "<a href=\"https://github.com/jef-srl/jef-cache-performer/releases/tag/v$V\">Novità della versione $V</a>"
  }
}
J
echo "$V"
