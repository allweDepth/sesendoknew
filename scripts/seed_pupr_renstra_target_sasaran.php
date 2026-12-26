<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__.'/../app/Core/DB.php';

$catalog = array_column(
    require __DIR__.'/../database/seeds/pupr_renstra_indicator_catalog.php',
    null,
    'kode'
);
$groups = [
    'Meningkatnya Infrastruktur Dasar Wilayah Kabupaten' => ['IKU-02', 'IKU-05', 'IKU-07'],
    'Meningkatnya kualitas layanan dasar pekerjaan umum dan penataan ruang' => ['IKU-03', 'IKU-06'],
    'Meningkatnya ketersediaan Ruang Terbuka Hijau (RTH)' => ['IKU-04'],
];
$source = 'Renstra DPUPR Kabupaten Pasangkayu, Tabel 3.3.';
$actor = 'SEED_PUPR_SASARAN_TC33';
$db = DB::getInstance();

$db->begin();
try {
    $objectives = $db->query(
        "SELECT t.id
         FROM renstra_neo r
         JOIN periode_rpjmd p ON p.id=r.periode_id
           AND p.kd_wilayah COLLATE utf8mb4_general_ci=r.kd_wilayah COLLATE utf8mb4_general_ci
         JOIN misi_renstra_neo m ON m.renstra_id=r.id AND m.is_deleted=0
         JOIN tujuan_renstra_neo t ON t.misi_id=m.id AND t.is_deleted=0
         WHERE r.kd_wilayah=? AND r.kd_opd=? AND r.is_deleted=0 AND r.status='aktif'
           AND p.periode_mulai=2026 AND p.periode_selesai=2030 AND t.nama_tujuan=?
         FOR UPDATE",
        ['76.01', '1.03.0.00.0.00.01.0000', 'Penyediaan Infrastruktur Dasar']
    )->fetchAll(PDO::FETCH_COLUMN);
    if (count($objectives) !== 1) {
        throw new RuntimeException('Tujuan Penyediaan Infrastruktur Dasar harus unik di Renstra aktif DPUPR 2026–2030.');
    }
    $objectiveId = (int)$objectives[0];
    $insertedGroups = 0;
    $insertedIndicators = 0;
    foreach ($groups as $name => $codes) {
        $groupId = $db->query(
            'SELECT id FROM sasaran_renstra_neo WHERE tujuan_id=? AND nama_sasaran=? AND is_deleted=0',
            [$objectiveId, $name]
        )->fetchColumn();
        if (!$groupId) {
            $groupId = $db->insert('sasaran_renstra_neo', [
                'tujuan_id' => $objectiveId,
                'nama_sasaran' => $name,
                'keterangan' => $source,
                'username_insert' => $actor,
            ]);
            $insertedGroups++;
        }

        foreach ($codes as $code) {
            $indicator = $catalog[$code];
            $existing = $db->query(
                'SELECT id FROM indikator_sasaran_renstra_neo WHERE sasaran_id=? AND nama_indikator=? AND is_deleted=0',
                [$groupId, $indicator['indikator']]
            )->fetchColumn();
            if ($existing) {
                continue;
            }
            $targets = $indicator['targets'];
            $transition = str_replace('.', ',', (string)$indicator['target_2025']);
            $db->insert('indikator_sasaran_renstra_neo', [
                'sasaran_id' => $groupId,
                'nama_indikator' => $indicator['indikator'],
                'satuan' => $indicator['satuan'],
                'baseline' => $indicator['baseline'],
                'target_t1' => $targets[0],
                'target_t2' => $targets[1],
                'target_t3' => $targets[2],
                'target_t4' => $targets[3],
                'target_t5' => $targets[4],
                'target_akhir' => $targets[4],
                'keterangan' => "Nilai awal 2024. Target transisi 2025 {$transition}%. {$source}",
                'username_insert' => $actor,
            ]);
            $insertedIndicators++;
        }
    }
    $db->commit();
    printf("Sasaran baru: %d. Indikator baru: %d.\n", $insertedGroups, $insertedIndicators);
} catch (Throwable $error) {
    $db->rollback();
    throw $error;
}
