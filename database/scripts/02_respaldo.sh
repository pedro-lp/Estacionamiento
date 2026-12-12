#!/bin/bash
# Respaldo de la base con mysqldump en respaldos/AAAA/MM/DD/.
# Credenciales desde el entorno (no se imprimen ni se pasan por linea de comandos):
#   DB_HOST (opcional, por omision localhost), DB_PORT (opcional), DB_NAME, DB_USER, DB_PASSWORD
# Uso: DB_NAME=estacionamiento DB_USER=respaldo DB_PASSWORD=... ./database/scripts/02_respaldo.sh
set -euo pipefail

RAIZ="$(cd "$(dirname "$0")/../.." && pwd)"
DB_HOST="${DB_HOST:-localhost}"
: "${DB_NAME:?Falta la variable de entorno DB_NAME}"
: "${DB_USER:?Falta la variable de entorno DB_USER}"
: "${DB_PASSWORD:?Falta la variable de entorno DB_PASSWORD}"

FECHA="$(date +%Y/%m/%d)"
DESTINO="$RAIZ/respaldos/$FECHA"
ARCHIVO="$DESTINO/${DB_NAME}_$(date +%H%M%S).sql.gz"
mkdir -p "$DESTINO"

# Archivo temporal de credenciales (permisos 600) para que la clave no aparezca en la lista de procesos.
CRED="$(mktemp)"
trap 'rm -f "$CRED"' EXIT
chmod 600 "$CRED"
printf '[client]\nuser=%s\npassword=%s\nhost=%s\n' "$DB_USER" "$DB_PASSWORD" "$DB_HOST" > "$CRED"
if [ -n "${DB_PORT:-}" ]; then
    printf 'port=%s\n' "$DB_PORT" >> "$CRED"
fi

umask 077
mysqldump --defaults-extra-file="$CRED" --single-transaction --routines --triggers --no-tablespaces "$DB_NAME" | gzip > "$ARCHIVO"

echo "Respaldo creado: respaldos/$FECHA/$(basename "$ARCHIVO") ($(wc -c < "$ARCHIVO" | tr -d ' ') bytes)"
