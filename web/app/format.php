<?php
declare(strict_types=1);
/* Format universel jard.inventaire 1.0 : export et import (docs/FORMAT-INVENTAIRE.md). */

function iso(?string $d): ?string { return $d ? str_replace(' ', 'T', $d) . 'Z' : null; }

/** $depuis : 'AAAA-MM-JJ HH:MM:SS' (UTC) pour les mouvements reçus et les articles modifiés après cette date. */
function exporter_inventaire(int $c, ?string $depuis = null, int $apresMvt = 0, int $max = 5000): array
{
    $code = (string)q('SELECT code FROM clients WHERE id = ?', [$c])->fetchColumn();
    $emp = []; foreach (emplacements($c, true) as $e) $emp[$e['id']] = $e['uid'];
    $arts = []; foreach (rows('SELECT * FROM articles WHERE client_id = ? ORDER BY id', [$c]) as $a) $arts[$a['id']] = $a;
    $articles = [];
    foreach ($arts as $a) {
        if ($depuis && $a['maj_le'] < $depuis) continue;
        $x = ['id' => $a['uid'], 'code' => $a['code'], 'designation' => $a['designation'], 'categorie' => $a['categorie'], 'unite' => $a['unite'], 'suivi' => $a['suivi'], 'serie' => $a['serie'],
            'codes_barres' => $a['code_barres'] ? [$a['code_barres']] : null, 'pieces_par_unite' => $a['pieces_par_unite'] !== null ? qte($a['pieces_par_unite']) : null,
            'seuil_alerte' => $a['seuil'] !== null ? qte($a['seuil']) : null, 'prix_achat' => $a['prix_achat'], 'devise' => $a['devise'], 'actif' => (bool)$a['actif'], 'maj_le' => iso($a['maj_le'])];
        $articles[] = array_filter($x, fn($v) => $v !== null);
    }
    $emplacements = array_map(fn($e) => ['id' => $e['uid'], 'nom' => $e['nom'], 'alias' => alias_de($e), 'actif' => (bool)$e['actif']], emplacements($c, true));
    $mvts = []; $dernier = $apresMvt; $uids = [];
    foreach (rows('SELECT * FROM mouvements WHERE client_id = ? AND id > ? ORDER BY id LIMIT ' . (int)$max, [$c, $apresMvt]) as $m) {
        $dernier = (int)$m['id'];
        $x = ['id' => $m['uid'], 'date' => iso($m['date']), 'type' => $m['type'], 'nature' => $m['nature'], 'article' => $arts[$m['article_id']]['uid'] ?? null, 'quantite' => qte($m['quantite']),
            'de' => $m['de_id'] ? $emp[$m['de_id']] : null, 'vers' => $m['vers_id'] ? $emp[$m['vers_id']] : null, 'motif' => $m['motif'], 'par' => $m['par'],
            'origine' => $m['origine_app'] ? ['app' => $m['origine_app'], 'ref' => $m['origine_ref']] : null,
            'annule' => $m['annule_id'] ? q('SELECT uid FROM mouvements WHERE id = ?', [$m['annule_id']])->fetchColumn() : null];
        $mvts[] = array_filter($x, fn($v) => $v !== null);
    }
    return ['format' => 'jard.inventaire', 'version' => '1.0', 'source' => ['app' => 'jard', 'organisation' => $code], 'genere_le' => gmdate('Y-m-d\TH:i:s\Z'),
        'articles' => $articles, 'emplacements' => $emplacements, 'mouvements' => $mvts, 'curseur' => $dernier];
}

