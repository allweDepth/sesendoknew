#!/usr/bin/env bash
set -euo pipefail

SESENDOK_DB_NAME="${SESENDOK_DB_NAME:-sesendoknew_db}"
SESENDOK_PROJECT_ROOT="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
SESENDOK_BACKUP_DIR="${SESENDOK_BACKUP_DIR:-$SESENDOK_PROJECT_ROOT/storage/backups/database}"
SESENDOK_DUMP_FILE="$SESENDOK_BACKUP_DIR/sesendoknew_db.sql"
SESENDOK_GZIP_FILE="$SESENDOK_DUMP_FILE.gz"
if (( $# > 0 )); then
  echo "Gunakan tanpa argumen. Tetapkan SESENDOK_BACKUP_DIR untuk mengubah folder keluaran." >&2
  exit 2
fi

dump_options=()
if [[ -n "${SESENDOK_DB_DEFAULTS_FILE:-}" ]]; then
  if [[ ! -f "$SESENDOK_DB_DEFAULTS_FILE" || ! -r "$SESENDOK_DB_DEFAULTS_FILE" ]]; then
    echo "File opsi MariaDB tidak dapat dibaca." >&2
    exit 2
  fi
  dump_options+=("--defaults-file=$SESENDOK_DB_DEFAULTS_FILE")
else
  dump_options+=("--socket=${SESENDOK_DB_SOCKET:-/tmp/mysql.sock}" "-u${SESENDOK_DB_USER:-root}")
fi

umask 077
mkdir -p -- "$SESENDOK_BACKUP_DIR"
SESENDOK_DUMP_TEMP="$(mktemp "$SESENDOK_BACKUP_DIR/.sesendoknew-export.XXXXXX")"
SESENDOK_GZIP_TEMP="$(mktemp "$SESENDOK_BACKUP_DIR/.sesendoknew-gzip.XXXXXX")"
trap 'rm -f -- "$SESENDOK_DUMP_TEMP" "$SESENDOK_GZIP_TEMP"' EXIT
mariadb-dump "${dump_options[@]}" \
  --single-transaction --quick --hex-blob --routines --events --triggers \
  --default-character-set=utf8mb4 --result-file="$SESENDOK_DUMP_TEMP" "$SESENDOK_DB_NAME"

# Hilangkan akun pembuat lokal, normalkan collation, dan perbaiki komentar trigger.
if command -v perl >/dev/null; then
  perl -0pi -e 's{\/\*!50017 DEFINER=`[^`]+`@`[^`]+`\*\/\s*}{}g; s{\/\*!50013 DEFINER=`[^`]+`@`[^`]+` SQL SECURITY DEFINER \*\/}{\/\*!50013 SQL SECURITY INVOKER \*\/}g; s/utf8mb4_uca1400_ai_ci/utf8mb4_unicode_ci/g' "$SESENDOK_DUMP_TEMP"
  perl -0pi -e 's{(^DELIMITER ;;\r?\n)/\*!50003 CREATE\*/[ \t]+/\*!50003 (TRIGGER\b.*?)^\*/;;(?=\r?$)}{${1}CREATE ${2};;}gms; s{^CREATE DEFINER=`[^`]+`@`[^`]+` ((?:FUNCTION|PROCEDURE)\b)}{CREATE $1}gm' "$SESENDOK_DUMP_TEMP"
  perl -pi -e 's/[ \t]+$//' "$SESENDOK_DUMP_TEMP"
else
  "${SESENDOK_PHP_BIN:-php}" -- "$SESENDOK_DUMP_TEMP" <<'PHP'
<?php
$file = $argv[1];
$temporary = tempnam(dirname($file), '.sesendok-normalized.');
if ($temporary === false) exit(1);
try {
    $input = fopen($file, 'rb');
    $output = fopen($temporary, 'wb');
    if (!$input || !$output) throw new RuntimeException('File SQL tidak bisa dibuka.');
    $trigger = false;
    $afterDelimiter = false;
    while (($line = fgets($input)) !== false) {
        $line = preg_replace([
            '~\/\*!50017 DEFINER=`[^`]+`@`[^`]+`\*/\s*~',
            '~\/\*!50013 DEFINER=`[^`]+`@`[^`]+` SQL SECURITY DEFINER \*/~',
            '~^CREATE DEFINER=`[^`]+`@`[^`]+` ((?:FUNCTION|PROCEDURE)\b)~',
        ], ['', '/*!50013 SQL SECURITY INVOKER */', 'CREATE $1'], $line);
        if ($line === null) throw new RuntimeException(preg_last_error_msg());
        $line = str_replace('utf8mb4_uca1400_ai_ci', 'utf8mb4_unicode_ci', $line);
        if ($afterDelimiter && preg_match('~^/\*!50003 CREATE\*/[ \t]+/\*!50003 (?=TRIGGER\b)~', $line, $match)) {
            $trigger = true;
            $line = 'CREATE ' . substr($line, strlen($match[0]));
        }
        if ($trigger && str_ends_with(rtrim($line, " \t\r\n"), ';;')) {
            $trigger = false;
            $line = preg_replace('~\*/;;(?=[ \t]*\r?\n?$)~', ';;', $line, 1);
            if ($line === null) throw new RuntimeException(preg_last_error_msg());
        }
        $afterDelimiter = rtrim($line, "\r\n") === 'DELIMITER ;;';
        $ending = substr($line, strlen(rtrim($line, "\r\n")));
        $line = rtrim($line, " \t\r\n") . $ending;
        if (fwrite($output, $line) !== strlen($line)) throw new RuntimeException('File SQL normalisasi tidak bisa ditulis.');
    }
    if (!feof($input) || $trigger || !fclose($output)) throw new RuntimeException('Normalisasi SQL tidak lengkap.');
    fclose($input);
    if (!rename($temporary, $file)) throw new RuntimeException('Hasil normalisasi tidak bisa disimpan.');
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    if (is_file($temporary)) unlink($temporary);
    exit(1);
}
PHP
fi

chmod 600 "$SESENDOK_DUMP_TEMP"
gzip -n -c "$SESENDOK_DUMP_TEMP" > "$SESENDOK_GZIP_TEMP"
gzip -t "$SESENDOK_GZIP_TEMP"
chmod 600 "$SESENDOK_GZIP_TEMP"
mv -f -- "$SESENDOK_DUMP_TEMP" "$SESENDOK_DUMP_FILE"
mv -f -- "$SESENDOK_GZIP_TEMP" "$SESENDOK_GZIP_FILE"
echo "Backup portabel lokal: $SESENDOK_GZIP_FILE"
echo "SQL lengkap lokal: $SESENDOK_DUMP_FILE"
