#!/usr/bin/env bash
# Trae la marca LIKE desde luinuxscl/like-marca (la fuente única de la marca) al kit:
#   - el tema `like` de resources/css/app.css (bloque entre marca:like:inicio y marca:like:fin),
#   - los favicons de public/ y el logo de public/branding/lnx-logo.png.
# like-marca es privado: solo lo necesita quien mantiene la marca. El kit funciona sin él.
#
# Uso: scripts/sync-marca.sh [ruta-a-like-marca]   (por defecto ../like-marca; si no existe, lo clona)
set -euo pipefail

raiz="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
origen="${1:-$raiz/../like-marca}"
temporal=""

if [ ! -f "$origen/tokens/lnx-theme.css" ]; then
  temporal="$(mktemp -d)"
  trap 'rm -rf -- "$temporal"' EXIT
  git clone --depth 1 https://github.com/luinuxscl/like-marca.git "$temporal/like-marca" >/dev/null
  origen="$temporal/like-marca"
fi

commit="$(git -C "$origen" rev-parse --short --verify -q HEAD 2>/dev/null || echo desconocido)"

python3 - "$origen/tokens/lnx-theme.css" "$raiz/resources/css/app.css" "$commit" <<'PY'
import re, sys
tema, app, commit = sys.argv[1], sys.argv[2], sys.argv[3]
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
    '       Copia de luinuxscl/like-marca (tokens/lnx-theme.css). No editar a mano: scripts/sync-marca.sh */\n'
    + reglas + '\n'
    '    /* marca:like:fin */'
)
nuevo = patron.sub(lambda m: bloque, css, count=1)
open(app, 'w', encoding='utf-8').write(nuevo)
print('Tema like actualizado en resources/css/app.css')
PY

cp "$origen/logos/favicon/favicon.ico" "$origen/logos/favicon/favicon.png" "$origen/logos/favicon/apple-touch-icon.png" "$raiz/public/"
cp "$origen/logos/favicon/isotipo-512.png" "$raiz/public/branding/lnx-logo.png"
echo "Marca LIKE sincronizada desde like-marca ($commit). Revisa el diff antes de hacer commit."