/** Importe une enveloppe. Réponse objet par objet ; un objet refusé n'arrête pas les autres. */
function importer_inventaire(int $c, array $env, string $app): array
{
    if (($env['format'] ?? '') !== 'jard.inventaire' || !preg_match('/^1\.\d+$/', (string)($env['version'] ?? ''))) throw new Refus('format_inconnu');
    $res = [];
    $noter = function (string $objet, string $id, string $statut, ?string $raison = null) use (&$res) { $res[] = array_filter(['objet' => $objet, 'id' => $id, 'statut' => $statut, 'raison' => $raison]); };
    $id_de = fn(mixed $v) => is_string($v) && preg_match('/^[A-Za-z0-9._:-]{1,64}$/', $v) ? $v : null;
    $texte = fn(mixed $v) => is_array($v) ? (string)($v['fr'] ?? reset($v) ?: '') : (is_scalar($v) ? (string)$v : '');
    $liste = fn(string $k) => array_slice(array_filter(is_array($env[$k] ?? null) ? $env[$k] : [], 'is_array'), 0, 5000);
    $empId = function (?string $uid) use ($c) { return $uid === null ? null : (int)q('SELECT id FROM emplacements WHERE client_id = ? AND uid = ?', [$c, $uid])->fetchColumn(); };

    foreach ($liste('emplacements') as $x) {
        $id = $id_de($x['id'] ?? null); $nom = propre($texte($x['nom'] ?? ''));
        if (!$id || $nom === '') { $noter('emplacement', (string)$id, 'refuse', 'champs_invalides'); continue; }
        if ($empId($id)) { $noter('emplacement', $id, 'deja_recu'); continue; }
        // même nom qu'un emplacement existant : l'identifiant reçu est rattaché sans créer de doublon
        if ($e = emplacement_connu($c, $nom)) { q('UPDATE emplacements SET uid = ? WHERE id = ?', [$id, $e['id']]); $noter('emplacement', $id, 'rattache'); continue; }
        emplacement_creer($c, $nom, $id); $noter('emplacement', $id, 'cree');
    }
    foreach ($liste('articles') as $x) {
        $id = $id_de($x['id'] ?? null);
        if (!$id) { $noter('article', '', 'refuse', 'champs_invalides'); continue; }
        if (row('SELECT id FROM articles WHERE client_id = ? AND uid = ?', [$c, $id])) { $noter('article', $id, 'deja_recu'); continue; }
        try {
            article_enregistrer($c, ['code' => $texte($x['code'] ?? ''), 'designation' => $texte($x['designation'] ?? ''), 'categorie' => $texte($x['categorie'] ?? ''), 'unite' => $texte($x['unite'] ?? ''),
                'suivi' => $texte($x['suivi'] ?? ''), 'serie' => $texte($x['serie'] ?? ''), 'code_barres' => $texte($x['codes_barres'][0] ?? ''), 'pieces_par_unite' => $texte($x['pieces_par_unite'] ?? ''),
                'seuil' => $texte($x['seuil_alerte'] ?? ''), 'prix_achat' => $texte($x['prix_achat'] ?? ''), 'devise' => $texte($x['devise'] ?? ''), 'actif' => (bool)($x['actif'] ?? true)], null, $id);
            $noter('article', $id, 'cree');
        } catch (Refus $r) { $noter('article', $id, 'refuse', $r->getMessage()); }
    }
    foreach ($liste('mouvements') as $x) {
        $id = $id_de($x['id'] ?? null);
        try {
            if (!$id) throw new Refus('champs_invalides');
            $art = (int)q('SELECT id FROM articles WHERE client_id = ? AND uid = ?', [$c, $id_de($x['article'] ?? null) ?? ''])->fetchColumn();
            if (!$art) throw new Refus('article_inconnu');
            $type = $texte($x['type'] ?? '');
            $de = isset($x['de']) ? $empId($id_de($x['de']) ?? '') : null; $vers = isset($x['vers']) ? $empId($id_de($x['vers']) ?? '') : null;
            if ($de === 0 || $vers === 0) throw new Refus('emplacement_inconnu');
            $quantite = nombre($texte($x['quantite'] ?? ''));
            $deja = row('SELECT * FROM mouvements WHERE client_id = ? AND uid = ?', [$c, $id]);
            if ($deja) {
                // même identifiant, contenu différent : refusé, l'historique ne se réécrit pas
                if ($deja['type'] !== $type || (int)$deja['article_id'] !== $art || (float)$deja['quantite'] !== (float)$quantite || (int)$deja['de_id'] !== (int)$de || (int)$deja['vers_id'] !== (int)$vers) throw new Refus('contenu_different');
                $noter('mouvement', $id, 'deja_recu'); continue;
            }
            $ts = strtotime($texte($x['date'] ?? ''));
            if ($ts === false || $ts > time() + 600) throw new Refus('date_invalide');
            if ($type === 'annulation') {
                $orig = (int)q('SELECT id FROM mouvements WHERE client_id = ? AND uid = ?', [$c, $id_de($x['annule'] ?? null) ?? ''])->fetchColumn();
                if (!$orig) throw new Refus('introuvable');
                annuler($c, $orig, propre($texte($x['par'] ?? ''), 120), $id);
            } else {
                mouvement($c, ['uid' => $id, 'date' => gmdate('Y-m-d H:i:s', $ts), 'type' => $type, 'nature' => ($x['nature'] ?? null) === null ? null : $texte($x['nature']), 'article_id' => $art, 'quantite' => $quantite,
                    'de_id' => $de, 'vers_id' => $vers, 'motif' => $texte($x['motif'] ?? ''), 'par' => propre($texte($x['par'] ?? ''), 120), 'origine_app' => mb_substr($app, 0, 40), 'origine_ref' => mb_substr($texte($x['origine']['ref'] ?? ''), 0, 80) ?: null]);
            }
            $noter('mouvement', $id, 'cree');
        } catch (Refus $r) { $noter('mouvement', (string)$id, 'refuse', $r->getMessage()); }
    }
    return $res;
}
