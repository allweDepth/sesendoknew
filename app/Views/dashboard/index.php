<?php $compactMessenger=in_array($module,['perencanaan','penganggaran'],true); $hasSchedules=!empty($dashboardStatus['schedules']); $show=fn($v)=>is_numeric($v)&&$v>=1000000?'Rp'.number_format((float)$v,0,',','.'):htmlspecialchars((string)$v); ?>
<div class="ui container module-dashboard" data-dashboard-module="<?= htmlspecialchars($module) ?>">
<section class="dash-hero">
  <div>
    <h1><?= htmlspecialchars($title) ?></h1>
    <p><?= htmlspecialchars($user['nama_org'] ?? 'Pemerintah Daerah') ?></p>
    <span class="ui label dashboard-year"><i class="calendar outline icon" aria-hidden="true"></i>Tahun anggaran <?= $year ?></span>
  </div>
  <?php if (!$compactMessenger): ?><a class="ui button dash-link" href="/pesan-pribadi" data-spa="client" data-title="Pesan Pribadi"><i class="comments outline icon" aria-hidden="true"></i>Pesan Pribadi</a><?php endif; ?>
</section>
<?php if ($module==='utama'): ?>
<section class="ui segment dash-panel" aria-labelledby="dashboard-guide-title">
  <h2 class="ui small header" id="dashboard-guide-title"><i class="book icon" aria-hidden="true"></i><span class="content">Panduan Pengguna seSendok</span></h2>
  <a class="ui primary button" href="<?= app_url('/dashboard/panduan') ?>" download><i class="file pdf outline icon" aria-hidden="true"></i>Unduh PDF</a>
</section>
<?php endif; ?>
<?php if($compactMessenger): ?>
<div class="ui sticky dashboard-messenger-notice">
  <div class="ui small icon info message">
    <i class="bell outline icon"></i>
    <div class="content"><span data-messenger-notification><?= !empty($dashboardStatus['unread']) ? (int)$dashboardStatus['unread'].' pesan belum dibaca.' : 'Belum ada pesan baru.' ?></span> <a href="<?= app_url('/pesan-pribadi') ?>" data-spa="client">Buka Pesan Pribadi</a></div>
  </div>
</div>
<?php endif; ?>
<div class="ui five doubling stackable cards metric-grid"><?php foreach($cards as $c):?><article class="ui fluid card metric-card <?= htmlspecialchars($c['tone']) ?>"><div class="content"><i class="right floated large <?= htmlspecialchars($c['icon']) ?> icon"></i><div class="meta"><?= htmlspecialchars($c['label']) ?></div><div class="metric-value"><?= $show($c['value']) ?></div><div class="description"><?= htmlspecialchars($c['hint']?:'Data sesuai scope pengguna') ?></div></div></article><?php endforeach;?></div>
<div class="ui stackable grid dash-panels"><div class="ten wide column"><section class="ui segment dash-panel"><div class="panel-head"><h3>Ringkasan data</h3><button type="button" class="ui icon basic button dash-refresh" title="Muat ulang dashboard" aria-label="Muat ulang dashboard"><i class="redo icon" aria-hidden="true"></i></button></div><div class="dash-chart"><?php foreach($cards as $c):$n=is_numeric($c['value'])?(float)$c['value']:0;$w=max(4,min(100,$n/$max*100));?><div class="chart-row"><span><?= htmlspecialchars($c['label']) ?></span><div aria-hidden="true"><i style="width:<?= $w ?>%"></i></div><b><?= $show($c['value']) ?></b></div><?php endforeach;?></div></section></div><div class="six wide column"><?php if($hasSchedules): ?>
<section class="ui segment dash-panel" aria-label="Status jadwal input OPD">
  <h3 class="ui header"><i class="calendar check outline icon"></i><div class="content">Status Input OPD<div class="sub header">Wilayah <?= htmlspecialchars($user['kd_wilayah']??'') ?> · TA <?= $year ?> · WITA</div></div></h3>
  <div class="dashboard-schedule-filters" role="group" aria-label="Filter status jadwal">
    <button type="button" class="ui compact button" data-schedule-filter="all" aria-pressed="true">Semua</button>
    <button type="button" class="ui compact button" data-schedule-filter="open" aria-pressed="false">Dibuka</button>
    <button type="button" class="ui compact button" data-schedule-filter="closed" aria-pressed="false">Ditutup</button>
  </div>
  <p class="dashboard-schedule-result" data-schedule-result role="status"></p>
  <div class="ui relaxed divided list" data-dashboard-schedules>
  <?php foreach($dashboardStatus['schedules'] as $stage=>$status): ?>
    <div class="item" data-schedule-state="<?= $status['enabled'] ? 'open' : 'closed' ?>"><div class="right floated content"><span class="ui mini <?= $status['enabled']?'green':'grey' ?> label"><?= $status['enabled']?'Dibuka':'Ditutup' ?></span></div><div class="content"><div class="header"><?= htmlspecialchars($status['label']) ?></div><div class="description"><?= htmlspecialchars($status['status']) ?></div></div></div>
  <?php endforeach; ?>
  </div>
  <a class="ui small basic button" href="<?= app_url('/pengaturan') ?>" data-spa="server"><i class="calendar alternate outline icon"></i>Lihat Jadwal</a>
