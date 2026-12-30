#!/usr/bin/env bash
# Trae la marca LIKE desde su repositorio de marca (privado) al kit:
#   - el tema `like` de resources/css/app.css (bloque entre marca:like:inicio y marca:like:fin),
#   - los favicons de public/,
#   - los logos de public/branding/: lnx-logo.png y lnx-logo-dark.svg (burbuja para
#     fondo claro y oscuro) y likeplatform.svg y likeplatform-dark.svg (portada).
# Solo lo necesita quien mantiene la marca. El kit funciona sin él.
#
# Uso: scripts/sync-marca.sh <ruta-al-repo-de-marca>
#      (o MARCA_REPO=<ruta-o-url-git> scripts/sync-marca.sh)
set -euo pipefail

raiz="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
origen="${1:-${MARCA_REPO:-}}"
[ -n "$origen" ] || { echo "Uso: scripts/sync-marca.sh <ruta-al-repo-de-marca>" >&2; exit 1; }
temporal=""

if [ ! -f "$origen/tokens/lnx-theme.css" ]; then
  temporal="$(mktemp -d)"
  trap 'rm -rf -- "$temporal"' EXIT
  git clone --depth 1 "$origen" "$temporal/marca" >/dev/null
  origen="$temporal/marca"
fi

commit="$(git -C "$origen" rev-parse --short --verify -q HEAD 2>/dev/null || echo desconocido)"

python3 - "$origen/tokens/lnx-theme.css" "$raiz/resources/css/app.css" <<'PY'
import re, sys
tema, app = sys.argv[1], sys.argv[2]
fuente = open(tema, encoding='utf-8').read()
cuerpo = re.search(r'@layer theme \{\n(.*)\n\}\s*$', fuente, re.S)
if not cuerpo:
    sys.exit('No encuentro el bloque @layer theme en ' + tema)
reglas = cuerpo.group(1).rstrip()
css = open(app, encoding='utf-8').read()
patron = re.compile(r'(    /\* marca:like:inicio).*?(    /\* marca:like:fin \*/)', re.S)
if not patron.search(css):
    sys.exit('No encuentro los marcadores marca:like:inicio / marca:like:fin en ' + app)
bloque = (
    '    /* marca:like:inicio · Tema de marca LIKE: índigo en claro, lima en oscuro.\n'
    '       Copia del repositorio de marca (tokens/lnx-theme.css). No editar a mano: scripts/sync-marca.sh */\n'
    + reglas + '\n'
    '    /* marca:like:fin */'
)
open(app, 'w', encoding='utf-8').write(patron.sub(lambda m: bloque, css, count=1))
print('Tema like actualizado en resources/css/app.css')
PY

cp "$origen/logos/favicon/favicon.ico" "$origen/logos/favicon/favicon.png" "$origen/logos/favicon/apple-touch-icon.png" "$raiz/public/"
cp "$origen/logos/favicon/isotipo-512.png" "$raiz/public/branding/lnx-logo.png"
cp "$origen/logos/svg/like-nueva-isotipo-fondo-oscuro.svg" "$raiz/public/branding/lnx-logo-dark.svg"
cp "$origen/logos/svg/likeplatform-nueva.svg" "$raiz/public/branding/likeplatform.svg"
cp "$origen/logos/svg/likeplatform-nueva-fondo-oscuro.svg" "$raiz/public/branding/likeplatform-dark.svg"
echo "Marca LIKE sincronizada ($commit). Revisa el diff antes de hacer commit."
