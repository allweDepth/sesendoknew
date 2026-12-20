<?php
$escape = static fn ($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$base = $escape(app_url('/sakip/alur-kerja'));
$id = (int)$row['id'];
$requestedCanvas = is_string($_GET['diagram'] ?? null) ? $_GET['diagram'] : '';
$canvasIndex = array_search($requestedCanvas, array_column($canvases, 'key'), true);
$initialCanvas = $canvases[$canvasIndex === false ? 0 : $canvasIndex];
$activeCanvas = $initialCanvas['key'];
$toolButton = static function (string $tool, string $label, string $asset, bool $active = false) use ($escape): void {
  ?><button type="button" class="ak-tool" data-ak-tool="<?= $tool ?>" title="<?= $escape($label) ?>" aria-label="<?= $escape($label) ?>" aria-pressed="<?= $active ? 'true' : 'false' ?>">
    <img src="<?= asset_url('/assets/img/alur-kerja/'.$asset.'.svg') ?>" alt="" width="25" height="25" draggable="false">
  </button><?php
};
?>
<link rel="stylesheet" href="<?= asset_url('/assets/css/alur-kerja.css') ?>">
<section class="ak-editor" data-workflow-editor aria-labelledby="ak-editor-title" data-canvas="<?= $escape($activeCanvas) ?>"
  data-ak-worker="<?= asset_url('/assets/js/modules/alur-kerja-simulation-worker.js') ?>">
  <header class="ak-editor-heading">
    <div class="ak-doc-title">
      <a href="<?= $base ?>" class="ui small basic icon button" title="Kembali ke Daftar Alur Kerja" aria-label="Kembali ke Daftar Alur Kerja"><i class="arrow left icon" aria-hidden="true"></i></a>
      <h1 id="ak-editor-title"><?= $escape($row['nama']) ?></h1>
    </div>
    <div class="ak-actions">
      <div class="ui small basic icon buttons" aria-label="Aksi berkas">
        <?php if ($canEdit): ?><button class="ui button" type="button" title="Informasi Alur Kerja" aria-label="Informasi Alur Kerja" data-ak-open-modal="ak-info" aria-haspopup="dialog"><i class="info circle icon" aria-hidden="true"></i></button><?php endif; ?>
        <a class="ui button" href="<?= $base ?>/ekspor?id=<?= $id ?>" data-ak-export title="Ekspor .bpm" aria-label="Ekspor .bpm"><i class="download icon" aria-hidden="true"></i></a>
        <a class="ui green button" href="<?= $base ?>/ekspor?id=<?= $id ?>&amp;format=xlsx" data-ak-export title="Ekspor Excel (.xlsx)" aria-label="Ekspor Excel (.xlsx)"><i class="file excel outline icon" aria-hidden="true"></i></a>
        <button class="ui button" type="button" title="Ekspor SVG" aria-label="Ekspor SVG" data-ak-vector="svg"><i class="bezier curve icon" aria-hidden="true"></i></button>
        <button class="ui button" type="button" title="Ekspor PNG" aria-label="Ekspor PNG" data-ak-vector="png"><i class="file image outline icon" aria-hidden="true"></i></button>
      </div>
      <button class="ui small basic button" type="button" data-ak-open-modal="ak-desktop" aria-haspopup="dialog">CERMatrixLab</button>
      <?php if ($canEdit): ?>
      <button class="ui small primary button" type="submit" form="ak-save"><i class="save outline icon" aria-hidden="true"></i>Simpan</button>
      <?php elseif ($canManage): ?>
      <a class="ui small primary button" href="<?= $base ?>?id=<?= $id ?>"><i class="edit outline icon" aria-hidden="true"></i>Edit</a>
      <?php endif; ?>
    </div>
  </header>
  <?php if ($canEdit): ?>
  <div class="ui small modal" data-ak-modal id="ak-info" role="dialog" aria-modal="true" aria-labelledby="ak-info-title">
    <div class="header" id="ak-info-title">Informasi Alur Kerja</div>
    <div class="content">
      <form id="ak-save" class="ui form" method="post" action="<?= $base ?>/simpan">
        <input type="hidden" name="_csrf" value="<?= $escape($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="versi" value="<?= (int)$row['versi'] ?>">
        <div class="required field"><label for="ak-name">Nama alur kerja</label><input id="ak-name" name="nama" maxlength="180" value="<?= $escape($row['nama']) ?>" required></div>
        <div class="field"><label for="ak-desc">Deskripsi</label><textarea id="ak-desc" name="deskripsi" maxlength="1000" rows="3"><?= $escape($row['deskripsi']) ?></textarea></div>
      </form>
    </div>
    <div class="actions">
      <button class="ui basic cancel button" type="button">Tutup</button>
      <button class="ui primary button" type="submit" form="ak-save">Simpan</button>
    </div>
  </div>
  <?php elseif ($row['deskripsi'] !== ''): ?><p class="ak-description"><?= $escape($row['deskripsi']) ?></p><?php endif; ?>
  <div class="ui small modal" data-ak-modal id="ak-desktop" role="dialog" aria-modal="true" aria-labelledby="ak-desktop-title">
    <div class="header" id="ak-desktop-title">Buka di CERMatrixLab</div>
    <div class="content">
      <p>Unduh versi tersimpan, kemudian pilih <strong>Schedule → Process Flow → Open BPM</strong> di CERMatrixLab.</p>
      <a class="ui small basic blue button" data-ak-export href="<?= $base ?>/ekspor?id=<?= $id ?>"><i class="download icon" aria-hidden="true"></i>Unduh .bpm</a>
      <?php if ($canEdit): ?>
      <div class="ui divider"></div>
      <form id="ak-replace-form" method="post" class="ui form" enctype="multipart/form-data" action="<?= $base ?>/simpan" data-ak-replace>
        <input type="hidden" name="_csrf" value="<?= $escape($_SESSION['csrf_token']) ?>">
        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="versi" value="<?= (int)$row['versi'] ?>">
        <input type="hidden" name="nama" value="<?= $escape($row['nama']) ?>">
        <input type="hidden" name="deskripsi" value="<?= $escape($row['deskripsi']) ?>">
        <input type="hidden" name="replace" value="1">
        <div class="required field"><label for="ak-replacement">Berkas hasil Export BPM dari CERMatrixLab</label><input type="file" id="ak-replacement" name="model" accept=".bpm" required></div>
      </form>
      <?php endif; ?>
    </div>
    <div class="actions">
      <button class="ui basic cancel button" type="button">Tutup</button>
      <?php if ($canEdit): ?><button class="ui primary button" type="submit" form="ak-replace-form">Perbarui Diagram</button><?php endif; ?>
    </div>
  </div>
  <div class="ui <?= ($flash[0] ?? '') === 'error' ? 'negative' : 'positive' ?> message" role="status" data-ak-status <?= $flash ? '' : 'hidden' ?>><?= $escape($flash[1] ?? '') ?></div>
  <div class="ak-board">
    <div class="ak-toolbar">
      <div class="ak-diagrams"><i class="project diagram icon" aria-hidden="true"></i>
        <div class="ui small search selection dropdown" id="ak-diagram" aria-label="Pilih diagram">
          <input type="hidden" value="<?= $escape($activeCanvas) ?>" data-ak-canvas>
          <i class="dropdown icon" aria-hidden="true"></i>
          <div class="text"><?= $escape(($initialCanvas['sub'] ? '↳ ' : '').$initialCanvas['title']) ?></div>
          <div class="menu">
            <?php foreach ($canvases as $canvas): ?>
            <div class="<?= $canvas['key'] === $activeCanvas ? 'active selected ' : '' ?>item" data-value="<?= $escape($canvas['key']) ?>">
              <?= $escape(($canvas['sub'] ? '↳ ' : '').$canvas['title']) ?>
            </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      <?php if ($canEdit): ?>
      <div class="ui mini basic icon buttons" aria-label="Penyuntingan">
        <button type="button" class="ui button" data-ak-copy title="Salin Elemen" aria-label="Salin Elemen"><i class="copy outline icon" aria-hidden="true"></i></button>
        <button type="button" class="ui button" data-ak-paste title="Tempel Elemen" aria-label="Tempel Elemen"><i class="paste icon" aria-hidden="true"></i></button>
      </div>
      <?php endif; ?>
      <div class="ui mini basic icon buttons" aria-label="Tampilan dan validasi">
        <button type="button" class="ui button" data-ak-validate title="Periksa Alur" aria-label="Periksa Alur"><i class="check circle outline icon" aria-hidden="true"></i></button>
        <button type="button" class="ui button" data-ak-grid title="Kisi" aria-label="Kisi" aria-pressed="false"><i class="th icon" aria-hidden="true"></i></button>
        <?php if ($canEdit): ?><button type="button" class="ui button active" data-ak-snap title="Snap" aria-label="Snap" aria-pressed="true"><i class="magnet icon" aria-hidden="true"></i></button><?php endif; ?>
      </div>
      <button type="button" class="ui mini basic labeled icon button" data-ak-open-simulation aria-controls="ak-simulation-panel" aria-pressed="false">
        <i class="play circle outline icon" aria-hidden="true"></i>Simulasi
      </button>
      <div class="ak-zoom ui mini basic icon buttons" aria-label="Perbesaran">
        <button type="button" class="ui button" data-ak-zoom="out" title="Perkecil" aria-label="Perkecil"><i class="minus icon" aria-hidden="true"></i></button>
        <button type="button" class="ui button ak-zoom-value" data-ak-zoom="fit" title="Muat Seluruh Diagram" aria-label="Muat Seluruh Diagram"><i class="expand icon" aria-hidden="true"></i><span data-ak-scale></span></button>
        <button type="button" class="ui button" data-ak-zoom="in" title="Perbesar" aria-label="Perbesar"><i class="plus icon" aria-hidden="true"></i></button>
      </div>
    </div>
    <div class="ak-workspace<?= $canEdit ? ' editable' : '' ?>">
      <?php if ($canEdit): ?>
      <aside class="ak-palette" aria-label="Palet BPMN">
        <div class="ak-palette-select"><?php $toolButton('select', 'Pilih dan Geser', 'select', true); ?></div>
        <section aria-label="BPMN">
          <h3>BPMN</h3>
          <div class="ak-palette-grid">
          <?php foreach ([
            'start' => ['Mulai', 'shape_start'], 'event' => ['Event Antara', 'shape_intermediate'], 'end' => ['Selesai', 'shape_end'],
            'task' => ['Aktivitas', 'shape_activity'], 'user' => ['Tugas Pengguna', 'shape_userTask'], 'service' => ['Tugas Layanan', 'shape_serviceTask'],
            'exclusive' => ['Gateway Eksklusif', 'shape_exclusive'], 'parallel' => ['Gateway Paralel', 'shape_parallel'],
            'inclusive' => ['Gateway Inklusif', 'shape_inclusive'],
          ] as $tool => [$label, $asset]) $toolButton($tool, $label, $asset); ?>
          </div>
        </section>
        <section aria-label="Konektor">
          <h3>Konektor</h3>
          <div class="ak-palette-grid">
            <?php $toolButton('connect', 'Alur Urutan', 'connector_sequence'); ?>
            <?php $toolButton('message', 'Alur Pesan', 'connector_message'); ?>
            <?php $toolButton('association', 'Asosiasi', 'connector_association'); ?>
          </div>
        </section>
        <section aria-label="Swimlane">
          <h3>Swimlane</h3>
          <div class="ak-palette-grid">
            <button type="button" class="ak-tool" data-ak-lane title="Tambah Lajur" aria-label="Tambah Lajur"><img src="<?= asset_url('/assets/img/alur-kerja/shape_lane.svg') ?>" width="25" height="25" alt=""></button>
          </div>
        </section>
      </aside>
      <?php endif; ?>
      <div class="ak-stage">
        <div class="ak-viewport"><svg data-ak-svg xmlns="http://www.w3.org/2000/svg" aria-label="Kanvas diagram BPMN" role="group" tabindex="0"></svg></div>
      </div>
    </div>
    <footer class="ak-statusbar"><span data-ak-hint aria-live="polite"></span><span data-ak-count></span></footer>
  </div>
  <template data-ak-inspector>
      <section class="ak-properties" aria-label="Panel kanan Alur Kerja">
        <nav class="ui tiny two item secondary pointing menu ak-inspector-tabs" aria-label="Panel Alur Kerja">
          <button type="button" class="active item" data-ak-tab="properties" aria-pressed="true" aria-controls="ak-properties-panel">Properti</button>
          <button type="button" class="item" data-ak-tab="simulation" aria-pressed="false" aria-controls="ak-simulation-panel">Simulasi</button>
        </nav>
        <section id="ak-properties-panel" aria-label="Properti elemen">
        <h3>Properti</h3>
        <p class="ak-empty-properties" data-ak-no-selection>Pilih elemen atau konektor.</p>
        <form class="ui small form" data-ak-properties hidden>
          <p class="ak-selection-kind" data-ak-kind></p>
          <details open>
            <summary>Teks</summary>
            <div class="field"><label for="ak-element-name">Nama</label><input id="ak-element-name" name="name" maxlength="250" <?= $canEdit ? '' : 'readonly' ?>></div>
            <div class="field" data-ak-field="docs"><label for="ak-element-docs">Dokumentasi</label><textarea id="ak-element-docs" name="docs" maxlength="8000" rows="3" <?= $canEdit ? '' : 'readonly' ?>></textarea></div>
            <div class="field" data-ak-field="condition"><label for="ak-element-condition">Kondisi</label><textarea id="ak-element-condition" name="condition" maxlength="4000" rows="2" <?= $canEdit ? '' : 'readonly' ?>></textarea></div>
          </details>
          <?php if ($canEdit): ?>
          <details open>
            <summary>Gaya</summary>
            <div class="two fields">
              <div class="field" data-ak-field="fill"><label for="ak-fill">Isi</label><input id="ak-fill" type="color" name="fill"></div>
              <div class="field" data-ak-field="stroke"><label for="ak-stroke">Garis</label><input id="ak-stroke" type="color" name="stroke"></div>
            </div>
          </details>
          <details data-ak-field="box" open>
            <summary>Atur</summary>
            <div class="two fields">
              <div class="field"><label for="ak-x">X</label><input id="ak-x" type="number" name="x" min="-99000" max="99000" step="any"></div>
              <div class="field"><label for="ak-y">Y</label><input id="ak-y" type="number" name="y" min="-99000" max="99000" step="any"></div>
            </div>
            <div class="two fields">
              <div class="field"><label for="ak-width">Lebar</label><input id="ak-width" type="number" name="width" min="12" max="100000" step="any"></div>
              <div class="field"><label for="ak-height">Tinggi</label><input id="ak-height" type="number" name="height" min="12" max="100000" step="any"></div>
            </div>
          </details>
          <div class="ak-inspector-actions">
            <button type="submit" class="ui small primary button">Terapkan</button>
            <button type="button" class="ui small basic red icon button" data-ak-delete title="Hapus Elemen" aria-label="Hapus Elemen"><i class="trash icon" aria-hidden="true"></i></button>
          </div>
          <?php endif; ?>
        </form>
        </section>
        <?php require __DIR__.'/simulation.php'; ?>
      </section>
  </template>
  <script type="application/json" data-ak-data><?= json_encode($canvases, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) ?></script>
</section>
<script src="<?= asset_url('/assets/js/modules/alur-kerja-ui.js') ?>"></script>
<script src="<?= asset_url('/assets/js/modules/alur-kerja-simulation.js') ?>"></script>
<script src="<?= asset_url('/assets/js/modules/alur-kerja.js') ?>"></script>
