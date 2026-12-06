<?php
$h = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
$labels = [
  'PA_KPA' => 'Pengguna Anggaran / KPA',
  'PPK' => 'PPK',
  'PPTK' => 'PPTK',
  'PPK_SKPD' => 'Pejabat Penatausahaan Keuangan',
  'BENDAHARA' => 'Bendahara',
  'PEJABAT_PENGADAAN' => 'Pejabat Pengadaan',
  'PEJABAT_LAINNYA' => 'Pejabat Lainnya',
];
?>
<div class="ui container" id="personnelOfficials">
  <?php if ($forbidden): ?>
    <div class="ui negative message">Role ini tidak memiliki akses ke daftar pejabat tahunan.</div>
  <?php else: ?>
    <div class="ui clearing segment">
      <?php if ($canOpenManagement): ?>
        <a class="ui right floated basic primary button" href="/user_opd?tab=pejabat" data-spa="client" data-title="User &amp; Role OPD/Kelola">
          <i class="users cog icon"></i> User &amp; Role OPD
        </a>
      <?php endif; ?>
      <h2 class="ui header"><i class="id badge outline icon"></i><span class="content">
        Daftar Pejabat Tahunan <span class="sub header">Pejabat yang sedang berlaku pada tahun <?= $h($year) ?></span>
      </span></h2>
    </div>
    <div class="table-scroll-region">
      <table class="ui celled striped table">
        <thead><tr><th scope="col">Nama ASN</th><th scope="col">Jabatan</th><?php if ($allOpds): ?><th scope="col">Kode OPD</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
          <tr>
            <td><?= $h($row['nama'] ?: '—') ?></td>
            <td><?= $h($labels[$row['jenis_pejabat']] ?? $row['jenis_pejabat']) ?></td>
            <?php if ($allOpds): ?><td><?= $h($row['kd_opd']) ?></td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="<?= $allOpds ? 3 : 2 ?>">Belum ada pejabat yang sedang berlaku.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>
