<?php
declare(strict_types=1);
/* Import tableur : reconnaissance des colonnes (FR / EN / AR), aperçu, application. */

const JARD_COLONNES = [
    'code' => ['code', 'code article', 'reference', 'ref', 'n inv', 'n inventaire', 'numero inventaire', 'sku', 'الرمز', 'المرجع'],
    'designation' => ['designation', 'designation fr', 'libelle', 'nom', 'article', 'name', 'description', 'التسمية', 'المادة'],
    'categorie' => ['categorie', 'category', 'famille', 'الصنف'],
    'unite' => ['unite', 'unit', 'الوحدة'],
    'code_barres' => ['code barres', 'codes barres', 'code barre', 'barcode', 'ean', 'الباركود'],
    'serie' => ['serie', 'n serie', 'numero de serie', 'serial', 'الرقم التسلسلي'],
    'emplacement' => ['emplacement', 'position', 'lieu', 'localisation', 'location', 'depot', 'الموقع'],
    'quantite' => ['quantite', 'qte', 'qty', 'quantity', 'stock', 'الكمية'],
    'seuil' => ['seuil', 'seuil alerte', 'stock min', 'minimum', 'الحد الأدنى'],
    'prix_achat' => ['prix achat', 'prix d achat', 'purchase price', 'سعر الشراء'],
    'devise' => ['devise', 'currency', 'العملة'],
    'suivi' => ['suivi', 'tracking'],
];

