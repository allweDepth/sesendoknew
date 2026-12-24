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
          data-ak-import-file></div>
      <?php endif; ?>
    </form>
    </div>
    <div class="actions">
      <button class="ui basic cancel button" type="button">Batal</button>
      <button class="ui primary button" type="submit" form="ak-<?= $action ?>-form"><?= $import ? 'Impor dan Buka' : 'Buat Alur Kerja' ?></button>
    </div>
  </div>