</section>
<?php else: ?><section class="ui segment dash-panel messenger-card"><span class="eyebrow">PUSAT AKTIVITAS</span><h3><i class="comments outline icon"></i> Messenger</h3><p>Koordinasikan koreksi dokumen, pagu, dan tindak lanjut tanpa keluar dari ruang kerja.</p><div class="quick-chat"><i class="user circle icon"></i><div><b>Ruang koordinasi OPD</b><small>Status pesan dan percakapan tersedia real-time.</small></div><span class="ui green empty circular label"></span></div><a class="ui fluid teal button" href="/pesan-pribadi" data-spa="client">Lihat percakapan <i class="arrow right icon"></i></a></section><?php endif; ?></div></div>
<section class="ui segment dash-panel workflow">
  <h3>Akses cepat</h3>
  <div class="workflow-steps">
    <?php foreach ([
        ['Renstra', 'project diagram', '/renstra', 'Perencanaan/Renstra'],
        ['Renja', 'tasks', '/renja', 'Perencanaan/Renja'],
        ['RKA', 'calculator', '/rka', 'Penganggaran/RKA'],
        ['DPA', 'file alternate', '/dpa', 'Penganggaran/DPA'],
        ['Realisasi', 'chart bar', '/kontrak?tbl=__laporan', 'Realisasi/Dashboard'],
        ['Evaluasi Renja', 'check circle', '/referensi?tbl=evaluasi_renja', 'SAKIP/Evaluasi Renja'],
    ] as [$step, $icon, $url, $pageTitle]): ?>
      <a href="<?= app_url($url) ?>" data-spa="client" data-title="<?= $pageTitle ?>"><i class="<?= $icon ?> icon" aria-hidden="true"></i><b><?= $step ?></b><i class="angle right icon workflow-arrow" aria-hidden="true"></i></a>
    <?php endforeach; ?>
  </div>
</section>
</div>
<style>.module-dashboard{padding:12px 0 50px!important}.dash-hero{background:radial-gradient(circle at 85% 20%,rgba(84,200,255,.35),transparent 24%),linear-gradient(135deg,#102a43,#146da8);color:#fff;border-radius:22px;padding:30px;display:flex;justify-content:space-between;align-items:center;box-shadow:0 18px 46px rgba(16,42,67,.22);margin-bottom:18px}.dash-hero h1{font-size:2.25rem;margin:5px 0}.eyebrow{font-size:.72rem;letter-spacing:.14em;font-weight:800;opacity:.72}.metric-grid{margin-top:0!important}.metric-card{border:0!important;border-radius:17px!important;box-shadow:0 9px 25px rgba(25,45,65,.09)!important;border-top:4px solid #2185d0!important}.metric-card.green{border-color:#21ba45!important}.metric-card.orange{border-color:#f2711c!important}.metric-card.violet{border-color:#6435c9!important}.metric-card.teal{border-color:#00b5ad!important}.metric-value{font-size:1.65rem;font-weight:800;color:#18344f;margin:10px 0;overflow-wrap:anywhere}.dash-panel{border:1px solid #e6edf3;border-radius:18px;padding:22px;height:100%;box-shadow:0 8px 26px rgba(20,45,70,.06)}.panel-head{display:flex;align-items:flex-start;gap:12px;justify-content:space-between}.panel-head>.button{flex:0 0 auto;align-self:flex-start}.metric-grid.ui.cards>.card{min-width:0}.metric-card .metric-value{font-size:1.35rem}.dash-panels>.column>.ui.segment{margin:0}.dash-chart{display:grid;gap:15px;margin-top:22px}.chart-row{display:grid;grid-template-columns:150px 1fr 140px;gap:12px;align-items:center}.chart-row>div{height:12px;background:#edf3f7;border-radius:10px;overflow:hidden}.chart-row i{display:block;height:100%;border-radius:10px;background:linear-gradient(90deg,#00b5ad,#2185d0)}.chart-row b{text-align:right}.quick-chat{display:flex;gap:12px;align-items:center;padding:16px;background:#f4fafb;border-radius:13px;margin:20px 0}.quick-chat .icon{font-size:2rem;color:#00a39b}.quick-chat div{flex:1}.quick-chat small{display:block;color:#718096}.workflow{margin-top:14px}.workflow-steps{display:grid;grid-template-columns:repeat(6,1fr);gap:10px;margin-top:18px}.workflow-steps div{position:relative;text-align:center;padding:18px 8px;background:#f7fafc;border-radius:12px}.workflow-steps i{display:block;font-size:1.6rem;color:#2185d0;margin-bottom:7px}.workflow-steps small{position:absolute;top:7px;right:8px;color:#9aa9b7}@media(max-width:800px){.dash-hero{display:block}.dash-hero .button{margin-top:15px}.chart-row{grid-template-columns:100px 1fr}.chart-row b{display:none}.workflow-steps{grid-template-columns:repeat(2,1fr)}}</style>
