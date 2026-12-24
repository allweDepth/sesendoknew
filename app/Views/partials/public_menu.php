<?php
require_once __DIR__.'/../../Services/OfficialLetterheadPdfService.php';
$identityUser=$_SESSION['user']??[];
$regionalLogo=OfficialLetterheadPdfService::regionalLogoPublicPath($identityUser);
$regionalName=trim((string)($identityUser['nama_pemda']??$identityUser['nama_wilayah']??'Portal Pemerintah Daerah'));
?>
<header class="portal-header">
  <nav class="ui container public-nav" aria-label="Navigasi utama">
    <a href="<?= $escape($pageUrl('home')) ?>" class="brand">
      <?php if($regionalLogo): ?><img src="<?= app_url('/'.$regionalLogo) ?>" alt="Lambang wilayah" width="40" height="43"><?php endif; ?>
      <span><b>seSendok</b><small><?= $escape($regionalName) ?></small></span>
    </a>
    <div class="public-links" id="public-navigation">
      <?php foreach ($pages as $type => [, $name]): ?>
        <a href="<?= $escape($pageUrl($type)) ?>" class="item<?= $active === $type ? ' active' : '' ?>" <?= $active === $type ? 'aria-current="page"' : '' ?>><?= $escape($name) ?></a>
      <?php endforeach; ?>
    </div>
    <div class="public-account">
      <?php if (!empty($_SESSION['user'])): ?>
        <a class="ui button portal-primary" href="<?= app_url('/dashboard') ?>">Dashboard</a>
        <form method="POST" action="<?= app_url('/logout') ?>">
          <input type="hidden" name="_csrf" value="<?= $escape($_SESSION['csrf_token'] ?? '') ?>">
          <button class="ui basic button" type="submit">Logout</button>
        </form>
      <?php else: ?>
        <button type="button" class="ui basic button" id="btnLogin">Masuk</button>
        <button type="button" class="ui button portal-primary" id="btnRegister">Daftar</button>
      <?php endif; ?>
    </div>
    <button type="button" class="ui icon basic button nav-toggle" aria-label="Menu navigasi" aria-controls="public-navigation" aria-expanded="false"><i class="bars icon" aria-hidden="true"></i></button>
  </nav>
</header>
