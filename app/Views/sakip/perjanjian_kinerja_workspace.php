<?php
$escape = static fn ($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$document = $workspace['agreement'];
$documentId = (int)$document['id'];
$year = (int)$workspace['year'];
$workspaceJson = json_encode($workspace, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
?>
<link rel="stylesheet" href="<?= asset_url('/assets/css/perjanjian-kinerja.css') ?>">
<section class="ui container pk-workspace" data-pk-workspace data-document-id="<?= $documentId ?>"
  data-can-edit="<?= $canEdit ? '1' : '0' ?>" data-csrf="<?= $escape($csrfToken) ?>">
  <div class="pk-toolbar">
    <a class="ui basic button" href="<?= $escape(app_url('/referensi?tbl=perjanjian_kinerja')) ?>" data-spa="server">
      <i class="arrow left icon"></i>Kembali ke daftar
    </a>
    <div class="ui buttons">
      <button class="ui primary button" type="button" data-pk-export><i class="file pdf outline icon"></i>Ekspor PDF</button>
    </div>
  </div>
  <header class="ui segment pk-hero">
    <div>
      <div class="pk-eyebrow">SAKIP · DOKUMEN KINERJA TAHUN <?= $year ?></div>
      <h1 class="ui header"><i class="file signature icon"></i><div class="content">Perjanjian Kinerja</div></h1>
      <p><?= $escape($document['nomor_dokumen']) ?> · <?= $escape($document['nama_opd']) ?> · <?= $escape($document['nama_wilayah']) ?></p>
    </div>
    <div class="ui label <?= $document['jenis_anggaran'] === 'dppa' ? 'orange' : 'blue' ?>">
      Basis <?= strtoupper($escape($document['jenis_anggaran'])) ?>
    </div>
  </header>
  <div data-pk-readiness></div>
  <div class="ui three stackable cards pk-summary" data-pk-summary></div>
  <div class="ui segment">
    <h2 class="ui dividing header"><i class="settings icon"></i><div class="content">Identitas Dokumen dan Penandatangan</div></h2>
    <form class="ui form" data-pk-header-form>
      <div class="two fields">
        <div class="required field"><label>Nomor Dokumen</label><input name="nomor_dokumen" maxlength="100" required value="<?= $escape($document['nomor_dokumen']) ?>"></div>
        <div class="required field"><label>Tanggal Dokumen</label><div class="ui calendar pk-calendar" data-calendar-type="date"><div class="ui input left icon"><i class="calendar icon"></i><input name="tanggal_dokumen" type="text" required autocomplete="off" value="<?= $escape($document['tanggal_dokumen']) ?>"></div></div></div>
      </div>
      <div class="two fields">
        <div class="field"><label>Jenis Perjanjian</label><select class="ui dropdown" name="jenis"><option value="awal" <?= $document['jenis']==='awal'?'selected':'' ?>>Awal</option><option value="perubahan" <?= $document['jenis']==='perubahan'?'selected':'' ?>>Perubahan</option></select></div>
        <div class="field"><label>Basis Anggaran</label><select class="ui dropdown" name="jenis_anggaran"><option value="dpa" <?= $document['jenis_anggaran']==='dpa'?'selected':'' ?>>DPA</option><option value="dppa" <?= $document['jenis_anggaran']==='dppa'?'selected':'' ?>>DPPA</option></select></div>
      </div>
      <div class="two fields">
        <div class="field"><label>Status</label><select class="ui dropdown" name="status"><?php foreach(['draft','diajukan','ditetapkan','direviu'] as $status): ?><option value="<?= $status ?>" <?= $document['status']===$status?'selected':'' ?>><?= strtoupper($status) ?></option><?php endforeach; ?></select></div>
        <div class="field"><label>Tanggal Penetapan</label><div class="ui calendar pk-calendar" data-calendar-type="date"><div class="ui input left icon"><i class="calendar icon"></i><input name="tanggal_penetapan" type="text" autocomplete="off" value="<?= $escape($document['tanggal_penetapan']??'') ?>"></div></div></div>
      </div>
      <div class="pk-signatories">
        <div class="pk-form-section-title"><i class="users icon"></i><div><strong>Penandatangan</strong><span>Pilih pejabat; pilihan awal mengikuti pegawai pembuat dan atasan pada struktur aktif.</span></div></div>
        <div class="two fields">
          <div class="field"><label>Pihak Pertama · Penandatangan</label><select class="ui search dropdown" name="pihak_pertama_struktur_id" data-pk-structures></select></div>
          <div class="field"><label>Pihak Kedua · Atasan / Pimpinan Wilayah</label><select class="ui search dropdown" name="pihak_kedua_ref" data-pk-second-party></select></div>
        </div>
      </div>
      <div class="two fields">
        <div class="field"><label>Dasar Dokumen</label><input name="dasar_dokumen" maxlength="255" value="<?= $escape($document['dasar_dokumen']??'') ?>"></div>
        <div class="field"><label>Keterangan</label><input name="keterangan" maxlength="500" value="<?= $escape($document['keterangan']??'') ?>"></div>
      </div>
      <?php if ($canEdit): ?><button class="ui teal button" type="submit"><i class="save icon"></i>Simpan Identitas</button><?php endif; ?>
      <div class="ui message" data-pk-message hidden></div>
    </form>
    <div class="pk-year-note"><i class="calendar check outline icon"></i>Tahun anggaran mengikuti periode aktif <strong><?= $year ?></strong>. Kolom penandatangan yang datanya belum tersedia akan tetap kosong pada PDF.</div>
  </div>
  <div class="ui segment">
    <div class="pk-section-heading">
      <div><h2 class="ui header"><i class="list alternate outline icon"></i><div class="content">Isi Lembar Perjanjian Kinerja</div></h2><p>Pilih indikator dari Renstra aktif; satuan dan target tahun aktif terisi otomatis. Bagian baris menentukan lembar PDF.</p></div>
      <?php if ($canEdit): ?><button class="ui green button" type="button" data-pk-add><i class="plus icon"></i>Tambah Baris</button><?php endif; ?>
    </div>
    <p>Pagu mengikuti subkegiatan yang dipilih atau program pendukung IKU pada basis DPA/DPPA. Buka rincian subkegiatan untuk melihat kode kegiatan dan pagunya. Pagu program yang sama dapat mendukung lebih dari satu indikator.</p>
    <div data-pk-basis-warning></div>
    <div data-pk-sections><div class="ui active centered inline loader"></div></div>
  </div>
  <div class="ui segment">
    <h2 class="ui dividing header"><i class="money bill alternate outline icon"></i><div class="content">Program dan Pagu <?= strtoupper($escape($document['jenis_anggaran'])) ?></div></h2>
    <div class="ui info message">Pagu diambil dari rincian <?= strtoupper($escape($document['jenis_anggaran'])) ?> yang telah disetujui dan dikunci untuk tahun anggaran aktif.</div>
    <div data-pk-budget></div>
  </div>
  <div class="ui modal pk-detail-modal" data-pk-detail-modal>
    <div class="header" data-pk-modal-title>Tambah Indikator PK</div>
    <div class="scrolling content">
      <form class="ui form" data-pk-detail-form>
        <input type="hidden" name="id">
        <div class="two fields">
          <div class="required field"><label>Bagian Lembar</label><select class="ui dropdown" name="bagian" required></select></div>
          <div class="field"><label>Nomor Urut</label><input type="number" min="1" name="nomor_urut" value="1"></div>
        </div>
        <div class="two fields">
          <div class="field"><label>Pohon Kinerja</label><select class="ui search dropdown" name="pohon_kinerja_id"></select></div>
          <div class="field"><label>Indikator Kinerja dari Renstra</label><select class="ui search dropdown" name="iku_id"></select></div>
        </div>
        <div class="field"><label>Sasaran / Aspek</label><textarea name="sasaran_kinerja" rows="2" required></textarea></div>
        <div class="field"><label>Indikator Kinerja</label><textarea name="indikator_kinerja" rows="2" required></textarea></div>
        <div class="three fields">
          <div class="field"><label>Target Tahunan</label><input type="number" step="0.0001" name="target" required></div>
          <div class="field"><label>Satuan</label><input name="satuan" maxlength="50" required></div>
          <div class="field"><label>Sumber Anggaran</label><select class="ui dropdown" name="sumber_anggaran"><option value="dpa">DPA</option><option value="dppa">DPPA</option><option value="rka">RKA</option><option value="renja">Renja</option><option value="manual">Manual</option></select></div>
        </div>
        <div class="field"><label>Program / Kegiatan</label><input name="program_kegiatan" maxlength="500"></div>
        <div class="two fields">
          <div class="field"><label>Sub Kegiatan DPA / DPPA</label><select class="ui search dropdown" name="kd_sub_keg"></select></div>
          <div class="field"><label>Pagu (otomatis dari sumber terpilih)</label><input type="number" step="0.01" name="anggaran" readonly></div>
        </div>
        <div class="field"><label>Keterangan</label><textarea name="keterangan" rows="2"></textarea></div>
        <div class="ui message" data-pk-detail-message hidden></div>
      </form>
    </div>
    <div class="actions">
      <button class="ui button" type="button" data-pk-modal-close>Batal</button>
      <?php if ($canEdit): ?><button class="ui primary button" type="button" data-pk-detail-save><i class="save icon"></i>Simpan Baris</button><?php endif; ?>
    </div>
  </div>
  <script type="application/json" data-pk-workspace-data><?= $workspaceJson ?></script>
</section>
<script src="<?= asset_url('/assets/js/modules/perjanjian-kinerja.js') ?>"></script>
