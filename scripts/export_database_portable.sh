#!/usr/bin/env bash
set -euo pipefail

SESENDOK_DB_NAME="${SESENDOK_DB_NAME:-sesendoknew_db}"
SESENDOK_DB_USER="${SESENDOK_DB_USER:-root}"
SESENDOK_DB_SOCKET="${SESENDOK_DB_SOCKET:-/tmp/mysql.sock}"
SESENDOK_PROJECT_ROOT="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
SESENDOK_BACKUP_DIR="${SESENDOK_BACKUP_DIR:-$SESENDOK_PROJECT_ROOT/storage/backups/database}"
SESENDOK_DUMP_FILE="$SESENDOK_BACKUP_DIR/sesendoknew_db.sql"
SESENDOK_GZIP_FILE="$SESENDOK_DUMP_FILE.gz"
if (( $# > 0 )); then
  echo "Gunakan tanpa argumen. Tetapkan SESENDOK_BACKUP_DIR untuk mengubah folder keluaran." >&2
  exit 2
fi
umask 077
mkdir -p -- "$SESENDOK_BACKUP_DIR"
SESENDOK_DUMP_TEMP="$(mktemp "$SESENDOK_BACKUP_DIR/.sesendoknew-export.XXXXXX")"
SESENDOK_GZIP_TEMP="$(mktemp "$SESENDOK_BACKUP_DIR/.sesendoknew-gzip.XXXXXX")"
trap 'rm -f -- "$SESENDOK_DUMP_TEMP" "$SESENDOK_GZIP_TEMP"' EXIT


mariadb-dump --socket="$SESENDOK_DB_SOCKET" -u"$SESENDOK_DB_USER" \
  --single-transaction --quick --hex-blob --routines --events --triggers \
  --default-character-set=utf8mb4 --result-file="$SESENDOK_DUMP_TEMP" "$SESENDOK_DB_NAME"

# Hilangkan akun pembuat lokal dan gunakan collation yang tersedia luas pada
# MariaDB 10.x/11.x. Ini juga menghindari kerusakan parser VIEW phpMyAdmin.
perl -0pi -e 's{\/\*!50017 DEFINER=`[^`]+`@`[^`]+`\*\/\s*}{}g; s{\/\*!50013 DEFINER=`[^`]+`@`[^`]+` SQL SECURITY DEFINER \*\/}{\/\*!50013 SQL SECURITY INVOKER \*\/}g; s/utf8mb4_uca1400_ai_ci/utf8mb4_unicode_ci/g' "$SESENDOK_DUMP_TEMP"
# Komentar di dalam isi trigger menutup komentar versi MariaDB sebelum waktunya.
perl -0pi -e 's{(^DELIMITER ;;\r?\n)/\*!50003 CREATE\*/[ \t]+/\*!50003 (TRIGGER\b.*?)^\*/;;(?=\r?$)}{${1}CREATE ${2};;}gms; s{^CREATE DEFINER=`[^`]+`@`[^`]+` ((?:FUNCTION|PROCEDURE)\b)}{CREATE $1}gm' "$SESENDOK_DUMP_TEMP"
perl -pi -e 's/[ \t]+$//' "$SESENDOK_DUMP_TEMP"

chmod 600 "$SESENDOK_DUMP_TEMP"
gzip -n -c "$SESENDOK_DUMP_TEMP" > "$SESENDOK_GZIP_TEMP"
gzip -t "$SESENDOK_GZIP_TEMP"
chmod 600 "$SESENDOK_GZIP_TEMP"
mv -f -- "$SESENDOK_DUMP_TEMP" "$SESENDOK_DUMP_FILE"
mv -f -- "$SESENDOK_GZIP_TEMP" "$SESENDOK_GZIP_FILE"
echo "Backup portabel lokal: $SESENDOK_GZIP_FILE"
echo "SQL lengkap lokal: $SESENDOK_DUMP_FILE"
