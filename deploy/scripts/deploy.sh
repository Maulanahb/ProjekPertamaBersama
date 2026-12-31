#!/usr/bin/env bash
set -euo pipefail

# Deploy atomik artefak Vite + sinkronisasi kode dari repo resmi PT MAS Supply.
# Penggunaan:
#   APP_PATH=/var/www/ptmas-develop PHP_BIN=php8.4 PHP_FPM_SERVICE=php8.4-fpm \
#     bash deploy/scripts/deploy.sh <develop|main> <commit_sha_40> [build_tarball_path]

BRANCH="${1:-}"
EXPECTED_SHA="${2:-}"
BUILD_ARCHIVE="${3:-}"

APP_PATH="${APP_PATH:-}"
PHP_BIN="${PHP_BIN:-php8.4}"
PHP_FPM_SERVICE="${PHP_FPM_SERVICE:-php8.4-fpm}"
HEALTHCHECK_URL="${HEALTHCHECK_URL:-}"

if [[ ! "$BRANCH" =~ ^(develop|main)$ ]]; then
  echo "ERROR: Branch harus 'develop' atau 'main' (diterima: '$BRANCH')." >&2
  exit 1
fi

if [[ ! "$EXPECTED_SHA" =~ ^[0-9a-f]{40}$ ]]; then
  echo "ERROR: Commit SHA tidak valid (harus 40 karakter hex)." >&2
  exit 1
fi

if [[ ! "$APP_PATH" =~ ^/[a-zA-Z0-9._/-]+$ ]] || [[ ! -d "$APP_PATH" ]]; then
  echo "ERROR: APP_PATH tidak valid atau direktori tidak ditemukan: '$APP_PATH'." >&2
  exit 1
fi

cd "$APP_PATH"

if [[ ! -f .env ]]; then
  echo "ERROR: Berkas .env belum ada di $APP_PATH. Salin dari deploy/env/*.env.example terlebih dahulu." >&2
  exit 1
fi

ORIGIN_URL="$(git remote get-url origin)"
if [[ ! "$ORIGIN_URL" =~ github\.com[:/]Maulanahb/ProjekPertamaBersama(\.git)?$ ]]; then
  echo "ERROR: Remote origin tidak mengarah ke Maulanahb/ProjekPertamaBersama: $ORIGIN_URL" >&2
  exit 1
fi

echo "[1/7] Sinkronisasi Git ($BRANCH @ ${EXPECTED_SHA:0:7})..."
git fetch --prune origin "$BRANCH"
if ! git cat-file -e "${EXPECTED_SHA}^{commit}" 2>/dev/null; then
  echo "ERROR: Commit $EXPECTED_SHA tidak ditemukan di origin/$BRANCH." >&2
  exit 1
fi
git checkout -B "$BRANCH" "$EXPECTED_SHA"
git reset --hard "$EXPECTED_SHA"

echo "[2/7] Instalasi dependensi PHP produksi..."
COMPOSER_BIN="$(command -v composer)"
if head -n1 "$COMPOSER_BIN" | grep -q 'php'; then
  "$PHP_BIN" "$COMPOSER_BIN" install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader
  "$PHP_BIN" "$COMPOSER_BIN" check-platform-reqs --no-dev
else
  "$COMPOSER_BIN" install --no-dev --prefer-dist --no-interaction --no-progress --optimize-autoloader
  "$COMPOSER_BIN" check-platform-reqs --no-dev
fi

echo "[3/7] Menyiapkan aset Vite..."
if [[ -n "$BUILD_ARCHIVE" ]]; then
  if [[ ! -f "$BUILD_ARCHIVE" ]]; then
    echo "ERROR: Build archive tidak ditemukan: $BUILD_ARCHIVE" >&2
    exit 1
  fi
  rm -rf public/build.next public/build.prev
  mkdir -p public/build.next
  tar -xzf "$BUILD_ARCHIVE" -C public/build.next
  if [[ ! -f public/build.next/manifest.json ]]; then
    rm -rf public/build.next
    echo "ERROR: public/build.next/manifest.json tidak ditemukan dalam arsip build." >&2
    exit 1
  fi
  if [[ -d public/build ]]; then
    mv public/build public/build.prev
  fi
  if ! mv public/build.next public/build; then
    [[ -d public/build.prev ]] && mv public/build.prev public/build
    rm -rf public/build.next
    echo "ERROR: Gagal mengganti direktori public/build secara atomik." >&2
    exit 1
  fi
  rm -rf public/build.prev
else
  echo "Tidak ada arsip build CI; menjalankan npm ci && npm run build lokal di server..."
  npm ci
  npm run build
fi

echo "[4/7] Menulis penanda release commit..."
mkdir -p storage/app
printf '%s\n' "${EXPECTED_SHA:0:7}" > storage/app/release-commit.txt

echo "[5/7] Migrasi database & optimasi cache..."
"$PHP_BIN" artisan migrate --force --no-interaction
"$PHP_BIN" artisan optimize

echo "[6/7] Restart queue worker & reload PHP-FPM..."
"$PHP_BIN" artisan queue:restart
sudo -n systemctl reload "$PHP_FPM_SERVICE"

echo "[7/7] Health check..."
if [[ -n "$HEALTHCHECK_URL" ]]; then
  if [[ "$HEALTHCHECK_URL" =~ ^https://([a-zA-Z0-9.-]+)(/.*)?$ ]]; then
    HC_HOST="${BASH_REMATCH[1]}"
    HC_PATH="${BASH_REMATCH[2]:-/up}"
    curl -fsS --max-time 10 -H "Host: $HC_HOST" -H "X-Forwarded-Proto: https" "http://127.0.0.1${HC_PATH}" > /dev/null
    echo "Health check OK (local vhost $HC_HOST): $HC_PATH"
  else
    curl -fsS --max-time 10 "$HEALTHCHECK_URL" > /dev/null
    echo "Health check OK: $HEALTHCHECK_URL"
  fi
else
  echo "HEALTHCHECK_URL tidak diset; lewati probe HTTP."
fi

if [[ "$BRANCH" == "develop" && ! -f storage/app/hermina-pilot-v1.seeded ]]; then
  "$PHP_BIN" artisan db:seed --class=HerminaPilotSeeder --force --no-interaction
  touch storage/app/hermina-pilot-v1.seeded
fi

if [[ "$BRANCH" == "develop" && ! -f storage/app/develop-demo-refresh-v1.seeded ]]; then
  PTMAS_REFRESH_DEVELOP_DEMO=develop "$PHP_BIN" artisan db:seed --class=RefreshDevelopDemoSeeder --force --no-interaction
  touch storage/app/develop-demo-refresh-v1.seeded
fi

if [[ "$BRANCH" == "develop" && ! -f storage/app/htkp-dec-2026.seeded ]]; then
  (
    umask 077
    "$PHP_BIN" -r '
      $path = "storage/app/.htkp-dec-2026.key";
      if (!is_file($path)) {
          file_put_contents($path, sodium_crypto_box_keypair(), LOCK_EX);
      }
      echo "HTKP import public key: ", bin2hex(sodium_crypto_box_publickey(file_get_contents($path))), PHP_EOL;
    '
  )
fi

echo "Deploy selesai: $BRANCH @ $(git rev-parse --short HEAD)"
