<?php
$choice = static function (string $key, string $label, array $options) use ($escape): void {
  ?><div class="field"><label for="ak-style-<?= $key ?>"><?= $escape($label) ?></label>
    <select id="ak-style-<?= $key ?>" name="<?= $key ?>" data-ak-appearance class="ui fluid compact dropdown">
      <?php foreach ($options as $value => $text): ?><option value="<?= $escape($value) ?>"><?= $escape($text) ?></option><?php endforeach; ?>
    </select></div><?php
};
$numeric = static function (string $key, string $label, int|float $min, int|float $max, int|float $step) use ($escape): void {
  ?><div class="field"><label for="ak-style-<?= $key ?>"><?= $escape($label) ?></label>
    <input type="number" name="<?= $key ?>" id="ak-style-<?= $key ?>" data-ak-appearance min="<?= $min ?>" max="<?= $max ?>" step="any">
  </div><?php
};
$color = static function (string $key, string $label, bool $appearance = true) use ($escape): void {
  ?><div class="field"><label for="ak-style-<?= $key ?>"><?= $escape($label) ?></label>
    <input type="color" id="ak-style-<?= $key ?>" name="<?= $key ?>" <?= $appearance ? 'data-ak-appearance' : '' ?>>
  </div><?php
};
?>
<fieldset class="ak-inspector-section">
  <legend>Tipografi</legend>
  <?php $choice('fontFamily', 'Font', ['Segoe UI'=>'Segoe UI','Helvetica Neue'=>'Helvetica Neue','Arial'=>'Arial','Aptos'=>'Aptos','Calibri'=>'Calibri','Georgia'=>'Georgia','Times New Roman'=>'Times New Roman','Courier New'=>'Courier New','Verdana'=>'Verdana']); ?>
  <div class="ak-property-grid">
    <?php $numeric('fontSize', 'Ukuran (pt)', 6, 72, .5); ?>
    <?php $numeric('lineSpacing', 'Spasi baris', 1, 2.5, .1); ?>
  </div>
  <div class="ak-property-grid">
    <?php $choice('textAlign', 'Perataan', ['left'=>'Kiri','center'=>'Tengah','right'=>'Kanan']); ?>
    <?php $color('textColor', 'Warna teks'); ?>
  </div>
  <div data-ak-field="vertical">
    <?php $choice('verticalAlign', 'Perataan vertikal', ['top'=>'Atas','middle'=>'Tengah','bottom'=>'Bawah']); ?>
  </div>
  <?php $choice('listStyle', 'Daftar', ['none'=>'Tanpa daftar','bullets'=>'Bulatan','dashes'=>'Garis','numbers'=>'Angka','letters'=>'Huruf']); ?>
  <div class="ak-property-grid ak-style-checks">
    <label><input type="checkbox" name="wrapText" data-ak-appearance> Bungkus teks</label>
    <label><input type="checkbox" name="autoContrast" data-ak-appearance> Kontras otomatis</label>
  </div>
  <div class="ak-format-flags" aria-label="Penekanan teks">
    <?php foreach (['bold'=>['bold','Tebal'],'italic'=>['italic','Miring'],'underline'=>['underline','Garis bawah'],'strike'=>['strikethrough','Coret']] as $key => [$icon,$label]): ?>
      <label title="<?= $label ?>"><input type="checkbox" name="<?= $key ?>" data-ak-appearance aria-label="<?= $label ?>"><span><i class="<?= $icon ?> icon" aria-hidden="true"></i></span></label>
    <?php endforeach; ?>
  </div>
</fieldset>
<fieldset class="ak-inspector-section" data-ak-field="fill">
  <legend>Isi</legend>
  <?php $choice('fillMode', 'Jenis isi', ['solid'=>'Warna solid','none'=>'Transparan','gradient'=>'Gradien linear']); ?>
  <div data-ak-fill-colors>
    <?php $color('fill', 'Warna isi', false); ?>
  </div>
  <div class="ak-property-grid" data-ak-gradient>
    <?php $color('gradientColor', 'Warna akhir'); ?>
    <?php $numeric('gradientAngle', 'Sudut (°)', 0, 360, 1); ?>
  </div>
