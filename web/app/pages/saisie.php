<?php
declare(strict_types=1);
/* Données et envoi du comptage (JSON). La page compter.html marche hors ligne et envoie au retour du réseau. */
header('Content-Type: application/json; charset=utf-8');
$sortir = function (int $code, array $x): never { http_response_code($code); echo json_encode($x, JSON_UNESCAPED_UNICODE); exit; };
$u = moi();
if (!$u || $u['role'] === 'editeur') $sortir(401, ['err' => 'session']);
if ($u['role'] === 'lecteur') $sortir(403, ['err' => 'refuse']);
$c = (int)$u['client_id'];
$id = (int)($_GET['id'] ?? 0);
$k = campagne($c, $id);
if (!$k) $sortir(404, ['err' => 'introuvable']);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    // le jeton et le type JSON empêchent un envoi depuis un autre site
    if (!hash_equals(csrf(), (string)($_SERVER['HTTP_X_CSRF'] ?? ''))) $sortir(400, ['err' => 'jeton']);
    $d = json_decode((string)file_get_contents('php://input', false, null, 0, 6_000_000), true);
    $out = [];
    foreach (array_slice(is_array($d['saisies'] ?? null) ? $d['saisies'] : [], 0, 100) as $s) {
        if (!is_array($s)) continue;
        $s = array_filter($s, 'is_scalar');
        try { $out[] = ['op' => (string)($s['op'] ?? ''), 'statut' => saisir($c, $id, $s, $u['nom'])]; }
        catch (Refus $r) { $out[] = ['op' => (string)($s['op'] ?? ''), 'statut' => 'refuse', 'raison' => t($r->getMessage())]; }
    }
    $sortir(200, ['resultats' => $out]);
}
$arts = rows('SELECT id, code, code_barres, uid, serie, designation, unite, suivi FROM articles WHERE client_id = ? AND actif = 1 ORDER BY designation', [$c]);
$lignes = array_map(fn($l) => [(int)$l['article_id'], (int)$l['emplacement_id'], $l['compte'] === null ? null : qte($l['compte'])], campagne_lignes($c, $id));
$textes = [];
foreach (['compter', 'rechercher', 'scanner', 'ou_est_il', 'emplacement', 'nouvel_emplacement', 'quantite', 'motif', 'photo_facultative', 'enregistrer', 'annuler', 'en_attente', 'envoyer', 'hors_ligne', 'en_ligne', 'statut_trouve', 'statut_attente', 'statut_absent', 'non_trouve_ici', 'retour', 'emplacement_requis', 'aucun_article', 'reconnectez', 'choisir', 'nombre_invalide', 'campagne_cloturee'] as $cle) $textes[$cle] = t($cle);
$sortir(200, ['campagne' => ['id' => $id, 'nom' => $k['nom'], 'etat' => $k['etat']], 'csrf' => csrf(), 'langue' => langue(), 'textes' => $textes,
    'articles' => $arts, 'emplacements' => array_map(fn($e) => ['id' => (int)$e['id'], 'nom' => $e['nom']], emplacements($c)), 'lignes' => $lignes]);
