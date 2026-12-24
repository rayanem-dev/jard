<?php
declare(strict_types=1);
/* Campagnes d'inventaire (modèle : l'exercice de l'application d'origine, généralisé). */

function campagne(int $c, int $id): ?array { return row('SELECT * FROM campagnes WHERE id = ? AND client_id = ?', [$id, $c]); }

/** Ouvre une campagne : une ligne par article actif et emplacement où il y a du stock ; sinon une ligne sans emplacement. */
function campagne_creer(int $c, string $nom, string $par): int
{
    $nom = propre($nom, 120);
    if ($nom === '') throw new Refus('champs_invalides');
    db()->beginTransaction();
    q('INSERT INTO campagnes (client_id, uid, nom, cree_le, cree_par) VALUES (?,?,?,?,?)', [$c, uid('cpt'), $nom, maintenant(), $par]);
    $id = (int)db()->lastInsertId();
    $stocks = [];
    foreach (stock_par_emplacement($c) as $s) $stocks[$s['article_id']][$s['emplacement_id']] = $s['quantite'];
    foreach (rows('SELECT id FROM articles WHERE client_id = ? AND actif = 1', [$c]) as $a) {
        foreach ($stocks[$a['id']] ?? [0 => 0] as $emp => $q) q('INSERT INTO campagne_lignes (client_id, campagne_id, article_id, emplacement_id, theorique) VALUES (?,?,?,?,?)', [$c, $id, $a['id'], $emp, $q]);
    }
    db()->commit();
    return $id;
}

/**
 * Enregistre une saisie (« trouvé : où ? »). Rejouable sans double comptage grâce à op_uid.
 * La saisie la plus récente d'une ligne (heure du téléphone) l'emporte ; toutes sont gardées.
 * Retourne 'cree', 'deja_recu' ou lève Refus.
 */
function saisir(int $c, int $campagne, array $s, string $par): string
{
    $camp = campagne($c, $campagne);
    if (!$camp) throw new Refus('introuvable');
    $op = (string)($s['op'] ?? '');
    if (!preg_match('/^[A-Za-z0-9._:-]{8,64}$/', $op)) throw new Refus('champs_invalides');
    if (row('SELECT id FROM saisies WHERE client_id = ? AND op_uid = ?', [$c, $op])) return 'deja_recu';
    if ($camp['etat'] !== 'ouverte') throw new Refus('campagne_cloturee');
    $art = article($c, (int)($s['article'] ?? 0));
    if (!$art) throw new Refus('introuvable');
    $emp = (int)($s['emplacement'] ?? 0);
    if (!$emp && propre($s['nouvel_emplacement'] ?? '') !== '') $emp = emplacement_creer($c, $s['nouvel_emplacement']);
    if (!$emp || !emplacement($c, $emp)) throw new Refus('emplacement_requis');
    $q = nombre($s['quantite'] ?? '1') ?? '1';
    if ((float)$q < 0) throw new Refus('nombre_invalide');
    if ($art['suivi'] === 'unitaire' && !in_array((float)$q, [0.0, 1.0], true)) throw new Refus('quantite_unitaire');
    $ts = strtotime((string)($s['le'] ?? ''));
    $le = $ts && $ts <= time() + 600 ? gmdate('Y-m-d H:i:s', $ts) : maintenant();
    $motif = propre($s['motif'] ?? '', 255) ?: null;
    $photo = isset($s['photo']) && is_string($s['photo']) && $s['photo'] !== '' ? photo_enregistrer($c, $s['photo']) : null;

    db()->beginTransaction();
    try {
        q('INSERT INTO saisies (client_id, campagne_id, op_uid, article_id, emplacement_id, quantite, motif, par, le, photo) VALUES (?,?,?,?,?,?,?,?,?,?)', [$c, $campagne, $op, $art['id'], $emp, $q, $motif, $par, $le, $photo]);
        // théorique = stock au moment du comptage (un mouvement postérieur ne fausse pas l'écart)
        $theo = stock($c, (int)$art['id'], $emp, $le);
        ligne_compter($c, $campagne, (int)$art['id'], $emp, $theo, (float)$q, $par, $le, $motif);
        // un objet unitaire trouvé quelque part n'est plus ailleurs
        if ($art['suivi'] === 'unitaire' && (float)$q === 1.0) {
            foreach (rows('SELECT emplacement_id, theorique FROM campagne_lignes WHERE campagne_id = ? AND client_id = ? AND article_id = ? AND emplacement_id <> ?', [$campagne, $c, $art['id'], $emp]) as $l) {
                ligne_compter($c, $campagne, (int)$art['id'], (int)$l['emplacement_id'], (float)$l['theorique'], 0.0, $par, $le, $motif);
            }
        }
        db()->commit();
    } catch (PDOException $ex) {
        db()->rollBack();
        if ($ex->getCode() === '23000') return 'deja_recu';
        throw $ex;
    }
    return 'cree';
}
function ligne_compter(int $c, int $campagne, int $art, int $emp, float $theo, float $q, string $par, string $le, ?string $motif): void
{
    $l = row('SELECT id, compte_le FROM campagne_lignes WHERE campagne_id = ? AND client_id = ? AND article_id = ? AND emplacement_id = ?', [$campagne, $c, $art, $emp]);
    if (!$l) q('INSERT INTO campagne_lignes (client_id, campagne_id, article_id, emplacement_id, theorique, compte, compte_par, compte_le, motif) VALUES (?,?,?,?,?,?,?,?,?)', [$c, $campagne, $art, $emp, $theo, $q, $par, $le, $motif]);
    elseif ($l['compte_le'] === null || $l['compte_le'] <= $le) q('UPDATE campagne_lignes SET theorique = ?, compte = ?, compte_par = ?, compte_le = ?, motif = ? WHERE id = ?', [$theo, $q, $par, $le, $motif, $l['id']]);
}

