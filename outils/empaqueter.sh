#!/bin/sh
# Fabrique le zip à installer dans WordPress, à partir du DERNIER COMMIT (jamais des fichiers en cours).
# Usage : sh outils/empaqueter.sh <dossier de sortie>
# Le dossier du zip s'appelle toujours « s-pace-reservation » ; tests/ et outils/ en sont exclus
# (.gitattributes). Refuse si les trois numéros de version ne sont pas les mêmes.
set -eu
[ $# -eq 1 ] || { echo "usage : sh outils/empaqueter.sh <dossier de sortie>"; exit 1; }
sortie=$(cd "$1" && pwd)
cd "$(dirname "$0")/.."
[ -z "$(git status --porcelain)" ] || { echo "REFUS : des fichiers ne sont pas commités."; exit 1; }
entete=$(sed -n 's/^ \* Version: *//p' s-pace-reservation.php)
constante=$(sed -n "s/^define('SPACE_RESERVATION_VERSION', '\(.*\)');/\1/p" s-pace-reservation.php)
stable=$(sed -n 's/^Stable tag: *//p' readme.txt)
[ -n "$entete" ] && [ "$entete" = "$constante" ] && [ "$entete" = "$stable" ] \
  || { echo "REFUS : versions différentes (en-tête $entete, constante $constante, readme $stable)."; exit 1; }
zip="$sortie/s-pace-reservation-$entete.zip"
git archive --format=zip --prefix=s-pace-reservation/ -o "$zip" HEAD
sha256sum "$zip"
