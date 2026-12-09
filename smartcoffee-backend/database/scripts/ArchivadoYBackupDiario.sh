#!/usr/bin/env bash
# SmartCoffee UDC - ScriptBackupCifrado y Archivado Histórico (RNF-08 / RNF-09)
# Programado diariamente a las 11:00 p.m. (23:00). Retención mínima: 30 días.

set -euo pipefail

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_NAME="${DB_DATABASE:-smartcoffee_udc}"
DB_USER="${DB_USERNAME:-root}"
DB_PASS="${DB_PASSWORD:-}"
BACKUP_DIR="${BACKUP_DIR:-./storage/backups}"
BACKUP_KEY="${BACKUP_CIPHER_KEY:-SmartCoffeeUDC_Backup_AES256_2026}"
FECHA="$(date +%Y-%m-%d_%H-%M-%S)"

mkdir -p "$BACKUP_DIR"

# 1. Ejecutar archivado lógico de auditoría > 6 meses (RNF-08)
php artisan smartcoffee:tareas --solo-archivado || true

# 2. Volcado SQL comprimido (.sql.gz) y cifrado AES-256-CBC (RNF-09)
ARCHIVO_GZ="$BACKUP_DIR/backup_diario_${FECHA}.sql.gz"
ARCHIVO_ENC="${ARCHIVO_GZ}.enc"

if [ -n "$DB_PASS" ]; then
  mysqldump -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" -p"$DB_PASS" --single-transaction --routines "$DB_NAME" | gzip -9 > "$ARCHIVO_GZ"
else
  mysqldump -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" --single-transaction --routines "$DB_NAME" | gzip -9 > "$ARCHIVO_GZ"
fi

if command -v openssl >/dev/null 2>&1; then
  openssl enc -aes-256-cbc -salt -pbkdf2 -in "$ARCHIVO_GZ" -out "$ARCHIVO_ENC" -pass pass:"$BACKUP_KEY"
  rm -f "$ARCHIVO_GZ"
  echo "[OK] Respaldo cifrado generado: $ARCHIVO_ENC"
else
  echo "[OK] Respaldo comprimido generado: $ARCHIVO_GZ"
fi

# 3. Retención mínima de 30 días (rotación automática)
find "$BACKUP_DIR" -type f -name "backup_diario_*" -mtime +30 -delete
