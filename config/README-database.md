# Backup database

Snapshot skema untuk repo publik tersedia di `config/sesendoknew_db.sql.gz`.
Snapshot ini memuat struktur database tanpa isi tabel. Untuk membuat cadangan
lengkap dari MariaDB, jalankan dari root proyek.

```sh
bash scripts/export_database_portable.sh
```

Cadangan terbaru tersimpan di `storage/backups/database/`, di luar Git.
Cadangan mencakup schema, data, view, trigger, routine, event penghapusan
pesan sementara, dan semua tabel Pesan Pribadi, Wall, pertemanan, grup,
serta Riwayat CRUD. Simpan kunci server dan file Wall secara terpisah.
Kunci privat perangkat tetap di browser.

**Backup Tabel** untuk Super Admin mengekspor tabel beserta kolom biner.
**Backup SQL Wilayah** mengekspor data OPD dan Wall untuk wilayah akun.
Komentar hanya ikut ketika penulis dan posting induknya berasal dari wilayah
itu. Data akun, percakapan pribadi, grup, file unggahan dan referensi bersama
ditangani terpisah dari unduhan wilayah.

Impor cadangan ke database pemulihan yang kosong. Untuk membaca cadangan
terkompresi sebagai SQL, gunakan `gzip -dc`.

## Pesan pribadi

Setelah mengimpor cadangan, jalankan migrasi berikut dengan akun administrasi
MariaDB (`SESENDOK_DB_USER` dan `SESENDOK_DB_PASSWORD`). Akun aplikasi sehari-hari
tetap memakai hak data biasa.

```sh
php database/migrations/20261205_wallchat_expiry.php
php database/migrations/20261205_wallchat_calls.php
php database/migrations/20261205_wallchat_social.php
php database/migrations/20261205_wallchat_encrypted_attachments.php
php database/migrations/20261205_wallchat_device_lock.php
php database/migrations/20261205_split_wallchat_private.php
php database/migrations/20261205_migrate_legacy_private_attachments.php
```

Tetapkan `event_scheduler=ON` pada bagian `[mariadb]` di konfigurasi server.
Event MariaDB menghapus pesan bertimer dan sesi panggilan yang kedaluwarsa
meski semua browser sudah ditutup.

### Penyimpanan lampiran

Browser mengenkripsi isi dan nama lampiran baru dengan AES-GCM sebelum
unggah. Kunci lampiran berada di dalam pesan yang hanya dapat dibuka dengan
kunci privat perangkat yang terdaftar. Server mengenkripsi lagi byte unggahan
saat menyimpannya di kolom `attachment_ciphertext` dan `attachment_nonce`
pada tabel `wallchat_private`. Berakhirnya timer atau membuka pesan sekali
lihat menghapus baris beserta lampirannya. Lampiran lama yang dipindahkan
dari disk memakai enkripsi server dan pemeriksaan perangkat saat diunduh.

Simpan kunci server acak 32 byte dalam `APP_MESSAGE_KEY` berupa base64 atau
di `config/messages.local.php` menggunakan `active_key`. Simpan kunci
sebelumnya di `previous_keys` saat rotasi dan pertahankan keduanya saat
memindahkan database. File konfigurasi lokal berisi rahasia dan diabaikan Git.

Jalankan pemisahan tabel saat aplikasi dalam mode pemeliharaan. Migrasi
mempertahankan ID, riwayat, enkripsi yang sudah ada, dan timer pesan pribadi.
`wallchat` berisi posting dan komentar, `wallchat_private` berisi pesan
langsung dan lampirannya, `wallchat_friend` berisi relasi antar-ID akun,
dan `wallchat_group_message` berisi pesan grup terenkripsi.

Migrasi lampiran lama memindahkan referensi pesan pribadi dari
`storage/uploads/messages/` ke kolom terenkripsi di `wallchat_private`. Migrasi
memverifikasi berkas dari database sebelum membuang salinan lama dan dapat
dijalankan ulang. Folder tersebut masih dipakai untuk media Wall.

### Perangkat Pesan Pribadi

Browser dan profil yang pertama kali mendaftarkan kunci menjadi perangkat
Pesan Pribadi. Kunci privat RSA disimpan di IndexedDB `sesendok-e2e`. Login
memerlukan bukti kepemilikan kunci sebelum API menyediakan pesan, lampiran
atau panggilan. Hanya perangkat tepercaya yang dapat mematikan atau
menyalakan fitur. Browser baru dapat menjadi perangkat aktif dengan kunci
baru untuk mulai mengirim pesan dan melakukan panggilan. Riwayat lama
tetap memerlukan kunci perangkat yang menerimanya. Untuk memindahkan riwayat,
masukkan kode yang tampil di perangkat aktif ke pengaturan perangkat tepercaya.
Browser tepercaya membungkus ulang kunci pesan dengan kunci publik perangkat
aktif. Kunci privat tepercaya tidak ditransfer. Pesan yang dipindahkan menjadi
riwayat perangkat aktif. Perangkat tepercaya dapat diaktifkan kembali melalui
pengaturan. Memindah hostname, mengganti profil browser, atau menghapus data situs dapat
menghilangkan akses ke kunci lama.

Akses browser pada Synology memakai HTTPS. Verifikasi perangkat menggunakan
RSA-OAEP SHA-256 melalui phpseclib yang disertakan di vendor. Deploy
composer.json, composer.lock dan vendor bersama layanan perangkat. Tidak perlu
mengaktifkan proc_open pada Web Station.