function import_colonnes(array $lignes): array
{
    $connus = [];
    foreach (JARD_COLONNES as $champ => $noms) foreach ($noms as $n) $connus[cle_texte($n)] = $champ;
    foreach (array_slice($lignes, 0, 12, true) as $i => $l) {
        $col = [];
        foreach ($l as $k => $v) { $champ = $connus[cle_texte((string)$v)] ?? null; if ($champ && !isset($col[$champ])) $col[$champ] = $k; }
        if (isset($col['designation']) || (isset($col['code']) && (isset($col['emplacement']) || isset($col['quantite'])))) return [$i, $col];
    }
    throw new Refus('entetes_introuvables');
}
function import_preparer(int $c, array $lignes): array
{
    [$entete, $col] = import_colonnes($lignes);
    $out = [];
    foreach (array_slice($lignes, $entete + 1, 5000) as $l) {
        $x = [];
        foreach ($col as $champ => $k) $x[$champ] = propre((string)($l[$k] ?? ''), 200);
        if (($x['code'] ?? '') !== '' || ($x['designation'] ?? '') !== '') $out[] = $x;
    }
    if (!$out) throw new Refus('fichier_vide');
    return ['client' => $c, 'colonnes' => $col, 'lignes' => $out];
}
/** Article déjà présent : même code, sinon même désignation s'il n'y a pas de code. */
function import_article(int $c, array $x): ?array
{
    if (($x['code'] ?? '') !== '') return row('SELECT * FROM articles WHERE client_id = ? AND code = ?', [$c, mb_substr($x['code'], 0, 60)]);
    return row('SELECT * FROM articles WHERE client_id = ? AND designation = ? LIMIT 1', [$c, $x['designation']]);
}
function import_apercu(int $c, array $p): array
{
    $nouveaux = $connus = 0; $lieux = [];
    $emps = emplacements($c);
    foreach ($p['lignes'] as $x) {
        import_article($c, $x) ? $connus++ : $nouveaux++;
        $t = $x['emplacement'] ?? '';
        if ($t === '' || emplacement_connu($c, $t)) continue;
        $k = cle_texte($t);
        if (!isset($lieux[$k])) {
            $proche = null; $score = 0.0;
            foreach ($emps as $e) { $s = ressemblance($t, $e['nom']); if ($s >= 0.7 && $s > $score) { $proche = $e; $score = $s; } }
            $lieux[$k] = ['texte' => $t, 'n' => 0, 'proche' => $proche, 'score' => $score];
        }
        $lieux[$k]['n']++;
    }
    // seuls les noms proches d'un emplacement connu sont à confirmer ; l'ordre est stable entre l'aperçu et l'application
    return ['chiffres' => ['lignes' => count($p['lignes']), 'nouveaux' => $nouveaux, 'connus' => $connus], 'lieux' => array_values(array_filter($lieux, fn($l) => $l['proche']))];
}
function import_appliquer(int $c, array $p, array $choix, string $par): array
{
    $retenu = [];
    foreach (import_apercu($c, $p)['lieux'] as $i => $l) if ((int)($choix[$i] ?? 0) === (int)$l['proche']['id']) $retenu[cle_texte($l['texte'])] = $l;
    foreach ($retenu as $l) {
        $alias = array_values(array_unique(array_merge(alias_de($l['proche']), [$l['texte']])));
        q('UPDATE emplacements SET alias = ? WHERE id = ? AND client_id = ?', [json_encode($alias, JSON_UNESCAPED_UNICODE), $l['proche']['id'], $c]);
    }
    $r = ['crees' => 0, 'modifies' => 0, 'stocks' => 0, 'refus' => 0];
    foreach ($p['lignes'] as $x) {
        db()->beginTransaction();
        try {
            $a = import_article($c, $x);
            $d = $x;
            if (isset($d['unite'])) $d['unite'] = in_array(mb_strtolower($d['unite']), JARD_UNITES, true) ? mb_strtolower($d['unite']) : 'piece';
            if ($a) {
                // un champ absent ou vide ne remplace jamais une valeur existante
                $anc = $a;
                $id = article_enregistrer($c, array_filter($d, fn($v) => $v !== '') + $anc, (int)$a['id']);
                $r['modifies']++;
            } else { $d['designation'] = $d['designation'] ?? '' ?: ($d['code'] ?? ''); $id = article_enregistrer($c, $d); $r['crees']++; }
            $lieu = $x['emplacement'] ?? '';
            if ($lieu !== '') {
                $emp = emplacement_creer($c, $lieu);
                $art = article($c, $id);
                $q = nombre($x['quantite'] ?? '') ?? ($art['suivi'] === 'unitaire' || !isset($p['colonnes']['quantite']) ? '1' : null);
                if ($q !== null && (float)$q >= 0) {
                    // sans colonne quantité, la position d'un article déjà en stock est déplacée, sa quantité ne change pas
                    if (!isset($p['colonnes']['quantite'])) {
                        $places = stock_par_emplacement($c, null, $id);
                        if (count($places) === 1 && (int)$places[0]['emplacement_id'] !== $emp && (float)$places[0]['quantite'] > 0) {
                            mouvement_inserer($c, ['type' => 'transfert', 'article_id' => $id, 'quantite' => $places[0]['quantite'], 'de_id' => (int)$places[0]['emplacement_id'], 'vers_id' => $emp, 'motif' => 'Import', 'par' => $par]);
                            $r['stocks']++;
                        } elseif (!$places && ajuster($c, $id, $emp, (float)$q, 'Import', $par)) $r['stocks']++;
                    } elseif (ajuster($c, $id, $emp, (float)$q, 'Import', $par)) $r['stocks']++;
                }
            }
            db()->commit();
        } catch (Refus) { db()->rollBack(); $r['refus']++; }
    }
    return $r;
}
function feuilles_export(int $c): array
{
    $arts = rows('SELECT * FROM articles WHERE client_id = ? ORDER BY designation', [$c]);
    $par = []; foreach ($arts as $a) $par[$a['id']] = $a;
    $noms = []; foreach (emplacements($c, true) as $e) $noms[$e['id']] = $e;
    $la = [['code', 'designation', 'categorie', 'unite', 'suivi', 'serie', 'code_barres', 'seuil', 'prix_achat', 'devise', 'actif']];
    foreach ($arts as $a) $la[] = [$a['code'], $a['designation'], $a['categorie'], $a['unite'], $a['suivi'], $a['serie'], $a['code_barres'], $a['seuil'] === null ? '' : qte($a['seuil']), $a['prix_achat'], $a['devise'], (int)$a['actif']];
    $le = [['nom', 'autres_ecritures', 'actif']];
    foreach ($noms as $e) $le[] = [$e['nom'], implode(' | ', alias_de($e)), (int)$e['actif']];
    $lm = [['date', 'type', 'nature', 'code', 'designation', 'quantite', 'de', 'vers', 'motif', 'par']];
    foreach (rows('SELECT * FROM mouvements WHERE client_id = ? ORDER BY id', [$c]) as $m) $lm[] = [$m['date'], $m['type'], $m['nature'], $par[$m['article_id']]['code'] ?? '', $par[$m['article_id']]['designation'] ?? '', qte($m['quantite']), $noms[$m['de_id']]['nom'] ?? '', $noms[$m['vers_id']]['nom'] ?? '', $m['motif'], $m['par']];
    $ls = [['code', 'designation', 'emplacement', 'quantite']];
    foreach (stock_par_emplacement($c) as $s) $ls[] = [$par[$s['article_id']]['code'] ?? '', $par[$s['article_id']]['designation'] ?? '', $noms[$s['emplacement_id']]['nom'] ?? '', qte($s['quantite'])];
    return ['articles' => $la, 'emplacements' => $le, 'mouvements' => $lm, 'stock' => $ls];
}
