#!/usr/bin/env sh
# Gera dist/aut2x.zip com o que vai para o Hostinger:
#   aut2x-privado/  (código e config, FORA da pasta pública; sem config.php)
#   public/         (conteúdo da pasta pública do subdomínio)
#   schema.sql      (modelo do banco, para importar no phpMyAdmin)
set -eu
raiz="$(cd "$(dirname "$0")/.." && pwd)"
tmp="$(mktemp -d)"
mkdir -p "$raiz/dist" "$tmp/aut2x"
cp -R "$raiz/aut2x-privado" "$raiz/public" "$tmp/aut2x/"
rm -f "$tmp/aut2x/aut2x-privado/config.php"
cp "$raiz/db/schema.sql" "$tmp/aut2x/schema.sql"
rm -f "$raiz/dist/aut2x.zip"
(cd "$tmp/aut2x" && zip -rq "$raiz/dist/aut2x.zip" . -x '*.DS_Store')
rm -rf "$tmp"
echo "Gerado: dist/aut2x.zip"