Untuk penggantian dari localhost dengan tabel sementara, jalankan
`php84 scripts/prepare_wallchat_restore.php zzn125_` di NAS setelah memeriksa
data sumber, sebelum memasang trigger dan menukar tabel. Sesuaikan awalan
dengan nama tabel sementara. Langkah ini hanya mempertahankan perangkat
sekunder aktif dengan identitas akun dan kunci tepercaya yang identik bila
nomor perangkat tersebut belum digunakan di sumber. Periksa lima kolom
perangkat yang berubah di tabel pengguna secara terpisah dari data sumber.
Impor SQL langsung melewati langkah ini. Jika perangkat tidak lagi cocok,
pemilik akun perlu memilih **Gunakan perangkat ini**. Verifikasi tetap
memerlukan kunci privat di browser. Jangan menyalin kunci privat antarserver.

### TURN pada Synology

Browser memakai hostname HTTPS yang sedang dibuka. Contohnya, jika pengguna
masuk ke situs dengan DDNS Synology, Messenger memilih TURN dengan hostname
DDNS yang sama. Kode aplikasi dan alur deploy tidak memerlukan pengaturan IP
TURN. Di localhost, panggilan langsung tetap dapat digunakan untuk pengujian.

Di NAS dengan Container Manager, lakukan pemasangan satu kali dari direktori
aplikasi. Gunakan direktori yang menyediakan `fullchain.pem` dan `privkey.pem`
untuk hostname HTTPS seSendok. Jika grup PHP Web Station berbeda dari `http`,
setel `TURN_WEB_GROUP` sesuai grup prosesnya. Jika profil PHP membatasi
`open_basedir`, izinkan direktori `/volume1/docker/sesendok-turn` pada profil
aplikasi.

```sh
sudo TURN_CERT_DIR=/path/ke/sertifikat bash scripts/setup_turn_synology.sh
```

Skrip memasang coturn dengan deteksi IP relay dan IP publik otomatis, membuat
secret di luar webroot, dan menyimpan penunjuk konfigurasi lokal. Pembaruan kode
melalui `scripts/deploy_synology.sh` memakai konfigurasi tersebut secara
otomatis. Jalankan ulang pemasangan setelah sertifikat diperbarui agar coturn
memakai sertifikat baru. Aplikasi membagikan kredensial TURN sementara hanya
kepada akun yang sudah berteman dengan akun tujuan.

Arahkan DNS publik situs ke jaringan NAS. Teruskan TCP dan UDP 3478, TCP 5349,
dan UDP 49160–49259 ke NAS dengan nomor port yang sama. TURN memerlukan portnya
sendiri di firewall/NAT meskipun HTTPS sudah berjalan melalui reverse proxy.
Jika koneksi berada di belakang CGNAT tanpa penerusan port, gunakan TURN
publik terpisah. Uji dari dua jaringan berbeda, misalnya Wi-Fi kantor dan data
seluler. [Dokumentasi coturn](https://github.com/coturn/coturn/blob/master/docker/coturn/README.md)

Untuk TURN terpisah, tetapkan `APP_WALLCHAT_TURN_URL` dan
`APP_WALLCHAT_TURN_SECRET` di lingkungan PHP. URL dapat berisi beberapa
alternatif yang dipisahkan koma. `APP_WALLCHAT_STUN_URL` opsional.
`APP_WALLCHAT_TURN_RELAY_ONLY=1` dapat digunakan untuk verifikasi jalur TURN.
Panggilan berdering selama halaman Pesan Pribadi terbuka.


## Riwayat CRUD

Setelah mengimpor cadangan, jalankan `php database/migrations/20261205_crud_history.php`
dengan akun administrasi. Menu **Riwayat CRUD** dapat dibuka Super Admin.
Halaman membaca catatan lama pada `log_activity`, dan aksi Undo/Redo dicatat
di `crud_reversal`. Pesan dan data pendukung Messenger dikecualikan.

Undo/Redo tersedia untuk transaksi berita yang tidak melibatkan lampiran dan
perubahan tertentu pada master satuan. Pemulihan hanya dijalankan ketika
snapshot lengkap, transaksi adalah yang terakhir untuk baris itu, dan data
saat ini masih cocok. Jalur yang mengubah relasi, berkas, atau status dokumen
tetap dapat diperiksa lewat riwayat yang tersedia.

Pada MariaDB, jalankan `php database/migrations/20261207_row_change_audit.php`
dengan akun administrasi database saat pemeliharaan. Jalankan kembali setelah
migrasi yang menambah tabel atau kolom bisnis. Menu **Rincian Perubahan Data**
di Riwayat CRUD menampilkan waktu, akun, kunci baris, aksi, dan kolom yang berubah
sejak pemasangan. Nilai yang ditampilkan dibatasi hingga 300 karakter.
Nilai sensitif, pesan, cache, penghitung teknis, dan tabel riwayat internal
dikecualikan. Perubahan di luar sesi aplikasi menampilkan akun MariaDB
yang terhubung.

Riwayat yang lebih lama tetap dapat dibaca di Riwayat CRUD sesuai data yang
tercatat saat itu. Trigger mencatat perubahan baris melalui INSERT, UPDATE,
dan DELETE. Operasi DDL dan perubahan anak yang terjadi otomatis melalui
foreign key cascade tidak memicu trigger baris MariaDB.

Super Admin dapat mengosongkan tabel yang ditampilkan pada menu Reset Tabel.
Reset mengikuti pemeriksaan relasi database. Admin Wilayah dapat mengunduh
cadangan wilayah. Gunakan prosedur impor di awal dokumen untuk pemulihan
cadangan ke database kosong.
