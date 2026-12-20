<?php
$simulationDropdown = static function (string $name, string $label, string $placeholder): void {
  ?><div class="field" data-ak-sim-field="<?= $name ?>">
    <label id="ak-sim-label-<?= $name ?>"><?= $label ?></label>
    <div class="ui fluid selection dropdown" data-ak-sim-select="<?= $name ?>" aria-labelledby="ak-sim-label-<?= $name ?>">
      <input type="hidden" name="<?= $name ?>">
      <i class="dropdown icon" aria-hidden="true"></i>
      <div class="default text"><?= $placeholder ?></div>
      <div class="menu"></div>
    </div>
  </div><?php
};
?>
<section id="ak-simulation-panel" class="ak-simulation" aria-label="Simulasi Alur Kerja" hidden>
  <h3>Simulasi Alur Kerja</h3>
  <form class="ui small form" data-ak-sim-form>
    <?php $simulationDropdown('mode', 'Mode', 'Pilih mode simulasi');
      $simulationDropdown('scenario', 'Skenario', 'Pilih skenario');
      $simulationDropdown('comparison', 'Bandingkan dengan', 'Pilih skenario pembanding');
      $simulationDropdown('start', 'Event Mulai', 'Pilih event mulai'); ?>
    <div class="two fields">
      <div class="field"><label for="ak-sim-cases">Kasus per replikasi</label><input id="ak-sim-cases" name="cases" type="number" min="1" max="20000" value="100" required></div>
      <div class="field"><label for="ak-sim-replications">Replikasi</label><input id="ak-sim-replications" name="replications" type="number" min="1" max="25" value="1" required></div>
    </div>
    <div class="two fields">
      <div class="field"><label for="ak-sim-interval">Jeda kedatangan (menit)</label><input id="ak-sim-interval" name="interval" type="number" min="0" step="any" max="525600" value="0" required></div>
      <div class="field"><label for="ak-sim-seed">Seed</label><input id="ak-sim-seed" name="seed" type="number" min="0" max="4294967295" value="42" required></div>
    </div>

    <div class="grouped fields">
      <div class="field" data-ak-sim-field="importedArrivals" hidden><div class="ui checkbox"><input id="ak-sim-imported" type="checkbox" name="importedArrivals"><label for="ak-sim-imported">Pola kedatangan dari BPSim</label></div></div>
      <div class="field"><div class="ui checkbox"><input id="ak-sim-resources" type="checkbox" name="resources" checked><label for="ak-sim-resources">Kapasitas dan biaya sumber daya</label></div></div>
      <div class="field"><div class="ui checkbox"><input id="ak-sim-calendars" type="checkbox" name="calendars"><label for="ak-sim-calendars">Kalender kerja BPSim</label></div></div>
    </div>

    <div class="ui fluid accordion" data-ak-sim-accordion>
      <div class="title"><i class="dropdown icon" aria-hidden="true"></i>Pengaturan lanjutan</div>
      <div class="content">
        <div class="field"><label for="ak-sim-duration">Durasi aktivitas bawaan (menit)</label><input id="ak-sim-duration" name="duration" type="number" min="0" max="525600" step="any" value="60" required></div>
        <div class="field"><label for="ak-sim-horizon">Batas waktu (menit, 0 tanpa batas)</label><input id="ak-sim-horizon" name="horizon" type="number" min="0" max="525600" step="any" value="0" required></div>
        <div class="field"><label for="ak-sim-capacity">Kapasitas per sumber daya manual</label><input id="ak-sim-capacity" name="capacity" type="number" min="1" max="10000" value="1" required></div>
        <?php $simulationDropdown('activity', 'Aktivitas', 'Pilih aktivitas'); ?>
        <div data-ak-sim-activity hidden>
          <div class="field"><label for="ak-sim-activity-duration">Durasi khusus (menit)</label><input id="ak-sim-activity-duration" type="number" min="0" step="any" max="525600" placeholder="Ikuti skenario"></div>
          <div class="field"><label for="ak-sim-activity-pool">Nama sumber daya bersama</label><input id="ak-sim-activity-pool" type="text" maxlength="100" placeholder="Ikuti skenario"></div>
          <div class="field"><label for="ak-sim-activity-units">Unit yang dibutuhkan</label><input id="ak-sim-activity-units" type="number" min="1" max="10000" value="1"></div>
        </div>
        <?php $simulationDropdown('route', 'Cabang gateway', 'Pilih cabang'); ?>
        <div class="field" data-ak-sim-weight hidden>
          <label for="ak-sim-route-weight">Bobot relatif atau peluang inklusif (0–1)</label><input id="ak-sim-route-weight" type="number" min="0" step="any" max="1000000" placeholder="Ikuti skenario">
        </div>
      </div>
    </div>
    <div class="ak-sim-actions">
      <button type="submit" class="ui small primary labeled icon button" data-ak-sim-run><i class="play icon" aria-hidden="true"></i>Jalankan</button>
      <button type="button" class="ui small basic button" data-ak-sim-stop hidden>Hentikan</button>
    </div>
    <div class="ui tiny indicating progress" data-ak-sim-progress role="progressbar" aria-label="Progres simulasi" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" hidden><div class="bar"></div></div>
    <div class="ui small message" role="status" data-ak-sim-feedback hidden></div>
  </form>
  <section class="ak-sim-results" aria-label="Hasil simulasi" data-ak-sim-results hidden>
    <div class="ak-sim-result-heading">
      <h3>Hasil</h3>
      <button type="button" class="ui mini basic icon button" title="Unduh hasil CSV" aria-label="Unduh hasil CSV" data-ak-sim-csv>
        <i class="download icon" aria-hidden="true"></i>
      </button>
    </div>
    <div class="ui tiny icon buttons ak-sim-trace" data-ak-sim-trace aria-label="Jejak satu kasus" hidden>
      <button type="button" class="ui button" data-ak-sim-step="-1" title="Langkah sebelumnya" aria-label="Langkah sebelumnya"><i class="step backward icon" aria-hidden="true"></i></button>
      <button type="button" class="ui button" data-ak-sim-step="1" title="Langkah berikutnya" aria-label="Langkah berikutnya"><i class="step forward icon" aria-hidden="true"></i></button>
    </div>
    <p data-ak-sim-trace-label aria-live="polite" hidden></p>
    <div data-ak-sim-output></div>
  </section>
</section>
