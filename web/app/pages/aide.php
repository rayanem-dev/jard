<?php
declare(strict_types=1);
$i = ['fr' => 1, 'en' => 2, 'ar' => 3][langue()];
ob_start();
foreach (require __DIR__ . '/../aide_source.php' as $id => $p): ?>
<section class="carte" id="<?= e($id) ?>"><h2><?= e($p[$i][0]) ?></h2><p><?= e($p[$i][1]) ?></p></section>
<?php endforeach;
page(t('aide'), (string)ob_get_clean());