/** Clôture : un ajustement par écart. $absents_zero : les lignes non comptées sont mises à zéro (sinon elles ne changent rien). */
function campagne_cloturer(int $c, int $id, bool $absents_zero, string $par): int
{
    db()->beginTransaction();
    try {
        $camp = row('SELECT * FROM campagnes WHERE id = ? AND client_id = ? FOR UPDATE', [$id, $c]);
        if (!$camp || $camp['etat'] !== 'ouverte') throw new Refus('campagne_cloturee');
        $n = 0;
        foreach (rows('SELECT * FROM campagne_lignes WHERE campagne_id = ? AND client_id = ?', [$id, $c]) as $l) {
            if (!$l['emplacement_id']) continue;
            if ($l['compte'] === null && !$absents_zero) continue;
            // l'écart constaté au comptage s'applique au stock d'aujourd'hui
            $actuel = stock($c, (int)$l['article_id'], (int)$l['emplacement_id']);
            $voulu = $l['compte'] === null ? 0.0 : $actuel + ((float)$l['compte'] - (float)$l['theorique']);
            if (ajuster($c, (int)$l['article_id'], (int)$l['emplacement_id'], $voulu, 'Inventaire : ' . $camp['nom'], $par)) $n++;
        }
        q("UPDATE campagnes SET etat = 'cloturee', cloture_le = ? WHERE id = ?", [maintenant(), $id]);
        db()->commit();
        return $n;
    } catch (Throwable $e) { db()->rollBack(); throw $e; }
}

/** Lignes avec libellés. Statut : trouve (compté > 0), absent (compté 0), attente. */
function campagne_lignes(int $c, int $id): array
{
    $l = rows('SELECT l.*, a.code, a.designation, a.unite, a.serie, a.code_barres, a.suivi, a.categorie, a.prix_achat, e.nom AS emplacement,
                 (SELECT s.photo FROM saisies s WHERE s.campagne_id = l.campagne_id AND s.article_id = l.article_id AND s.photo IS NOT NULL ORDER BY s.id DESC LIMIT 1) AS photo
               FROM campagne_lignes l JOIN articles a ON a.id = l.article_id LEFT JOIN emplacements e ON e.id = l.emplacement_id
               WHERE l.campagne_id = ? AND l.client_id = ? ORDER BY a.designation, e.nom', [$id, $c]);
    foreach ($l as &$x) {
        $x['statut'] = $x['compte'] === null ? 'attente' : ((float)$x['compte'] > 0 ? 'trouve' : 'absent');
        $x['ecart'] = $x['compte'] === null ? null : (float)$x['compte'] - (float)$x['theorique'];
    }
    return $l;
}

/** Suivi : articles comptés, par jour (14 jours), rythme sur 7 jours, fin estimée, podium. */
function campagne_stats(int $c, int $id, array $lignes, ?string $jour = null): array
{
    $tous = []; $faits = [];
    foreach ($lignes as $l) { $tous[$l['article_id']] = 1; if ($l['compte'] !== null) $faits[$l['article_id']] = 1; }
    $jour ??= gmdate('Y-m-d');
    $jours = []; $podium = [];
    foreach (rows('SELECT article_id, par, MIN(le) AS le FROM saisies WHERE campagne_id = ? AND client_id = ? GROUP BY article_id, par', [$id, $c]) as $s) {
        $d = substr($s['le'], 0, 10); $jours[$d] = ($jours[$d] ?? 0) + 1;
        $podium[$s['par']] = ($podium[$s['par']] ?? 0) + 1;
    }
    $serie = []; $sept = 0;
    for ($i = 13; $i >= 0; $i--) { $d = gmdate('Y-m-d', strtotime("$jour -$i day")); $serie[$d] = $jours[$d] ?? 0; if ($i <= 6) $sept += $serie[$d]; }
    arsort($podium);
    $rythme = round($sept / 7, 1); $restants = count($tous) - count($faits);
    return ['articles' => count($tous), 'comptes' => count($faits), 'restants' => $restants, 'pct' => $tous ? round(100 * count($faits) / count($tous), 1) : 0,
        'serie' => $serie, 'rythme' => $rythme, 'fin' => $rythme > 0 && $restants > 0 ? gmdate('Y-m-d', strtotime("$jour +" . (int)ceil($restants / $rythme) . ' day')) : null,
        'podium' => array_slice($podium, 0, 3, true)];
}

/* ---------- Photos (hors du web : web/app/data, refusé par .htaccess) ---------- */
function dossier_donnees(): string
{
    $d = (string)(config()['data_dir'] ?? '') ?: __DIR__ . '/data';
    if (!is_dir($d)) @mkdir($d, 0700, true);
    return $d;
}
function photo_chemin(int $c, string $nom): ?string
{
    if (!preg_match('/^[a-f0-9]{32}\.jpg$/', $nom)) return null;
    return dossier_donnees() . "/photos/$c/$nom";
}
/** JPEG en base64 (réduit par le téléphone), 600 Ko au plus. */
function photo_enregistrer(int $c, string $b64): string
{
    $bin = base64_decode((string)preg_replace('#^data:image/jpeg;base64,#', '', $b64), true);
    if ($bin === false || strlen($bin) > 600_000 || !str_starts_with($bin, "\xFF\xD8\xFF")) throw new Refus('photo_invalide');
    $nom = bin2hex(random_bytes(16)) . '.jpg';
    $f = photo_chemin($c, $nom);
    if (!is_dir(dirname($f))) @mkdir(dirname($f), 0700, true);
    file_put_contents($f, $bin);
    return $nom;
}
