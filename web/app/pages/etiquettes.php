<?php
declare(strict_types=1);
$u = exiger(JARD_ROLES); $c = (int)$u['client_id'];
$id = (int)($_GET['id'] ?? 0);
$l = $id ? array_filter([article($c, $id)]) : rows('SELECT * FROM articles WHERE client_id = ? AND actif = 1 ORDER BY designation LIMIT 300', [$c]);
ob_start(); ?>
<p class="noprint"><button type="button" data-imprimer><?= e(t('imprimer')) ?></button></p>
<div class="etiquettes"><?php foreach ($l as $a): $v = $a['code_barres'] ?: ($a['code'] ?: $a['uid']); ?>
  <figure><div data-qr="<?= e($v) ?>"></div><figcaption><strong><?= e($a['designation']) ?></strong><br><bdi><?= e($v) ?></bdi></figcaption></figure>
<?php endforeach; ?></div>
<script src="assets/qrcode.js"></script>
<?php
page(t('etiquettes'), (string)ob_get_clean());
