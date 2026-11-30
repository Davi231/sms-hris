#!/usr/bin/env bash
# Mengisi server DEMO dengan data contoh semua menu. Di server, dari folder proyek:
#
#   git pull && bash scripts/demo-server.sh
#
# Tidak perlu mengubah .env. Password akun dibuat acak dan ditampilkan di akhir (catat).
# Opsional: DEMO_LAT=-6.2 DEMO_LNG=106.8 bash scripts/demo-server.sh   (titik lokasi absensi)
#           COMPOSE=nama-file.yml bash scripts/demo-server.sh          (bila bukan docker-compose.prod.yml)
set -euo pipefail
cd "$(dirname "$0")/.."

FILE="${COMPOSE:-docker-compose.prod.yml}"
[ -f "$FILE" ] || { echo "Gagal: $FILE tidak ada di $(pwd)." >&2; exit 1; }

dc() { docker compose -f "$FILE" "$@"; }

# Service yang dapat menjalankan artisan; "app" dicoba lebih dulu.
cari_service() {
    local s
    for s in app $(dc config --services); do
        if dc exec -T "$s" php artisan --version </dev/null >/dev/null 2>&1; then
            echo "$s"
            return 0
        fi
    done
    return 1
}

kode_baru() { dc exec -T "$SERVICE" grep -q "hris.demo.generated" database/seeders/Demo/DemoGate.php </dev/null >/dev/null 2>&1; }

gagal_service() { echo "Gagal: tidak ada service yang bisa menjalankan php artisan. Cek: docker compose -f $FILE ps" >&2; exit 1; }

echo "==> Membangun image dan menjalankan container"
dc build
dc up -d

SERVICE="$(cari_service)" || gagal_service
echo "==> Service aplikasi: $SERVICE"

if ! kode_baru; then
    echo "==> Container masih berisi kode lama; membangun ulang tanpa cache"
    dc build --no-cache
    dc up -d
    SERVICE="$(cari_service)" || gagal_service
    kode_baru || { echo "Gagal: kode di container tetap lama. Pastikan 'git pull' berhasil dan image dibangun dari folder ini." >&2; exit 1; }
fi

# Artisan dijalankan sebagai pemilik folder storage, agar berkas buatan seeder bisa dibaca dan ditulis aplikasi web.
OWNER="$(dc exec -T "$SERVICE" stat -c '%u:%g' storage </dev/null | tr -d '\r')"
TITIK=()
[ -n "${DEMO_LAT:-}" ] && TITIK+=(-e "DEMO_LAT=$DEMO_LAT")
[ -n "${DEMO_LNG:-}" ] && TITIK+=(-e "DEMO_LNG=$DEMO_LNG")
art() { dc exec -T -u "$OWNER" ${TITIK[@]+"${TITIK[@]}"} "$SERVICE" php artisan "$@" </dev/null; }

echo "==> Migrasi database"
art migrate --force

echo "==> Mengisi data demo (bisa lebih dari satu menit)"
art db:seed --class=DemoDataSeeder --force

echo "==> Selesai. Password akun ada di atas (hanya ditampilkan saat akun pertama kali dibuat)."
