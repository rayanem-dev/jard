<?php
declare(strict_types=1);
$u = exiger(JARD_ROLES); $c = (int)$u['client_id']; $gere = peut_gerer($u);
$id = (int)($_GET['id'] ?? 0);
$k = campagne($c, $id);
if (!$k) introuvable();
$onglet = in_array($_GET['o'] ?? '', ['articles', 'suivi', 'rapport', 'exporter'], true) ? $_GET['o'] : 'articles';

if ($post) {
    if (!$gere) refuser();
    try {
        if (poste('action', 20) === 'cloturer') {
            if (poste('confirme', 3) !== '1') throw new Refus('confirmation_requise');
            $n = campagne_cloturer($c, $id, poste('absents', 3) === '1', $u['nom']);
            journal('campagne_cloturee', $k['nom'], $c, (int)$u['id']);
            message(t('campagne_cloturee_ok', ['n' => $n]));
        } elseif (poste('action', 20) === 'reinjecter') {
            $f = $_FILES['fichier'] ?? null;
            if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || $f['size'] > 8_000_000) throw new Refus('fichier_illisible');
            telecharger('fichier-mis-a-jour.xlsx', ecrire_xlsx(['Inventaire' => ['lignes' => reinjecter($c, $k, lire_tableur($f['tmp_name'], $f['name']))]]));
        }
    } catch (Refus $r) { message(t($r->getMessage()), 'erreur'); }
    aller('campagne', ['id' => $id]);
}

/** Réinjection : le fichier d'origine avec la position actualisée et une colonne « Inventaire ». */
function reinjecter(int $c, array $k, array $lignes): array
{
    require_once __DIR__ . '/../import.php';
    [$entete, $col] = import_colonnes($lignes);
    $parArticle = [];
    foreach (campagne_lignes($c, (int)$k['id']) as $l) $parArticle[$l['article_id']][] = $l;
    $lignes[$entete][] = t('inventaire') . ' ' . $k['nom'];
    $largeur = count($lignes[$entete]);
    for ($i = $entete + 1; $i < count($lignes); $i++) {
        $x = []; foreach ($col as $champ => $j) $x[$champ] = propre((string)($lignes[$i][$j] ?? ''), 200);
        $a = ($x['code'] ?? '') !== '' || ($x['designation'] ?? '') !== '' ? import_article($c, $x) : null;
        if (!$a || !isset($parArticle[$a['id']])) continue;
        $trouves = array_filter($parArticle[$a['id']], fn($l) => $l['statut'] === 'trouve');
        $lignes[$i] = array_pad($lignes[$i], $largeur - 1, '');
        $lignes[$i][$largeur - 1] = $trouves ? t('statut_trouve') : (array_filter($parArticle[$a['id']], fn($l) => $l['statut'] === 'attente') ? t('statut_attente') : t('statut_absent'));
        if ($trouves && isset($col['emplacement'])) $lignes[$i][$col['emplacement']] = implode(' | ', array_column($trouves, 'emplacement'));
    }
    return $lignes;
}

$lignes = campagne_lignes($c, $id);
$s = campagne_stats($c, $id, $lignes);
$ecarts = array_values(array_filter($lignes, fn($l) => $l['ecart'] !== null && $l['ecart'] != 0.0));
$prixSaisis = array_filter($lignes, fn($l) => $l['prix_achat'] !== null);

if (($_GET['export'] ?? '') === 'xlsx') {
    $inv = [[t('code'), t('designation'), t('emplacement'), t('theorique'), t('compte'), t('ecart'), t('etat'), t('compte_par'), t('date'), t('motif')]]; $styles = [];
    foreach ($lignes as $l) {
        $styles[count($inv)] = $l['statut'] === 'trouve' ? 2 : ($l['statut'] === 'absent' ? 3 : 0);
        $inv[] = [(string)$l['code'], $l['designation'], (string)$l['emplacement'], qte($l['theorique']), $l['compte'] === null ? '' : qte($l['compte']), $l['ecart'] === null ? '' : qte($l['ecart']), t('statut_' . $l['statut']), (string)$l['compte_par'], (string)$l['compte_le'], (string)$l['motif']];
    }
    $his = [[t('date'), t('designation'), t('emplacement'), t('quantite'), t('compte_par'), t('motif')]];
    foreach (rows('SELECT s.*, a.designation, e.nom FROM saisies s JOIN articles a ON a.id = s.article_id LEFT JOIN emplacements e ON e.id = s.emplacement_id WHERE s.campagne_id = ? AND s.client_id = ? ORDER BY s.id', [$id, $c]) as $x) $his[] = [$x['le'], $x['designation'], (string)$x['nom'], qte($x['quantite']), $x['par'], (string)$x['motif']];
    telecharger('inventaire.xlsx', ecrire_xlsx([t('inventaire') => ['lignes' => $inv, 'styles' => $styles], t('historique') => ['lignes' => $his]]));
}

