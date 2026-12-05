#!/usr/bin/env bash
set -euo pipefail
umask 077

# Run on the NAS with its existing HTTPS certificate and Container Manager.
root="$(cd "$(dirname "$0")/.." && pwd -P)"
state="${TURN_STATE_DIR:-/volume1/docker/sesendok-turn}"
web_group="${TURN_WEB_GROUP:-http}"
cert_dir="${TURN_CERT_DIR:?Tentukan direktori fullchain.pem dan privkey.pem milik domain HTTPS seSendok}"
entry="$root/config/turn.local.php"

if [[ "$(id -u)" != 0 ]]; then
  printf '%s\n' 'Jalankan dengan sudo pada NAS untuk menyiapkan container dan izin file.' >&2
  exit 1
fi
if [[ "$state" != /*/sesendok-turn || "$state" =~ [^A-Za-z0-9_./-]
      || "$state" == */../* || "$state" == */./* || "$state/" == "$root/"*
      || -L "$state" || -L "$state/coturn" || -L "$state/coturn/tls" ]]; then
  printf '%s\n' 'TURN_STATE_DIR harus mengarah ke direktori khusus sesendok-turn di luar webroot aplikasi.' >&2
  exit 1
fi
if [[ ! -s "$cert_dir/fullchain.pem" || ! -s "$cert_dir/privkey.pem" ]]; then
  printf '%s\n' 'Sertifikat fullchain.pem atau privkey.pem tidak tersedia.' >&2
  exit 1
fi
if [[ -L "$entry" || ( -e "$entry" && "$(cat "$entry")" != "<?php return require '$state/app.php';" ) ]]; then
  printf '%s\n' 'config/turn.local.php sudah memiliki konfigurasi lain.' >&2
  exit 1
fi
if docker compose version >/dev/null 2>&1; then
  compose=(docker compose)
else
  compose=(docker-compose)
  command -v docker-compose >/dev/null
fi

openssl x509 -checkend 60 -noout -in "$cert_dir/fullchain.pem" >/dev/null
cert_pub="$(openssl x509 -pubkey -noout -in "$cert_dir/fullchain.pem")"
key_pub="$(openssl pkey -pubout -passin pass: -in "$cert_dir/privkey.pem")"
if [[ -z "$cert_pub" || "$cert_pub" != "$key_pub" ]]; then
  printf '%s\n' 'Kunci privat tidak cocok dengan sertifikat TURN.' >&2
  exit 1
fi
install -d -m 0710 -o 0 -g "$web_group" "$state"
install -d -m 0700 -o 0 "$state/coturn"
install -d -m 0700 -o 65534 -g 65534 "$state/coturn/tls"

if [[ ! -s "$state/secret" ]]; then
  (set -o noclobber; openssl rand -hex 32 >"$state/secret")
fi
secret="$(cat "$state/secret")"
[[ "$secret" =~ ^[a-f0-9]{64}$ ]]

install -m 0644 "$root/scripts/turn/compose.yaml" "$state/compose.yaml"
install -m 0400 -o 65534 -g 65534 "$cert_dir/fullchain.pem" "$state/coturn/tls/fullchain.pem"
install -m 0400 -o 65534 -g 65534 "$cert_dir/privkey.pem" "$state/coturn/tls/privkey.pem"
cat "$root/scripts/turn/turnserver.conf" > "$state/coturn/turnserver.conf.new"
printf '\nstatic-auth-secret=%s\n' "$secret" >> "$state/coturn/turnserver.conf.new"
chown 65534:65534 "$state/coturn/turnserver.conf.new"
chmod 0400 "$state/coturn/turnserver.conf.new"
mv "$state/coturn/turnserver.conf.new" "$state/coturn/turnserver.conf"

"${compose[@]}" -f "$state/compose.yaml" up -d --force-recreate

printf "<?php return ['same_host' => true, 'secret' => '%s'];\n" "$secret" >"$state/app.php.new"
chgrp "$web_group" "$state/app.php.new"
chmod 0640 "$state/app.php.new"
mv "$state/app.php.new" "$state/app.php"
if [[ ! -e "$entry" ]]; then
  (set -o noclobber; printf "<?php return require '%s/app.php';\n" "$state" >"$entry")
  chgrp "$web_group" "$entry"
  chmod 0640 "$entry"
fi
printf '%s\n' 'TURN dikonfigurasi. Aplikasi memilih hostname HTTPS yang dibuka pengguna.'
