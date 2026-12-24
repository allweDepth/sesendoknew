<?php
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__.'/../app/Core/DB.php';

$db = DB::getInstance();
$wilayah = '76.01';
$opd = '1.03.0.00.0.00.01.0000';
$actor = 'SEED_PUPR_RENSTRA_INDICATORS';
$catalog = require __DIR__.'/../database/seeds/pupr_renstra_indicator_catalog.php';

$renstra = $db->query(
    "SELECT r.id
     FROM renstra_neo r
     JOIN periode_rpjmd p ON p.id=r.periode_id
     WHERE r.kd_wilayah=? AND r.kd_opd=? AND r.is_deleted=0
       AND r.status='aktif' AND p.periode_mulai<=2026 AND p.periode_selesai>=2026
     ORDER BY p.status_aktif DESC,r.id DESC LIMIT 1",
    [$wilayah, $opd]
)->fetch();
if (!$renstra) throw new RuntimeException('Renstra aktif PUPR yang mencakup tahun 2026 tidak ditemukan.');
$renstraId = (int)$renstra['id'];
$sasaran = $db->query(
    'SELECT s.id
     FROM sasaran_renstra_neo s
     JOIN tujuan_renstra_neo t ON t.id=s.tujuan_id AND t.is_deleted=0
     JOIN misi_renstra_neo m ON m.id=t.misi_id AND m.is_deleted=0
     WHERE m.renstra_id=? AND s.is_deleted=0 ORDER BY s.id LIMIT 1',
    [$renstraId]
)->fetch();
if (!$sasaran) throw new RuntimeException('Sasaran Renstra aktif tidak ditemukan.');

$db->begin();
try {
    $inserted = 0;
    $classified = 0;
    foreach ($catalog as $indicator) {
        $existing = $db->query(
            'SELECT id,jenis_indikator FROM iku_opd_neo
             WHERE renstra_id=? AND kode_iku=? AND kd_wilayah=? AND kd_opd=? AND is_deleted=0
             ORDER BY id LIMIT 1',
            [$renstraId, $indicator['kode'], $wilayah, $opd]
        )->fetch();
        if ($existing) {
            if ((string)$existing['jenis_indikator'] !== $indicator['jenis']) {
                $db->update('iku_opd_neo', ['jenis_indikator' => $indicator['jenis']], 'WHERE id=?', [$existing['id']]);
                $classified++;
            }
            continue;
        }

        $programId = null;
        if (!empty($indicator['program_code'])) {
            $program = $db->query(
                'SELECT p.id
                 FROM program_renstra_neo p
                 JOIN sasaran_renstra_neo s ON s.id=p.sasaran_id
                 JOIN tujuan_renstra_neo t ON t.id=s.tujuan_id
                 JOIN misi_renstra_neo m ON m.id=t.misi_id
                 WHERE m.renstra_id=? AND p.kode_program=? AND p.is_deleted=0 LIMIT 1',
                [$renstraId, $indicator['program_code']]
            )->fetch();
            $programId = $program ? (int)$program['id'] : null;
        }

        $targets = $indicator['targets'];
        $db->insert('iku_opd_neo', [
            'kd_wilayah' => $wilayah,
            'kd_opd' => $opd,
            'renstra_id' => $renstraId,
            'sasaran_renstra_id' => (int)$sasaran['id'],
            'program_renstra_id' => $programId,
            'kode_iku' => $indicator['kode'],
            'jenis_indikator' => $indicator['jenis'],
            'nama_indikator' => $indicator['indikator'],
            'definisi_operasional' => 'Indikator kinerja pada '.$indicator['sumber'],
            'sumber_data' => $indicator['sumber'],
            'satuan' => $indicator['satuan'],
            'polaritas' => 'maksimal',
            'frekuensi_pengukuran' => 'tahunan',
            'baseline' => $indicator['baseline'],
            'target_t1' => $targets[0],
            'target_t2' => $targets[1],
            'target_t3' => $targets[2],
            'target_t4' => $targets[3],
            'target_t5' => $targets[4],
            'target_akhir' => $targets[4],
            'status' => 'draft',
            'keterangan' => 'Sumber '.$indicator['sumber'],
            'username_insert' => $actor,
            'is_deleted' => 0,
        ]);
        $inserted++;
    }
    $db->commit();
    echo json_encode([
        'renstra_id' => $renstraId,
        'indicators_inserted' => $inserted,
        'indicators_classified' => $classified,
        'catalog_rows' => count($catalog),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), PHP_EOL;
} catch (Throwable $error) {
    $db->rollback();
    throw $error;
}
