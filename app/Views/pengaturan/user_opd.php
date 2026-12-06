<?php $h = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); ?>
<div class="ui container" id="opdUsersPage">
  <div class="ui clearing segment">
    <button class="ui right floated primary button" id="newOpdUser" type="button"><i class="plus icon"></i> Tambah User</button>
    <div id="opdEmployeeLoadError" class="ui negative message" hidden role="alert"></div>
    <h2 class="ui header"><i class="users cog blue icon"></i><span class="content">
      <?= $regional ? 'Pengaturan User & Tim Anggaran Daerah' : 'User & Role OPD' ?>
      <span class="sub header">Tahun aktif <?= (int)$user['tahun'] ?></span>
    </span></h2>
  </div>
  <div class="ui top attached tabular menu opd-menu">
    <a class="active item" tabindex="0" data-tab="opd-users">Akun &amp; Role Login</a>
    <a class="item" tabindex="0" data-tab="opd-officials">Pejabat Tahunan</a>
    <a class="item" tabindex="0" data-tab="opd-access">Akses per Menu</a>
    <?php if ($regional): ?><a class="item" tabindex="0" data-tab="regional-tapd">Tim Anggaran Daerah</a><?php endif; ?>
  </div>
  <div class="ui bottom attached active tab segment" data-tab="opd-users">
    <div class="table-scroll-region" style="overflow-x:auto">
      <table class="ui celled striped table" style="min-width:800px">
        <thead><tr><th>ASN</th><th>Username</th><th>Role / OPD</th><th>NIP / Kontak</th><th>Status</th><th>Aksi</th></tr></thead>
        <tbody id="opdUserRows"><tr><td colspan="6">Menyiapkan daftar user OPD…</td></tr></tbody>
      </table>
    </div>
  </div>
  <div class="ui bottom attached tab segment" data-tab="opd-officials">
    <?php if ($officialScopeReady): ?>
      <div class="ui clearing basic segment">
        <div class="ui right floated buttons">
          <a class="ui basic icon button" href="/export?tabel=pejabat_tahunan_kelola" aria-label="Unduh daftar pejabat">
            <i class="download icon"></i>
          </a>
          <?php if ($canManageOfficials): ?>
            <button class="ui primary button" type="button" data-ui="open-form"
                data-action="add" data-tbl="pejabat_tahunan_kelola"><i class="plus icon"></i> Tambah Pejabat</button>
          <?php endif; ?>
        </div>
        <p>Catat penetapan pejabat, nomor SK, masa berlaku, dan subkegiatan untuk dokumen OPD.</p>
      </div>
      <div class="table-wrapper">
        <table class="ui compact celled striped table">
          <thead></thead><tbody id="opdOfficialsRows"></tbody>
          <tfoot><tr><th colspan="100%"><div id="opdOfficialsPages"></div></th></tr></tfoot>
        </table>
      </div>
    <?php else: ?>
      <div class="ui info message">Pilih satu OPD pada pemilih lingkup untuk membuka Pejabat Tahunan.</div>
    <?php endif; ?>
  </div>
  <div class="ui bottom attached tab segment" data-tab="opd-access">
    <div class="ui form">
      <div class="field"><label id="opdPreviewRoleLabel">Role yang ditinjau</label>
        <div id="opdPreviewRole" class="ui search selection dropdown" aria-labelledby="opdPreviewRoleLabel">
          <input type="hidden" value="<?= $h($user['type_user']) ?>"><i class="dropdown icon"></i>
          <div class="default text">Pilih role</div>
          <div class="menu">
            <?php foreach ($roleMatrix as $code => $spec): ?>
              <div class="item" data-value="<?= $h($code) ?>"><?= $h($spec['label']) ?></div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
    <p class="ui small message">Izin berikut berlaku menurut role. Aksi pada data tertentu juga bergantung pada lingkup OPD, penugasan, jadwal, dan status dokumen.</p>
    <div id="opdMenuAccess"></div>
  </div>
  <?php if ($regional): ?><div class="ui bottom attached tab segment" data-tab="regional-tapd">
      <form class="ui form segment" id="tapdAssignmentForm">
        <h3 class="ui header">Penugasan Tim Anggaran Pemerintah Daerah</h3>
        <div class="three fields">
          <div class="required field"><label>Pegawai Wilayah</label><div class="ui fluid search selection dropdown employee-picker"><input type="hidden" name="pegawai_id"><i class="dropdown icon"></i><div class="default text">Cari nama atau NIP ASN</div><div class="menu"></div></div></div>
          <div class="required field"><label>Jabatan Tim</label><input name="jabatan"
              placeholder="Ketua/Wakil Ketua/Anggota"></div>
          <div class="field"><label>Urutan</label><input type="number" min="1" name="urutan" value="1"></div>
        </div>
        <div class="three fields">
          <div class="required field"><label>Berlaku mulai</label><div class="ui calendar user-calendar" data-calendar-type="date"><div class="ui input left icon"><i class="calendar icon"></i><input type="text" name="tanggal_mulai" autocomplete="off"></div></div></div>
          <div class="required field"><label>Berlaku sampai</label><div class="ui calendar user-calendar" data-calendar-type="date"><div class="ui input left icon"><i class="calendar icon"></i><input type="text" name="tanggal_selesai" autocomplete="off"></div></div></div>
          <div class="field"><label>&nbsp;</label><button class="ui primary button" type="submit">Simpan
              Penugasan</button></div>
        </div>
      </form>
      <div class="ui relaxed divided list" id="tapdActiveList"></div>
    </div><?php endif; ?>
  <script type="application/json" id="opdUsersConfig"><?= json_encode([
    'regional' => $regional, 'year' => (int)$user['tahun'], 'canAssign' => $canAssign,
    'canManageOfficials' => $canManageOfficials,
    'assignmentRoles' => $assignmentRoles, 'roles' => $roleMatrix, 'menuAccess' => $menuAccess,
  ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
</div>

<div class="ui right vertical sidebar opd-user-sidebar" id="opdUserSidebar" role="dialog" aria-modal="true"
    aria-labelledby="opdUserTitle" inert>
  <div class="flyout-container">
    <div class="flyout-body ui basic segment">
      <button class="ui right floated icon button close-opd-editor" type="button" aria-label="Tutup editor"><i class="close icon"></i></button>
      <h3 class="ui header" id="opdUserTitle"></h3>
      <div class="ui pointing secondary menu opd-editor-tabs">
        <a class="active item" tabindex="0" data-tab="opd-profile">Akun</a>
        <a class="item" tabindex="0" data-tab="opd-editor-access">Akses Menu</a>
        <a class="item" tabindex="0" data-tab="opd-assignments">Subkegiatan</a>
      </div>
      <div class="ui negative message" id="opdUserError" hidden role="alert"></div>
      <form class="ui form" id="opdUserForm" novalidate>
        <input type="hidden" name="id">
        <div class="ui active tab" data-tab="opd-profile">
          <div class="required field"><label id="opdEmployeeLabel">Nama ASN</label>
            <div class="ui fluid search selection dropdown employee-picker" aria-labelledby="opdEmployeeLabel">
              <input type="hidden" name="pegawai_id"><i class="dropdown icon"></i>
              <div class="default text">Cari nama atau NIP ASN</div><div class="menu"></div>
            </div>
            <div id="opdEmployeeInfo" class="ui small message" hidden></div>
          </div>
          <div class="required field"><label for="opdUsername">Username</label><input id="opdUsername" name="username" required></div>
          <div class="required field"><label for="opdEmail">Email Login</label><input id="opdEmail" type="email" name="email" required></div>
          <div class="required field"><label for="opdRole">Role</label>
            <div id="opdRole" class="ui fluid search selection dropdown"><input type="hidden" name="type_user">
              <i class="dropdown icon"></i><div class="default text">Pilih role</div>
              <div class="menu">
                <?php foreach ($roles as $code): ?><div class="item" data-value="<?= $h($code) ?>"><?= $h($roleMatrix[$code]['label']) ?></div><?php endforeach; ?>
              </div>
            </div>
          </div>
          <div class="field"><label for="opdPassword">Password <small id="opdPasswordHint"></small></label>
            <input id="opdPassword" type="password" name="password" minlength="8" autocomplete="new-password">
          </div>
          <div class="ui toggle checkbox"><input type="checkbox" name="disable" value="1"><label>Nonaktifkan login</label></div>
        </div>
        <div class="ui tab" data-tab="opd-editor-access"><div id="opdEditorMenuAccess"></div></div>
        <div class="ui tab" data-tab="opd-assignments">
          <div id="opdAssignmentStatus" class="ui message" role="status"></div>
          <div id="opdOfficialAssignments" hidden></div>
          <div id="opdAssignmentRows"></div>
          <button id="newOpdAssignment" class="ui small basic primary button" type="button" hidden><i class="plus icon"></i> Tambah Subkegiatan</button>
          <button id="retryOpdAssignments" class="ui small basic button" type="button" hidden>Muat ulang</button>
        </div>
      </form>
    </div>
    <div class="flyout-footer ui right aligned segment">
      <button class="ui button close-opd-editor" type="button">Batal</button>
      <button class="ui primary button" type="submit" form="opdUserForm" id="saveOpdUser">Simpan</button>
    </div>
  </div>
</div>
<style>
  #opdUserSidebar {
    width: min(100%, 560px) !important;
    background: #fff;
  }
  body.dark-mode #opdUserSidebar {
    background: #1b1c1d;
  }
  #opdUserSidebar [hidden], #opdUsersPage [hidden] { display: none !important; }
  #opdUsersPage .opd-menu { flex-wrap: wrap; }
  #opdUserSidebar .flyout-body { margin-bottom: 0; }
  #opdUserSidebar .flyout-footer { margin: 0; }
  #opdUserSidebar .opd-assignment-row .ui.dropdown > .text { overflow-wrap: anywhere; }
  .opd-access-table .label { margin: 0 .2em .25em 0; }
</style>
