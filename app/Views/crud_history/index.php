<?php
$escape = static fn ($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$url = static fn (int $target): string => app_url('/riwayat-crud?' . http_build_query(array_replace($filters, ['page' => $target])));
$actions = ['insert' => 'Tambah', 'update' => 'Ubah', 'delete' => 'Hapus', 'restore' => 'Pulihkan'];
?>
<section class="ui segment" aria-label="Riwayat CRUD">
    <h2 class="ui header"><i class="history icon" aria-hidden="true"></i><div class="content">Riwayat CRUD</div></h2>
    <a class="ui basic button" href="<?= $escape(app_url('/riwayat-crud?mode=perubahan')) ?>" data-spa="server">Rincian Perubahan Data</a>
    <form class="ui form" action="<?= $escape(app_url('/riwayat-crud')) ?>" method="get">
        <div class="three fields">
            <div class="field"><label for="historyTable">Nama tabel</label><input id="historyTable" name="table" maxlength="100" value="<?= $escape($filters['table']) ?>"></div>
            <div class="field"><label for="historyActor">Username</label><input id="historyActor" name="username" maxlength="255" value="<?= $escape($filters['username']) ?>"></div>
            <div class="field"><label>&nbsp;</label><button class="ui basic labeled icon button" type="submit"><i class="filter icon" aria-hidden="true"></i>Filter</button></div>
        </div>
    </form>
    <?php if ($flash): ?>
        <div class="ui <?= $flash['success'] ? 'positive' : 'negative' ?> message" role="status"><?= $escape($flash['message']) ?></div>
    <?php endif; ?>
    <table class="ui celled stackable table">
        <caption><?= $escape($total) ?> transaksi tercatat</caption>
        <thead><tr><th>Waktu</th><th>Tabel</th><th>Record</th><th>Transaksi</th><th>Pengguna</th><th>Snapshot</th><th>Pemulihan</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td><?= $escape($row['created_at']) ?></td><td><?= $escape($row['table_name']) ?></td>
                <td><?= $escape($row['record_id']) ?></td><td><?= $escape($actions[$row['action']] ?? $row['action']) ?></td>
                <td><?= $escape($row['username']) ?></td>
                <td><?= $row['has_before'] ? 'Sebelum' : '' ?><?= $row['has_before'] && $row['has_after'] ? ' / ' : '' ?><?= $row['has_after'] ? 'Sesudah' : '' ?><?= !$row['has_before'] && !$row['has_after'] ? 'Hanya metadata' : '' ?></td>
                <td>
                    <?php if ($row['available']): ?>
                    <form method="post" action="<?= $escape(app_url('/riwayat-crud/replay')) ?>" data-crud-replay>
                        <input type="hidden" name="_csrf" value="<?= $escape($_SESSION['csrf_token']) ?>">
                        <input type="hidden" name="log_id" value="<?= $escape($row['id']) ?>">
                        <input type="hidden" name="direction" value="<?= $escape($row['available']) ?>">
                        <?php foreach ($filters as $key => $value): ?>
                            <input type="hidden" name="<?= $escape($key) ?>" value="<?= $escape($value) ?>">
                        <?php endforeach; ?>
                        <button type="submit" class="ui mini basic labeled icon button">
                            <i class="<?= $row['available'] === 'undo' ? 'undo' : 'redo' ?> icon" aria-hidden="true"></i>
                            <?= $row['available'] === 'undo' ? 'Undo' : 'Redo' ?>
                        </button>
                    </form>
                    <?php else: ?><span><?= $row['is_latest'] ? 'Hanya riwayat' : 'Ada transaksi lebih baru' ?></span><?php endif; ?>
                    <?php if ($row['direction']): ?><small><?= $escape(ucfirst($row['direction']) . ' oleh ' . $row['replay_by'] . ' · ' . $row['replay_at']) ?></small><?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="7">Tidak ada transaksi yang cocok.</td></tr><?php endif; ?>
        </tbody>
    </table>
    <?php if ($pages > 1): ?>
        <nav class="ui compact menu" aria-label="Halaman riwayat">
            <?php if ($page > 1): ?><a class="item" href="<?= $escape($url($page - 1)) ?>" data-spa="server"><i class="left chevron icon" aria-hidden="true"></i>Sebelumnya</a><?php endif; ?>
            <span class="item">Halaman <?= $page ?> dari <?= $pages ?></span>
            <?php if ($page < $pages): ?><a class="item" href="<?= $escape($url($page + 1)) ?>" data-spa="server">Berikutnya<i class="right chevron icon" aria-hidden="true"></i></a><?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
