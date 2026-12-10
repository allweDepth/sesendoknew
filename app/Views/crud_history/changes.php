<?php
$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$url = static fn(int $target): string => app_url('/riwayat-crud?' . http_build_query([
    ...$filters, 'mode' => 'perubahan', 'page' => $target,
]));
$actions = ['insert' => 'Tambah', 'update' => 'Ubah', 'delete' => 'Hapus', 'restore' => 'Pulihkan'];
$display = static fn($value): string => $value === null ? 'Kosong' : ($value === '' ? 'Teks kosong' : (string)$value);
?>
<section class="ui segment" aria-label="Rincian perubahan data">
    <h2 class="ui header">Rincian Perubahan Data</h2>
    <a class="ui basic button" href="<?= $escape(app_url('/riwayat-crud')) ?>" data-spa="server">Riwayat CRUD dan Undo/Redo</a>
    <?php if (!$available): ?>
        <p class="ui warning message">Pencatatan perubahan belum aktif pada database ini.</p>
    <?php else: ?>
        <form class="ui form" method="get" action="<?= $escape(app_url('/riwayat-crud')) ?>">
            <input type="hidden" name="mode" value="perubahan">
            <div class="three fields">
                <div class="field"><label for="auditTable">Nama tabel</label><input id="auditTable" name="table" maxlength="100" value="<?= $escape($filters['table']) ?>"></div>
                <div class="field"><label for="auditUser">Username atau akun basis data</label><input id="auditUser" name="username" maxlength="255" value="<?= $escape($filters['username']) ?>"></div>
                <div class="field"><label>&nbsp;</label><button class="ui basic button" type="submit">Filter</button></div>
            </div>
        </form>
        <table class="ui celled stackable table">
            <caption><?= $escape($total) ?> perubahan tercatat</caption>
            <thead><tr><th>Waktu</th><th>Pengguna</th><th>Tabel dan kunci data</th><th>Aksi</th><th>Perubahan</th></tr></thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td><?= $escape($row['occurred_at']) ?></td>
                    <td><?= $escape($row['username']) ?><?php if ($row['actor_role']): ?><br><small><?= $escape($row['actor_role']) ?></small><?php endif; ?></td>
                    <td><?= $escape($row['table_name']) ?><br><code><?= $escape($row['row_key']) ?></code><br>
                        <small><?= $escape(implode(' / ', array_filter([$row['kd_wilayah'], $row['kd_opd'], $row['tahun']]))) ?></small></td>
                    <td><?= $escape($actions[$row['operation']]) ?></td>
                    <td>
                        <?php if ($row['changes']): ?>
                            <details>
                                <summary><?= count($row['changes']) ?> kolom</summary>
                                <ul>
                                <?php foreach ($row['changes'] as $change): ?>
                                    <li><code><?= $escape($change['column']) ?></code>
                                        <?php if (array_key_exists('before', $change)): ?>
                                            <span><?= $escape($display($change['before'])) ?> → <?= $escape($display($change['after'])) ?></span>
                                        <?php else: ?><small>Nilai disembunyikan</small><?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                                </ul>
                            </details>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="5">Tidak ada perubahan yang cocok.</td></tr><?php endif; ?>
            </tbody>
        </table>
        <?php if ($pages > 1): ?>
            <nav class="ui compact menu" aria-label="Halaman perubahan">
                <?php if ($page > 1): ?><a class="item" href="<?= $escape($url($page - 1)) ?>" data-spa="server">Sebelumnya</a><?php endif; ?>
                <span class="item">Halaman <?= $escape($page) ?> dari <?= $escape($pages) ?></span>
                <?php if ($page < $pages): ?><a class="item" href="<?= $escape($url($page + 1)) ?>" data-spa="server">Berikutnya</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
