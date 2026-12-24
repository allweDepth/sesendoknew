<?php
$escape = static fn ($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$base = $escape(app_url('/sakip/alur-kerja'));
$id = (int)$row['id'];
$requestedCanvas = is_string($_GET['diagram'] ?? null) ? $_GET['diagram'] : '';
$canvasIndex = array_search($requestedCanvas, array_column($canvases, 'key'), true);
$initialCanvas = $canvases[$canvasIndex === false ? 0 : $canvasIndex];
$activeCanvas = $initialCanvas['key'];
$showGallery = ($_GET['view'] ?? '') === 'grid' || (count($canvases) > 32 && $canvasIndex === false && !isset($_GET['view']));
$toolButton = static function (string $tool, string $label, string $asset, bool $active = false) use ($escape): void {
  ?><button type="button" class="ak-tool" data-ak-tool="<?= $tool ?>" title="<?= $escape($label) ?>" aria-label="<?= $escape($label) ?>" aria-pressed="<?= $active ? 'true' : 'false' ?>">
    <?php if (str_starts_with($asset, 'icon:')): ?><i class="<?= $escape(substr($asset, 5)) ?> icon" aria-hidden="true"></i>
    <?php else: ?><img src="<?= asset_url('/assets/img/alur-kerja/'.$asset.'.svg') ?>" alt="" width="25" height="25" draggable="false"><?php endif; ?>
  </button><?php
};
?>
<link rel="stylesheet" href="<?= asset_url('/assets/css/alur-kerja.css') ?>">
<section class="ak-editor" data-workflow-editor aria-labelledby="ak-editor-title" data-workflow-id="<?= $id ?>" data-workflow-version="<?= (int)$row['versi'] ?>" data-canvas="<?= $escape($activeCanvas) ?>" data-ak-view="<?= $showGallery ? 'grid' : 'diagram' ?>"
  data-ak-worker="<?= asset_url('/assets/js/modules/alur-kerja-simulation-worker.js') ?>">
  <header class="ak-editor-heading">
    <div class="ak-doc-title">
      <a href="<?= $base ?>" class="ui small basic icon button" title="Kembali ke Daftar Alur Kerja" aria-label="Kembali ke Daftar Alur Kerja"><i class="arrow left icon" aria-hidden="true"></i></a>
      <h1 id="ak-editor-title"><?= $escape($row['nama']) ?></h1>
    </div>
    <div class="ak-actions">
      <div class="ui small basic icon buttons" aria-label="Aksi berkas">
        <?php if ($canManage): ?><button class="ui button" type="button" title="Buka dan Impor File BPM" aria-label="Buka dan Impor File BPM" data-ak-open-modal="ak-impor" aria-haspopup="dialog"><i class="folder open outline icon" aria-hidden="true"></i></button><?php endif; ?>
        <?php if ($canEdit): ?><button class="ui button" type="button" title="Ganti Berkas BPM" aria-label="Ganti Berkas BPM" data-ak-open-modal="ak-desktop" aria-haspopup="dialog"><i class="upload icon" aria-hidden="true"></i></button><?php endif; ?>
        <?php if ($canEdit): ?><button class="ui button" type="button" title="Informasi Alur Kerja" aria-label="Informasi Alur Kerja" data-ak-open-modal="ak-info" aria-haspopup="dialog"><i class="info circle icon" aria-hidden="true"></i></button><?php endif; ?>
        <a class="ui button" href="<?= $base ?>/ekspor?id=<?= $id ?>" data-ak-export title="Ekspor .bpm" aria-label="Ekspor .bpm"><i class="download icon" aria-hidden="true"></i></a>
        <a class="ui green button" href="<?= $base ?>/ekspor?id=<?= $id ?>&amp;format=xlsx" data-ak-export title="Ekspor Excel (.xlsx)" aria-label="Ekspor Excel (.xlsx)"><i class="file excel outline icon" aria-hidden="true"></i></a>
        <button class="ui button" type="button" title="Ekspor SVG" aria-label="Ekspor SVG" data-ak-vector="svg"><i class="bezier curve icon" aria-hidden="true"></i></button>
        <button class="ui button" type="button" title="Ekspor PNG" aria-label="Ekspor PNG" data-ak-vector="png"><i class="file image outline icon" aria-hidden="true"></i></button>
      </div>
      <?php if (!$canEdit): ?><button class="ui small basic button" type="button" data-ak-open-modal="ak-desktop" aria-haspopup="dialog">CERMatrixLab</button><?php endif; ?>
      <?php if ($canEdit): ?>
      <button class="ui small primary button" type="submit" form="ak-save"><i class="save outline icon" aria-hidden="true"></i>Simpan</button>
      <?php elseif ($canManage): ?>
      <a class="ui small primary button" data-ak-edit-link data-spa="server" href="<?= $base ?>?id=<?= $id ?>&amp;diagram=<?= rawurlencode($activeCanvas) ?>"><i class="edit outline icon" aria-hidden="true"></i>Edit</a>
      <?php endif; ?>
    </div>
  </header>
  <?php if ($canManage):
    $token = $escape($_SESSION['csrf_token']);
    $action = 'impor';
    $label = 'Buka dan Impor File BPM';
    $import = true;
    require __DIR__.'/file_modal.php';
  endif; ?>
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
    <div class="header" id="ak-desktop-title"><?= $canEdit ? 'Ganti Berkas BPM' : 'Buka di CERMatrixLab' ?></div>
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
      <div class="ui mini basic icon buttons" aria-label="Navigasi diagram">
        <button type="button" class="ui button" data-ak-back title="Diagram Sebelumnya" aria-label="Diagram Sebelumnya" disabled><i class="arrow left icon" aria-hidden="true"></i></button>
        <button type="button" class="ui button" data-ak-gallery-toggle title="Galeri Diagram" aria-label="Galeri Diagram" aria-controls="ak-gallery" aria-pressed="false"><i class="th large icon" aria-hidden="true"></i></button>
        <button type="button" class="ui button" data-ak-link-map title="Tautan Antardiagram" aria-label="Tautan Antardiagram" aria-controls="ak-gallery" aria-pressed="false"><i class="sitemap icon" aria-hidden="true"></i></button>
      </div>
      <?php if ($canEdit): ?>
      <div class="ui mini basic icon buttons" aria-label="Penyuntingan">
        <button type="button" class="ui button" data-ak-undo title="Urungkan" aria-label="Urungkan" disabled><i class="undo icon" aria-hidden="true"></i></button>
        <button type="button" class="ui button" data-ak-redo title="Ulangi" aria-label="Ulangi" disabled><i class="redo icon" aria-hidden="true"></i></button>
        <button type="button" class="ui button" data-ak-copy title="Salin Elemen" aria-label="Salin Elemen"><i class="copy outline icon" aria-hidden="true"></i></button>
        <button type="button" class="ui button" data-ak-paste title="Tempel Elemen" aria-label="Tempel Elemen"><i class="paste icon" aria-hidden="true"></i></button>
        <button type="button" class="ui button" data-ak-copy-style title="Salin Gaya Warna" aria-label="Salin Gaya Warna"><i class="paint brush icon" aria-hidden="true"></i></button>
        <button type="button" class="ui button" data-ak-paste-style title="Tempel Gaya Warna" aria-label="Tempel Gaya Warna" disabled><i class="fill drip icon" aria-hidden="true"></i></button>
      </div>
      <?php endif; ?>
      <div class="ui mini basic icon buttons" aria-label="Tampilan dan validasi">
        <button type="button" class="ui button" data-ak-validate title="Periksa Alur" aria-label="Periksa Alur"><i class="check circle outline icon" aria-hidden="true"></i></button>
        <button type="button" class="ui button" data-ak-grid title="Kisi Kanvas" aria-label="Kisi Kanvas" aria-pressed="false"><i class="grid layout icon" aria-hidden="true"></i></button>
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
    <section id="ak-gallery" class="ak-gallery" aria-labelledby="ak-gallery-heading" hidden>
      <header class="ak-gallery-heading">
        <div><h2 class="ui small header" id="ak-gallery-heading">Galeri Diagram</h2><p data-ak-gallery-status role="status"></p></div>
        <div class="ui small icon input"><input type="search" data-ak-gallery-search aria-label="Cari diagram, level, atau lajur" placeholder="Cari diagram, level, atau lajur"><i class="search icon" aria-hidden="true"></i></div>
        <div class="ak-gallery-filters" aria-label="Pengaturan galeri">
          <div class="ui small selection dropdown" data-ak-gallery-group aria-label="Kelompokkan diagram">
            <input type="hidden" value="level"><i class="dropdown icon" aria-hidden="true"></i><div class="text">Level</div>
            <div class="menu"><div class="item" data-value="level">Level</div><div class="item" data-value="file">Berkas</div><div class="item" data-value="type">Jenis</div><div class="item" data-value="links">Tautan</div></div>
          </div>
          <div class="ui small selection dropdown" data-ak-gallery-sort aria-label="Urutkan diagram">
            <input type="hidden" value="file"><i class="dropdown icon" aria-hidden="true"></i><div class="text">Urutan File</div>
            <div class="menu"><div class="item" data-value="file">Urutan File</div><div class="item" data-value="name">Nama</div><div class="item" data-value="type">Jenis</div></div>
          </div>
        </div>
      </header>
      <div class="ak-gallery-results" data-ak-gallery-results></div>
    </section>
    <div class="ak-workspace<?= $canEdit ? ' editable' : '' ?>">
      <?php if ($canEdit): ?>
      <aside class="ak-palette" aria-label="Palet BPMN">
        <div class="ak-palette-select"><?php $toolButton('select', 'Pilih dan Geser', 'select', true); ?></div>
        <section aria-label="BPMN">
          <h3>BPMN</h3>
          <div class="ak-palette-grid">
          <?php foreach ([
            'task' => ['Aktivitas', 'shape_activity'], 'user' => ['Tugas Pengguna', 'shape_userTask'], 'service' => ['Tugas Layanan', 'shape_serviceTask'],
            'subprocess' => ['Subproses', 'icon:plus square outline'], 'start' => ['Mulai', 'shape_start'], 'event' => ['Event Antara', 'shape_intermediate'],
            'end' => ['Selesai', 'shape_end'], 'exclusive' => ['Gateway Eksklusif', 'shape_exclusive'], 'parallel' => ['Gateway Paralel', 'shape_parallel'],
            'inclusive' => ['Gateway Inklusif', 'shape_inclusive'], 'pool' => ['Tambah Pool', 'icon:window maximize outline'], 'lane' => ['Tambah Lajur', 'shape_lane'],
            'group' => ['Grup', 'icon:object group outline'], 'phase' => ['Fase', 'icon:columns'], 'dataObject' => ['Objek Data', 'icon:file alternate outline'],
            'dataStore' => ['Penyimpanan Data', 'icon:database'], 'annotation' => ['Anotasi', 'icon:sticky note outline'],
          ] as $tool => [$label, $asset]) $toolButton($tool, $label, $asset); ?>
          </div>
        </section>
        <section aria-label="Konektor">
          <h3>Konektor</h3>
          <div class="ak-palette-grid">
            <?php $toolButton('connect', 'Alur Urutan', 'connector_sequence'); ?>
            <?php $toolButton('association', 'Asosiasi', 'connector_association'); ?>
            <?php $toolButton('message', 'Alur Pesan', 'connector_message'); ?>
            <?php $toolButton('dependency', 'Dependensi Visual', 'icon:share square outline'); ?>
            <?php $toolButton('diagram', 'Konektor Diagram', 'icon:random'); ?>
            <?php $toolButton('dataInput', 'Asosiasi Data Masuk', 'icon:sign in alternate'); ?>
            <?php $toolButton('dataOutput', 'Asosiasi Data Keluar', 'icon:sign out alternate'); ?>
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
          <div class="ak-inspector-selection"><i class="sitemap icon" aria-hidden="true"></i><div><strong data-ak-selection-title></strong><span data-ak-kind></span></div></div>
          <nav class="ui tiny three item secondary menu ak-property-tabs" aria-label="Pengaturan elemen">
            <button type="button" class="active item" data-ak-property-tab="text" aria-pressed="true">Teks</button>
            <?php if ($canEdit): ?><button type="button" class="item" data-ak-property-tab="style" aria-pressed="false">Gaya</button><?php endif; ?>
            <button type="button" class="item" data-ak-property-tab="arrange" aria-pressed="false">Atur</button>
          </nav>
          <section data-ak-property-panel="text">
          <button type="button" class="ui small basic fluid button ak-linked-diagram" data-ak-linked-diagram hidden></button>
          <?php if ($canEdit && count(array_filter($canvases, static fn ($diagram) => !$diagram['sub'])) > 1): ?>
          <div class="field" data-ak-field="subflow" hidden>
            <label for="ak-subflow">Diagram Tujuan</label>
            <select id="ak-subflow" class="ui fluid search dropdown" name="subflow">
              <option value="">Pilih diagram tujuan</option>
              <?php foreach ($canvases as $diagram): if ($diagram['sub']) continue; ?>
              <option value="<?= $escape($diagram['key']) ?>"><?= $escape($diagram['title']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <?php endif; ?>
          <div class="field"><label for="ak-element-name">Nama atau label</label><textarea id="ak-element-name" name="name" rows="2" maxlength="250" <?= $canEdit ? '' : 'readonly' ?>></textarea></div>
          <div class="field" data-ak-field="docs"><label for="ak-element-docs">Dokumentasi</label><textarea id="ak-element-docs" name="docs" maxlength="8000" rows="5" <?= $canEdit ? '' : 'readonly' ?>></textarea></div>
          <div class="field" data-ak-field="performanceTree" hidden>
            <label for="ak-performance-tree">Pohon Kinerja terkait</label>
            <select id="ak-performance-tree" name="performanceTreeId" class="ui fluid search dropdown" <?= $canEdit ? '' : 'disabled' ?>>
              <option value="">Tidak ditautkan</option>
              <?php foreach ($performanceTreeNodes as $treeNode): ?>
              <option value="<?= (int)$treeNode['id'] ?>"><?= $escape(strtoupper((string)$treeNode['jenjang']).' | '.$treeNode['kode_kinerja'].' - '.$treeNode['uraian_kinerja']) ?></option>
              <?php endforeach; ?>
            </select>
            <?php if (!$performanceTreeNodes): ?><small>Belum ada item Pohon Kinerja pada OPD dan tahun aktif.</small><?php endif; ?>
          </div>
          <?php if ($canEdit): ?>
          <div class="field" data-ak-field="taskType" hidden>
            <label for="ak-task-kind">Tipe aktivitas</label>
            <select id="ak-task-kind" name="taskKind" class="ui fluid dropdown">
              <option value="task">Aktivitas umum</option><option value="user">Pengguna</option><option value="service">Layanan</option>
              <option value="manual">Manual</option><option value="script">Skrip</option><option value="send">Kirim</option>
              <option value="receive">Terima</option><option value="rule">Aturan bisnis</option>
            </select>
          </div>
          <div class="field" data-ak-field="sequenceMode" hidden>
            <label for="ak-sequence-mode">Tipe alur urutan</label>
            <select id="ak-sequence-mode" name="sequenceMode" class="ui fluid dropdown">
              <option value="normal">Normal</option><option value="conditional">Bersyarat</option><option value="default">Bawaan</option>
            </select>
          </div>
          <?php endif; ?>
          <div class="field" data-ak-field="condition"><label for="ak-element-condition">Kondisi alur</label><textarea id="ak-element-condition" name="condition" maxlength="4000" rows="3" <?= $canEdit ? '' : 'readonly' ?>></textarea></div>
          </section>
          <?php if ($canEdit): ?>
          <section data-ak-property-panel="style" hidden>
            <div class="ak-style-preview"><svg viewBox="0 0 240 78" data-ak-style-preview aria-hidden="true"></svg></div>
            <div class="ak-style-presets" data-ak-field="presets" aria-label="Prasetel warna">
              <?php foreach (['#ffffff'=>'Netral','#e5f1ff'=>'Biru','#dff4ed'=>'Hijau','#fff2d6'=>'Kuning','#fbe6eb'=>'Merah','#eee8fd'=>'Ungu'] as $color => $label): ?>
              <button type="button" data-ak-style-preset="<?= $color ?>" style="--preset:<?= $color ?>" title="<?= $label ?>" aria-label="Prasetel <?= $label ?>"></button>
              <?php endforeach; ?>
            </div>
            <?php require __DIR__.'/appearance.php'; ?>
          </section>
          <?php endif; ?>
          <section data-ak-property-panel="arrange" hidden>
            <fieldset class="ak-inspector-section" data-ak-field="box">
              <legend>Posisi dan ukuran</legend>
              <div class="ak-property-grid">
                <?php foreach (['x'=>'X','y'=>'Y','width'=>'Lebar','height'=>'Tinggi'] as $key => $label): ?>
                <div class="field"><label for="ak-<?= $key ?>"><?= $label ?></label><input id="ak-<?= $key ?>" type="number" name="<?= $key ?>" min="<?= in_array($key, ['width','height']) ? '12' : '-100000' ?>" max="100000" step="any" <?= $canEdit ? '' : 'readonly' ?>></div>
                <?php endforeach; ?>
              </div>
            </fieldset>
            <fieldset class="ak-inspector-section" data-ak-field="connections">
              <legend>Hubungan</legend>
              <div class="ui list ak-property-connections" data-ak-connections></div>
            </fieldset>
          </section>
          <?php if ($canEdit): ?>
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
<script src="<?= asset_url('/assets/js/modules/alur-kerja-gallery.js') ?>"></script>
<script src="<?= asset_url('/assets/js/modules/alur-kerja-simulation.js') ?>"></script>
<script src="<?= asset_url('/assets/js/modules/alur-kerja-appearance.js') ?>"></script>
<script src="<?= asset_url('/assets/js/modules/alur-kerja.js') ?>"></script>
