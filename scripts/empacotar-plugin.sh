#!/usr/bin/env sh
# Gera dist/aut2x.zip, pronto para "Plugins > Adicionar novo > Enviar plugin" no wp-admin.
set -eu
raiz="$(cd "$(dirname "$0")/.." && pwd)"
mkdir -p "$raiz/dist"
rm -f "$raiz/dist/aut2x.zip"
cd "$raiz/plugin"
zip -rq "$raiz/dist/aut2x.zip" aut2x -x '*.DS_Store'
echo "Gerado: dist/aut2x.zip"
