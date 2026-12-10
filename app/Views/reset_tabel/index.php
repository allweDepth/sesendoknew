<?php

if (isset($backupRegion)) {
?>
<div class="ui container">
    <div class="ui segment">
        <h3 class="ui header"><i class="download icon"></i> Backup SQL Wilayah</h3>
        <p>Cadangan data wilayah <?= htmlspecialchars($backupRegion, ENT_QUOTES, 'UTF-8') ?> mencakup semua OPD, semua tahun, dan data Wall milik wilayah ini.</p>
        <p>Pesan pribadi, grup, dan file unggahan tidak disertakan dalam unduhan wilayah.</p>
        <a class="ui primary labeled icon button" href="<?= htmlspecialchars(app_url('/reset_tabel/backup'), ENT_QUOTES, 'UTF-8') ?>" download>
            <i class="download icon"></i> Unduh Backup SQL Wilayah
        </a>
    </div>
</div>
<?php
    return;
}

$escape = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>

<div class="ui container" data-module="reset_tabel">
    <section class="ui segment">
        <h2 class="ui header">Backup dan Reset Tabel</h2>
        <a class="ui primary labeled icon button" href="<?= $escape(app_url('/reset_tabel/backup')) ?>" download>
            <i class="download icon"></i> Unduh Backup SQL
        </a>
        <p style="margin-top: 1rem">Pemulihan cadangan SQL dilakukan melalui prosedur administrasi pada database kosong.</p>
    </section>

    <table class="ui celled stackable table">
        <thead><tr><th>Tabel</th><th>Perkiraan baris</th><th>Aksi</th></tr></thead>
        <tbody>
            <?php foreach ($tables as $table): ?>
                <tr>
                    <td><?= $escape($table['TABLE_NAME']) ?></td>
                    <td data-reset-count><?= number_format((int)$table['TABLE_ROWS'], 0, ',', '.') ?></td>
                    <td><button type="button" class="ui negative basic button" data-action="reset"
                                data-table="<?= $escape($table['TABLE_NAME']) ?>">Kosongkan tabel</button></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
