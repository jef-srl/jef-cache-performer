#!/bin/bash
# Crea jef-cache.zip e info.json nella cartella indicata. Uso: scripts/pacchetto.sh dist [versione]
set -e
cd "$(dirname "$0")/.."
OUT=$1; V=$(sed -nE 's/^ \* Version: +//p' jef-cache.php)
C=$(sed -nE "s/^const JEF_CACHE_VER +?= '([^']+)'.*/\1/p" includes/avvio.php)
[ "$V" = "$C" ] || { echo "Versione diversa: jef-cache.php $V, includes/avvio.php $C"; exit 1; }
[ -z "$2" ] || [ "$V" = "$2" ] || { echo "Il tag dice $2, il plugin $V"; exit 1; }
[ -f vendor/autoload.php ] || { echo "Manca vendor: composer install --no-dev"; exit 1; }
T=$(mktemp -d); mkdir -p "$OUT" "$T/jef-cache"; OUT=$(cd "$OUT" && pwd)
cp -r jef-cache.php uninstall.php includes mu nginx vendor "$T/jef-cache/"
rm -f "$OUT/jef-cache.zip"; (cd "$T" && zip -qr "$OUT/jef-cache.zip" jef-cache); rm -rf "$T"
campo() { sed -nE "s/^ \* $1: +//p" jef-cache.php; }
cat > "$OUT/info.json" <<J
{
  "name": "JEF Cache",
  "slug": "jef-cache",
  "version": "$V",
  "homepage": "https://github.com/jef-srl/jef-cache",
  "download_url": "https://github.com/jef-srl/jef-cache/releases/download/v$V/jef-cache.zip",
  "requires": "$(campo 'Requires at least')",
  "requires_php": "$(campo 'Requires PHP')",
  "last_updated": "$(date -u '+%F %T')",
  "author": "JEF",
  "sections": {
    "description": "Misura quante pagine nginx serve senza PHP e corregge ciò che lo impedisce.",
    "changelog": "<a href=\"https://github.com/jef-srl/jef-cache/releases/tag/v$V\">Novità della versione $V</a>"
  }
}
J
echo "$V"