$kpis = function () use ($s, $lignes, $ecarts) {
    $h = '<div class="kpis">';
    foreach ([['articles', $s['articles']], ['statut_trouve', count(array_unique(array_column(array_filter($lignes, fn($l) => $l['statut'] === 'trouve'), 'article_id')))], ['restants', $s['restants']], ['ecarts', count($ecarts)]] as [$cle, $v]) $h .= '<div><span>' . e(t($cle)) . '</span><b>' . (int)$v . '</b></div>';
    return $h . '</div><progress max="100" value="' . $s['pct'] . '"></progress><p class="discret"><bdi>' . $s['pct'] . ' %</bdi></p>';
};
ob_start(); ?>
<p><span class="pastille"><?= e(t('etat_' . $k['etat'])) ?></span></p>
<div class="onglets noprint"><?php foreach (['articles', 'suivi', 'rapport', 'exporter'] as $o): ?><a href="./?p=campagne&amp;id=<?= $id ?>&amp;o=<?= $o ?>"<?= $o === $onglet ? ' class="actif"' : '' ?>><?= e(t('onglet_' . $o)) ?></a><?php endforeach; ?></div>
<?= $kpis() ?>
<?php if ($onglet === 'articles'): ?>
  <?php if ($k['etat'] === 'ouverte' && $u['role'] !== 'lecteur'): ?><p><a class="bouton" href="compter.html#<?= $id ?>"><?= e(t('compter')) ?></a></p><?php endif; ?>
  <div class="tableau cartes"><table><thead><tr><th><?= e(t('designation')) ?></th><th><?= e(t('emplacement')) ?></th><th><?= e(t('theorique')) ?></th><th><?= e(t('compte')) ?></th><th><?= e(t('etat')) ?></th></tr></thead><tbody>
  <?php foreach (array_slice($lignes, 0, 2000) as $l): ?><tr class="st-<?= $l['statut'] ?>">
    <td data-l="<?= e(t('designation')) ?>"><a href="./?p=article&amp;id=<?= (int)$l['article_id'] ?>"><?= e($l['designation']) ?></a></td><td data-l="<?= e(t('emplacement')) ?>"><?= e($l['emplacement'] ?? '—') ?></td>
    <td data-l="<?= e(t('theorique')) ?>"><bdi><?= e(qte($l['theorique'])) ?></bdi></td><td data-l="<?= e(t('compte')) ?>"><bdi><?= $l['compte'] === null ? '—' : e(qte($l['compte'])) ?></bdi></td>
    <td data-l="<?= e(t('etat')) ?>"><?= e(t('statut_' . $l['statut'])) ?><?php if ($l['photo']): ?> · <a href="./?p=photo&amp;f=<?= e($l['photo']) ?>"><?= e(t('photo')) ?></a><?php endif; ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
  <?php if ($gere && $k['etat'] === 'ouverte'): ?>
  <form method="post" action="./?p=campagne&amp;id=<?= $id ?>" class="carte"><?= champ_csrf() ?><h2><?= e(t('cloturer')) ?></h2>
    <p class="discret"><?= e(t('cloture_aide')) ?></p>
    <label class="coche"><input type="checkbox" name="absents" value="1"> <?= e(t('absents_zero')) ?></label>
    <label class="coche"><input type="checkbox" name="confirme" value="1" required> <?= e(t('je_confirme')) ?></label>
    <button name="action" value="cloturer"><?= e(t('cloturer')) ?></button></form>
  <?php endif; ?>