</fieldset>
<fieldset class="ak-inspector-section">
  <legend>Garis dan efek</legend>
  <?php $choice('linePattern', 'Pola', ['auto'=>'Otomatis','solid'=>'Utuh','dash'=>'Putus-putus','dot'=>'Titik','dashdot'=>'Garis dan titik','none'=>'Tanpa garis']); ?>
  <div class="ak-property-grid">
    <?php $color('stroke', 'Warna garis', false); ?>
    <?php $numeric('strokeWidth', 'Ketebalan (px)', .5, 12, .1); ?>
  </div>
  <div class="ak-property-grid">
    <?php $numeric('opacity', 'Opasitas (%)', 0, 100, 1); ?>
    <div data-ak-field="corners"><?php $numeric('cornerRadius', 'Radius sudut (px)', 0, 48, 1); ?></div>
  </div>
  <label class="ak-style-checks"><input type="checkbox" name="lineJumps" data-ak-appearance> Lompatan garis di persilangan</label>
  <div data-ak-field="shadow"><?php $choice('shadow', 'Bayangan', ['none'=>'Tanpa bayangan','soft'=>'Lembut','raised'=>'Timbul']); ?></div>
</fieldset>
<fieldset class="ak-inspector-section" data-ak-field="connectorStyle">
  <legend>Rute dan panah</legend>
  <?php $choice('routing', 'Rute konektor', ['imported'=>'Ikuti titik asli','straight'=>'Lurus','orthogonal'=>'Siku','rounded'=>'Siku membulat','curved'=>'Kurva']); ?>
  <div class="ak-property-grid">
    <?php $choice('arrowEnds', 'Ujung panah', ['auto'=>'Otomatis','none'=>'Tanpa panah','end'=>'Di tujuan','start'=>'Di sumber','both'=>'Kedua ujung']); ?>
    <?php $choice('arrowPosition', 'Posisi panah', ['auto'=>'Otomatis','center'=>'Tengah sisi','edge'=>'Ikuti rute','corner'=>'Sudut','custom'=>'Khusus']); ?>
  </div>
  <div class="ak-property-grid" data-ak-field="arrowAnchor" hidden>
    <?php $choice('arrowSide', 'Sisi tujuan', ['top'=>'Atas','right'=>'Kanan','bottom'=>'Bawah','left'=>'Kiri']); ?>
    <?php $numeric('arrowFraction', 'Posisi sisi (%)', 0, 100, 1); ?>
    <p class="ak-muted-help">Tarik pegangan panah pada diagram untuk memilih titik sambungan.</p>
  </div>
  <div class="ak-property-grid">
    <?php $choice('arrowShape', 'Bentuk panah', ['auto'=>'Otomatis','triangle'=>'Segitiga','open'=>'Terbuka','stealth'=>'Stealth','diamond'=>'Berlian','circle'=>'Lingkaran','hexagon'=>'Heksagon','square'=>'Kotak']); ?>
    <?php $choice('arrowFill', 'Isi panah', ['auto'=>'Otomatis','transparent'=>'Transparan','solid'=>'Warna khusus']); ?>
    <?php $color('arrowColor', 'Warna isi panah'); ?>
    <?php $choice('arrowOutline', 'Pola garis panah', ['auto'=>'Otomatis','solid'=>'Utuh','dash'=>'Putus-putus','dot'=>'Titik','none'=>'Tanpa garis']); ?>
    <?php $color('outlineColor', 'Warna garis panah'); ?>
    <?php $numeric('arrowOutlineWidth', 'Ketebalan garis panah (px)', .5, 8, .1); ?>
    <?php $numeric('arrowSize', 'Ukuran panah (px)', 5, 28, 1); ?>
    <?php $numeric('labelOffset', 'Jarak label (px)', -80, 80, 1); ?>
  </div>
</fieldset>
