<?php
declare(strict_types=1);
/* Import (avec aperçu avant application) et export CSV / Excel / JSON. */
require_once __DIR__ . '/../import.php';
$u = exiger(JARD_ROLES); $c = (int)$u['client_id']; $gere = peut_gerer($u);

if (($_GET['export'] ?? null) !== null) {
    $f = $_GET['export'];
    if ($f === 'json') telecharger('jard-inventaire.json', (string)json_encode(exporter_inventaire($c, null, 0, 100000), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    $feuilles = feuilles_export($c);
    if ($f === 'xlsx') telecharger('jard-inventaire.xlsx', ecrire_xlsx(array_map(fn($l) => ['lignes' => $l], $feuilles)));
    if (is_string($f) && isset($feuilles[$f])) telecharger("jard-$f.csv", ecrire_csv($feuilles[$f]));
    introuvable();
}

$apercu = null;
if ($post) {
    if (!$gere) refuser();   // le lecteur et le magasinier exportent seulement
    $action = poste('action', 20);
    try {
        if ($action === 'analyser' || $action === 'json') {
            $f = $_FILES['fichier'] ?? null;
            if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > 8_000_000) throw new Refus('fichier_illisible');
            if ($action === 'json') {
                $env = json_decode((string)file_get_contents($f['tmp_name']), true);
                if (!is_array($env)) throw new Refus('fichier_illisible');
                $r = importer_inventaire($c, $env, 'fichier');
                $n = array_count_values(array_column($r, 'statut'));
                journal('import_json', json_encode($n), $c, (int)$u['id']);
                message(t('import_json_resultat', ['crees' => $n['cree'] ?? 0, 'deja' => ($n['deja_recu'] ?? 0) + ($n['rattache'] ?? 0), 'refus' => $n['refuse'] ?? 0]));
                aller('echanges');
            }
            $_SESSION['import'] = import_preparer($c, lire_tableur($f['tmp_name'], $f['name']));
        } elseif ($action === 'appliquer') {
            $p = $_SESSION['import'] ?? null;
            if (!$p || $p['client'] !== $c) throw new Refus('formulaire_expire');
            $r = import_appliquer($c, $p, is_array($_POST['lieu'] ?? null) ? $_POST['lieu'] : [], $u['nom']);
            unset($_SESSION['import']);
            journal('import', json_encode($r), $c, (int)$u['id']);
            message(t('import_resultat', $r));
        } elseif ($action === 'abandonner') unset($_SESSION['import']);
    } catch (Refus $r) { message(t($r->getMessage()), 'erreur'); }
    aller('echanges');
}
$apercu = ($_SESSION['import']['client'] ?? null) === $c ? $_SESSION['import'] : null;
ob_start(); ?>
<?php if (!$gere): elseif ($apercu): $a = import_apercu($c, $apercu); ?>
<form method="post" action="./?p=echanges" class="carte"><?= champ_csrf() ?><h2><?= e(t('verifier_appliquer')) ?></h2>
  <p><?= e(t('apercu_import', $a['chiffres'])) ?></p>
  <p class="discret"><?= e(t('colonnes_reconnues')) ?> : <?= e(implode(', ', array_keys($apercu['colonnes']))) ?></p>
  <?php foreach ($a['lieux'] as $i => $l): ?>
    <label><?= e($l['texte']) ?> (<?= (int)$l['n'] ?>)<select name="lieu[<?= $i ?>]">
      <option value="0"><?= e(t('nouvel_emplacement')) ?></option>
      <option value="<?= (int)$l['proche']['id'] ?>"<?= $l['score'] >= 0.9 ? ' selected' : '' ?>><?= e(t('meme_lieu', ['nom' => $l['proche']['nom']])) ?></option></select></label>
  <?php endforeach; ?>
  <button name="action" value="appliquer"><?= e(t('appliquer')) ?></button><button class="lien" name="action" value="abandonner"><?= e(t('abandonner')) ?></button></form>
<?php else: ?>
<form method="post" action="./?p=echanges" enctype="multipart/form-data" class="carte"><?= champ_csrf() ?><h2><?= e(t('importer_tableur')) ?></h2>
  <p class="discret"><?= e(t('colonnes_aide')) ?></p>
  <input type="file" name="fichier" accept=".csv,.xlsx,.xlsm,.txt" required aria-label="<?= e(t('fichier')) ?>"><button name="action" value="analyser"><?= e(t('analyser')) ?></button></form>
<form method="post" action="./?p=echanges" enctype="multipart/form-data" class="carte"><?= champ_csrf() ?><h2><?= e(t('importer_json')) ?></h2>
  <input type="file" name="fichier" accept=".json" required aria-label="<?= e(t('fichier')) ?>"><button name="action" value="json"><?= e(t('importer')) ?></button></form>
<?php endif; ?>
<div class="carte"><h2><?= e(t('exporter')) ?></h2>
  <p><a href="./?p=echanges&amp;export=xlsx">Excel (.xlsx)</a> · <a href="./?p=echanges&amp;export=json">JSON (jard.inventaire)</a></p>
  <p><?php foreach (['articles', 'emplacements', 'mouvements', 'stock'] as $f): ?><a href="./?p=echanges&amp;export=<?= $f ?>">CSV <?= e(t($f)) ?></a> <?php endforeach; ?></p></div>
<?php
page(t('echanges'), (string)ob_get_clean());