<?php elseif ($onglet === 'suivi'): $max = max(1, ...array_values($s['serie'])); ?>
  <div class="carte"><h2><?= e(t('par_jour')) ?></h2><div class="histogramme" dir="ltr"><?php foreach ($s['serie'] as $d => $n): ?><i style="height:<?= (int)round(100 * $n / $max) ?>%" title="<?= e($d . ' : ' . $n) ?>"></i><?php endforeach; ?></div>
    <p><?= e(t('rythme')) ?> : <bdi><?= e((string)$s['rythme']) ?></bdi><?php if ($s['fin']): ?> · <?= e(t('fin_estimee')) ?> : <bdi><?= e($s['fin']) ?></bdi><?php endif; ?></p></div>
  <?php if ($s['podium']): ?><div class="carte"><h2><?= e(t('podium')) ?></h2><ol><?php foreach ($s['podium'] as $nom => $n): ?><li><?= e((string)$nom) ?> : <?= (int)$n ?></li><?php endforeach; ?></ol></div><?php endif; ?>
<?php elseif ($onglet === 'rapport'): ?>
  <p class="noprint"><button type="button" data-imprimer><?= e(t('imprimer')) ?></button></p>
  <p><strong><?= e($u['societe']) ?></strong> · <?= e($k['nom']) ?> · <bdi><?= e(substr($k['cree_le'], 0, 10)) ?></bdi><?= $k['cloture_le'] ? ' → <bdi>' . e(substr($k['cloture_le'], 0, 10)) . '</bdi>' : '' ?></p>
  <?php if ($prixSaisis): $v = 0.0; foreach ($ecarts as $l) $v += $l['ecart'] * (float)$l['prix_achat']; ?><p><?= e(t('valeur_ecarts')) ?> : <bdi><?= e(number_format($v, 2, '.', ' ')) ?></bdi></p><?php endif; ?>
  <?php foreach (['ecarts' => $ecarts, 'statut_trouve' => array_filter($lignes, fn($l) => $l['statut'] === 'trouve'), 'non_comptes' => array_filter($lignes, fn($l) => $l['statut'] === 'attente')] as $titre => $groupe): ?>
    <h2><?= e(t($titre)) ?> (<?= count($groupe) ?>)</h2>
    <?php foreach (array_slice($groupe, 0, 500) as $l): ?><div class="fiche">
      <?php if ($l['photo'] && $titre !== 'non_comptes'): ?><img src="./?p=photo&amp;f=<?= e($l['photo']) ?>" alt="" loading="lazy"><?php endif; ?>
      <div><strong><?= e($l['designation']) ?></strong> <bdi><?= e($l['code']) ?></bdi><br><?= e($l['emplacement'] ?? '—') ?> · <?= e(t('theorique')) ?> <bdi><?= e(qte($l['theorique'])) ?></bdi><?= $l['compte'] === null ? '' : ' · ' . e(t('compte')) . ' <bdi>' . e(qte($l['compte'])) . '</bdi>' ?><br>
      <span class="discret"><?= e(implode(' · ', array_filter([$l['compte_par'], $l['compte_le'] ? substr($l['compte_le'], 0, 10) : '', $l['motif']]))) ?></span></div></div>
    <?php endforeach; endforeach; ?>
<?php else: ?>
  <div class="carte"><p><a href="./?p=campagne&amp;id=<?= $id ?>&amp;export=xlsx">Excel (.xlsx)</a></p><p class="discret"><?= e(t('excel_couleurs')) ?></p></div>
  <?php if ($gere): ?><form method="post" action="./?p=campagne&amp;id=<?= $id ?>" enctype="multipart/form-data" class="carte"><?= champ_csrf() ?><h2><?= e(t('reinjecter')) ?></h2>
    <p class="discret"><?= e(t('reinjecter_aide')) ?></p><input type="file" name="fichier" accept=".csv,.xlsx,.xlsm" required aria-label="<?= e(t('fichier')) ?>"><button name="action" value="reinjecter"><?= e(t('telecharger')) ?></button></form><?php endif; ?>
<?php endif;
page($k['nom'], (string)ob_get_clean());
