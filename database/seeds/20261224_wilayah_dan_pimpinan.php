<?php
/**
 * Referensi Kemendagri 300.2.2-2138/2025, diolah dari
 * https://github.com/prodhokter/dataset-wilayah-indonesia/tree/master/clean
 * Perubahan Kemendagri 300.2.2-2430/2025: https://peraturan.bpk.go.id/Download/384720/Kepmendagri%20Nomor%20300.2.2-2430%20Tahun%202025.pdf
 * Jalankan migrasi tanggal SK, kolom gelar, dan sumber verifikasi sebelum impor.
 * Argumen opsional: file CSV pimpinan yang menggunakan header yang sama.
 */
if (PHP_SAPI !== 'cli') exit(1);
require_once __DIR__.'/../../app/Core/DB.php';

$input = fopen(__DIR__.'/wilayah_kemendagri_2025.csv', 'rb');
if (!$input || fgetcsv($input, 0, ',', '"', '') !== ['kode','uraian','status']) {
    throw new RuntimeException('Header daftar wilayah tidak valid.');
}

$regions = [];
while (($row = fgetcsv($input, 0, ',', '"', '')) !== false) {
    if (count($row) !== 3) throw new RuntimeException('Baris wilayah tidak valid.');
    [$code, $name, $type] = $row;
    $pattern = $type === 'prov' ? '/^\d{2}$/D' : '/^\d{2}\.\d{2}$/D';
    if (!preg_match($pattern, $code) || !in_array($type, ['prov','kota','kab'], true) || $name === '' || isset($regions[$code])) {
        throw new RuntimeException('Kode wilayah duplikat atau tidak valid: '.$code);
    }
    $regions[$code] = [$name,$type];
}
fclose($input);
$counts = array_count_values(array_column($regions, 1));
if (($counts['prov'] ?? 0) !== 38 || ($counts['kab'] ?? 0) !== 416 || ($counts['kota'] ?? 0) !== 98) {
    throw new RuntimeException('Cakupan daftar wilayah tidak lengkap.');
}
foreach ($regions as $code => [, $type]) {
    if ($type !== 'prov' && ($regions[substr((string)$code, 0, 2)][1] ?? null) !== 'prov') {
        throw new RuntimeException('Provinsi induk tidak ditemukan: '.$code);
    }
}

$columns = ['kd_wilayah','tahun','jenis_pimpinan','nama_lengkap','gelar_depan','gelar_belakang',
    'nomor_sk','tanggal_sk','tmt_jabatan','sumber_verifikasi'];
$input = fopen($argv[1] ?? __DIR__.'/pimpinan_wilayah_terverifikasi.csv', 'rb');
if (!$input || fgetcsv($input, 0, ',', '"', '') !== $columns) {
    throw new RuntimeException('Header daftar pimpinan tidak valid.');
}

$officials = [];
while (($row = fgetcsv($input, 0, ',', '"', '')) !== false) {
    if (count($row) !== count($columns)) throw new RuntimeException('Baris daftar pimpinan tidak valid.');
    $row = array_map('trim', $row);
    [$code, $year, $role, $name, $prefix, $suffix, $number, $decreeDate, $effective, $sources] = $row;
    if (!isset($regions[$code]) || !in_array($role, ['kepala', 'wakil', 'sekda'], true)
        || !preg_match('/^\d{4}$/D', $year) || $name === '' || $sources === '') {
        throw new RuntimeException("Identitas atau sumber pimpinan tidak valid: $code $year $role");
    }
    foreach (array_filter([$decreeDate, $effective]) as $value) {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) throw new RuntimeException('Tanggal tidak valid: '.$value);
    }
    if ($effective === '' || !str_starts_with($effective, $year.'-')) {
        throw new RuntimeException("Tahun dan TMT tidak sesuai: $code $role");
    }
    foreach (preg_split('/\R/', $sources) as $url) {
        if (!filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new RuntimeException("Alamat sumber tidak valid: $code $role");
        }
    }
    $key = "$code:$year:$role";
    if (isset($officials[$key])) throw new RuntimeException('Baris pimpinan duplikat: '.$key);
    $officials[$key] = $row;
}
fclose($input);

$db = DB::getInstance();
$lock = 'sesendok_seed_wilayah_pimpinan';
if (!(int)$db->query('SELECT GET_LOCK(?, 10)', [$lock])->fetchColumn()) {
    throw new RuntimeException('Pengisian referensi wilayah sedang berjalan.');
}
try {
    $db->begin();
    $existing = array_fill_keys($db->query('SELECT kode FROM wilayah_neo')->fetchAll(PDO::FETCH_COLUMN), true);
    $regionAdded = 0;
    $officialAdded = 0;
    foreach ($regions as $code => [$name, $type]) {
        if (isset($existing[$code])) continue;
        $db->query('INSERT INTO wilayah_neo (kode,uraian,status,username_insert) VALUES (?,?,?,?)',
            [(string)$code,$name,$type,'seed_kemendagri_2025']);
        $regionAdded++;
    }
    $sourcesAdded = 0;
    foreach ($officials as [$code, $year, $role, $name, $prefix, $suffix, $number, $decreeDate, $effective, $sources]) {
        $officialAdded += $db->query(
            "INSERT INTO pimpinan_wilayah_neo
             (kd_wilayah,tahun,jenis_pimpinan,nama_pejabat,gelar_depan,gelar_belakang,nomor_sk_pengangkatan,
              tanggal_sk_pengangkatan,tmt_jabatan,sumber_verifikasi,username_insert)
             VALUES (?,?,?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE id=id",
            [$code,$year,$role,$name,$prefix,$suffix,$number,$decreeDate ?: null,$effective,$sources,'seed_pimpinan_terverifikasi']
        )->rowCount();
        // The exact former display name lets us reshape legacy imports without changing manual data.
        $legacyName = trim($prefix.' '.$name).($suffix === '' ? '' : ', '.$suffix);
        $sourcesAdded += $db->query(
            "UPDATE pimpinan_wilayah_neo SET nama_pejabat=?, gelar_depan=?, gelar_belakang=?, sumber_verifikasi=?
             WHERE kd_wilayah=? AND tahun=? AND jenis_pimpinan=? AND tmt_jabatan=?
               AND NULLIF(sumber_verifikasi,'') IS NULL AND username_update IS NULL
               AND username_insert IN ('seed_pimpinan_pasangkayu','seed_pimpinan_sulawesi_barat','seed_pimpinan_terverifikasi')
               AND ((BINARY nama_pejabat=? AND BINARY gelar_depan=? AND BINARY gelar_belakang=?)
                 OR (BINARY nama_pejabat=? AND gelar_depan='' AND gelar_belakang=''))",
            [$name,$prefix,$suffix,$sources,$code,$year,$role,$effective,$name,$prefix,$suffix,$legacyName]
        )->rowCount();
    }
    $db->commit();
    printf("Wilayah ditambahkan: %d. Pimpinan ditambahkan: %d. Catatan lama dilengkapi sumber: %d.\n", $regionAdded, $officialAdded, $sourcesAdded);
} catch (Throwable $error) {
    $db->rollback();
    throw $error;
} finally {
    $db->query('SELECT RELEASE_LOCK(?)', [$lock]);
}
