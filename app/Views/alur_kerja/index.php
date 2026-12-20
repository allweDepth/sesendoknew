<?php
$escape = static fn ($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$base = $escape(app_url('/sakip/alur-kerja'));
$token = $escape($_SESSION['csrf_token']);
?>
<link rel="stylesheet" href="<?= asset_url('/assets/css/alur-kerja.css') ?>">
<section class="ui container ak-list" data-workflow-list aria-labelledby="ak-heading">
  <div class="ak-list-toolbar">
    <h2 class="ui header" id="ak-heading"><i class="sitemap icon" aria-hidden="true"></i><div class="content">Alur Kerja</div></h2>
    <?php if ($canEdit): ?>
    <div class="ui basic icon buttons ak-list-icons" aria-label="Aksi daftar Alur Kerja">
      <?php foreach (['tambah' => ['plus', 'Tambah Alur Kerja'], 'impor' => ['upload', 'Impor .bpm']] as $action => [$icon, $label]): ?>
      <button class="ui button" type="button" title="<?= $label ?>" aria-label="<?= $label ?>"
        data-ak-open-modal="ak-<?= $action ?>" aria-haspopup="dialog"><i class="<?= $icon ?> icon" aria-hidden="true"></i></button>
      <?php endforeach; ?>
      <?php if ($clipboard): ?>
      <button class="ui teal button" type="submit" form="ak-tempel" title="Tempel sebagai Baru" aria-label="Tempel sebagai Baru"><i class="paste icon" aria-hidden="true"></i></button>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
  <?php if ($canEdit): ?>
  <?php if ($clipboard): ?>
  <form method="post" id="ak-tempel" action="<?= $base ?>/tempel"><input type="hidden" name="_csrf" value="<?= $token ?>"></form>
  <?php endif; ?>
  <?php foreach (['tambah' => 'Tambah Alur Kerja', 'impor' => 'Impor .bpm'] as $action => $label): $import = $action === 'impor'; ?>
  <div class="ui small modal" data-ak-modal id="ak-<?= $action ?>" role="dialog" aria-modal="true" aria-labelledby="ak-<?= $action ?>-title">
    <div class="header" id="ak-<?= $action ?>-title"><?= $label ?></div>
    <div class="content">
    <form class="ui form" id="ak-<?= $action ?>-form" method="post" enctype="multipart/form-data" action="<?= $base ?>/simpan">
      <input type="hidden" name="_csrf" value="<?= $token ?>">
      <?php if ($import): ?><input type="hidden" name="import" value="1"><?php endif; ?>
      <div class="required field"><label for="ak-<?= $action ?>-nama">Nama alur kerja</label>
        <input id="ak-<?= $action ?>-nama" name="nama" maxlength="180" required></div>
      <div class="field"><label for="ak-<?= $action ?>-deskripsi">Deskripsi</label>
        <textarea id="ak-<?= $action ?>-deskripsi" name="deskripsi" rows="2" maxlength="1000"></textarea></div>
      <?php if ($import): ?>
      <div class="required field"><label for="ak-bpm-file">File Bizagi .bpm (maksimal 3 MB)</label>
        <input id="ak-bpm-file" type="file" name="model" accept=".bpm" required
          onchange="const name = this.form.elements.nama; if (!name.value && this.files.length) name.value = this.files[0].name.replace(/\.bpm$/i, '').slice(0, 180);"></div>
      <?php endif; ?>
    </form>
    </div>
    <div class="actions">
      <button class="ui basic cancel button" type="button">Batal</button>
      <button class="ui primary button" type="submit" form="ak-<?= $action ?>-form"><?= $import ? 'Impor dan Buka' : 'Buat Alur Kerja' ?></button>
    </div>
  </div>
  <?php endforeach; ?>
  <?php endif; ?>
  <?php if ($flash): ?>
  <div class="ui <?= $flash[0] === 'success' ? 'positive' : 'negative' ?> message" role="status"><?= $escape($flash[1]) ?></div>
  <?php endif; ?>
  <?php if (!$scope): ?>
  <div class="ui info message">Pilih wilayah, satu OPD, dan tahun aktif untuk membuka daftar alur kerja.</div>
  <?php else: ?>
  <div class="table-wrapper table-scroll-region ak-table">
    <table class="ui celled striped selectable modern-data-table table">
      <thead><tr><th scope="col" class="table-col-wide table-sortable">Nama Alur Kerja <i class="sort icon" aria-hidden="true"></i></th><th scope="col" class="table-sortable">Deskripsi <i class="sort icon" aria-hidden="true"></i></th><th scope="col" class="table-col-date table-sortable">Terakhir Diubah <i class="sort icon" aria-hidden="true"></i></th><th scope="col" class="table-action-column" data-sort-disabled>Aksi</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $entry): $id = (int)$entry['id']; ?>
      <tr>
        <td><a href="<?= $base ?>?id=<?= $id ?>&amp;mode=buka"><?= $escape($entry['nama']) ?></a></td>
        <td><?= $escape($entry['deskripsi']) ?></td>
        <td><?= $escape($entry['tgl_update']) ?><br><small><?= $escape($entry['username_update']) ?></small></td>
        <td class="collapsing table-action-column">
          <div class="ui mini basic icon buttons" aria-label="Aksi alur kerja">
            <a class="ui button" href="<?= $base ?>?id=<?= $id ?>&amp;mode=buka" title="Buka .bpm" aria-label="Buka .bpm"><i class="folder open outline icon" aria-hidden="true"></i></a>
            <?php if ($canEdit): ?>
            <a class="ui blue button" href="<?= $base ?>?id=<?= $id ?>" title="Edit" aria-label="Edit"><i class="edit icon" aria-hidden="true"></i></a>
            <?php endif; ?>
            <a class="ui button" href="<?= $base ?>/ekspor?id=<?= $id ?>" title="Ekspor .bpm" aria-label="Ekspor .bpm"><i class="download icon" aria-hidden="true"></i></a>
            <a class="ui green button" href="<?= $base ?>/ekspor?id=<?= $id ?>&amp;format=xlsx" title="Ekspor Excel (.xlsx)" aria-label="Ekspor Excel (.xlsx)"><i class="file excel outline icon" aria-hidden="true"></i></a>
            <button class="ui button" type="submit" form="ak-salin-<?= $id ?>" title="Salin" aria-label="Salin"><i class="copy outline icon" aria-hidden="true"></i></button>
            <?php if ($canEdit): ?>
            <button class="ui red button" type="submit" form="ak-hapus-<?= $id ?>" title="Hapus" aria-label="Hapus"><i class="trash icon" aria-hidden="true"></i></button>
            <?php endif; ?>
          </div>
          <form id="ak-salin-<?= $id ?>" method="post" action="<?= $base ?>/salin">
            <input type="hidden" name="_csrf" value="<?= $token ?>"><input type="hidden" name="id" value="<?= $id ?>">
          </form>
          <?php if ($canEdit): ?>
          <form id="ak-hapus-<?= $id ?>" method="post" action="<?= $base ?>/hapus" data-ak-delete-workflow>
            <input type="hidden" name="_csrf" value="<?= $token ?>"><input type="hidden" name="id" value="<?= $id ?>">
            <input type="hidden" name="versi" value="<?= (int)$entry['versi'] ?>">
          </form>
          <?php endif; ?>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="4" class="ak-empty">Belum ada alur kerja.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>
<script src="<?= asset_url('/assets/js/modules/alur-kerja-ui.js') ?>"></script>
