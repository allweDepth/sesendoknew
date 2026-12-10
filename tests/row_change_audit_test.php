<?php

require_once __DIR__ . '/../app/Core/DB.php';
require_once __DIR__ . '/../app/Services/RowChangeAuditService.php';

$db = DB::getInstance();
if (!str_starts_with($db->query('SELECT DATABASE()')->fetchColumn(), 'qa_')) {
    throw new RuntimeException('Jalankan pengujian pada database qa_ yang terisolasi.');
}
$audit = new RowChangeAuditService($db);
if (!$audit->available()) throw new RuntimeException('Jalankan migrasi riwayat perubahan terlebih dahulu.');

$actor = 'audit_test_' . bin2hex(random_bytes(6));
$db->query("SET @sesendok_actor_id=99,@sesendok_actor_username=?,@sesendok_actor_role='tapd'", [$actor]);
$assert = static function (bool $passes, string $context): void {
    if (!$passes) throw new RuntimeException($context);
};
$id = null;
$db->begin();
try {
    $id = $db->insert('satuan_neo', [
        'value' => $actor, 'uraian' => 'Awal', 'peraturan_id' => 1, 'username_insert' => $actor,
    ]);
    $db->update('satuan_neo', ['uraian' => 'awal'], 'WHERE id=?', [$id]);
    $db->update('satuan_neo', ['uraian' => 'awal'], 'WHERE id=?', [$id]);
    $db->update('satuan_neo', ['is_deleted' => 1], 'WHERE id=?', [$id]);
    $db->update('satuan_neo', ['is_deleted' => 0], 'WHERE id=?', [$id]);
    $db->delete('satuan_neo', 'WHERE id=?', [$id]);

    $page = $audit->page('satuan_neo', $actor, 1);
    $assert(array_column($page['rows'], 'operation') === ['delete','restore','delete','update','insert'],
        'Riwayat wajib mencatat lima perubahan tanpa membuat entri untuk update identik.');
    $edit = $page['rows'][3];
    $assert((int)$edit['actor_id'] === 99 && $edit['actor_role'] === 'tapd' && $edit['occurred_at'] !== '',
        'Perubahan tidak mencatat waktu atau pelaku.');
    $assert((int)json_decode($edit['row_key'], true)['id'] === (int)$id, 'Kunci baris tidak cocok.');
    $assert($edit['changes'] === [['column' => 'uraian', 'before' => 'Awal', 'after' => 'awal']],
        'Riwayat melewatkan perubahan kapitalisasi atau salah mencatat nilai.');

    $fixture = $db->insert('user_sesendok_biila', [
        'username' => $actor, 'email' => $actor . '@example.invalid', 'nama' => 'Akun uji',
        'password' => 'nilai-sintetis-privat', 'type_user' => 'viewer', 'nama_org' => 'OPD uji',
        'tahun' => 2026, 'tgl_daftar' => '2026-12-07 12:00:00',
    ]);
    $db->update('user_sesendok_biila', ['password' => 'nilai-sintetis-baru'], 'WHERE id=?', [$fixture]);
    $changes = $audit->page('user_sesendok_biila', $actor, 1)['rows'][0]['changes'];
    $assert($changes === [['column' => 'password']], 'Nilai kredensial ikut tercatat.');
} finally {
    $db->rollback();
}

$assert($audit->page('satuan_neo', $actor, 1)['total'] === 0, 'Riwayat tersisa setelah transaksi dibatalkan.');
echo "PASS: Riwayat baris mengikuti transaksi dan menyembunyikan nilai sensitif.\n";
