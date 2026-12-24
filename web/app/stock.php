<?php
declare(strict_types=1);
/* Moteur de stock. Toutes les fonctions reçoivent le client et ne lisent que ses lignes.
   Le stock est la somme des mouvements ; rien n'est modifié ni effacé. */

const JARD_UNITES = ['piece', 'kg', 'g', 'l', 'ml', 'm', 'sac', 'carton', 'boite', 'paquet'];
const JARD_NATURES = ['reception', 'expedition', 'retour', 'casse', 'inventaire', 'production', 'consommation'];

class Refus extends RuntimeException {}   // le message est une clé de traduction

function uid(string $prefixe): string { return $prefixe . '_' . bin2hex(random_bytes(12)); }
function maintenant(): string { return gmdate('Y-m-d H:i:s'); }
function propre(?string $s, int $max = 150): string { return mb_substr(trim((string)preg_replace('/\s+/u', ' ', (string)$s)), 0, $max); }

/** Nombre décimal saisi (virgule ou point) ; null si vide, Refus si illisible. Au plus 3 décimales. */
function nombre(mixed $v): ?string
{
    $t = str_replace(["\xC2\xA0", "\xE2\x80\xAF", ' '], '', trim((string)$v));
    if ($t === '') return null;
    if (str_contains($t, ',') && str_contains($t, '.')) $t = str_replace('.', '', $t);
    $t = str_replace(',', '.', $t);
    if (!preg_match('/^-?\d{1,12}(\.\d+)?$/', $t)) throw new Refus('nombre_invalide');
    return number_format((float)$t, 3, '.', '');
}
/** Affichage sans zéros inutiles. */
function qte(mixed $v): string { $s = number_format((float)$v, 3, '.', ''); return rtrim(rtrim($s, '0'), '.'); }

/* ---------- Emplacements ---------- */
/** Forme comparable : majuscules, sans accents latins ni ponctuation ; les lettres arabes sont gardées. */
function cle_texte(string $s): string
{
    static $de = ['à','â','ä','á','ã','ç','é','è','ê','ë','î','ï','í','ì','ô','ö','ó','ò','õ','ù','û','ü','ú','ñ','ÿ','œ'];
    static $vers = ['a','a','a','a','a','c','e','e','e','e','i','i','i','i','o','o','o','o','o','u','u','u','u','n','y','oe'];
    $s = str_replace($de, $vers, mb_strtolower($s));
    return mb_strtoupper(trim((string)preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s)));
}
/** Ressemblance de deux noms (0 à 1) ; des numéros différents distinguent deux lieux. Reprend le moteur de référence. */
function ressemblance(string $a, string $b): float
{
    $stop = ['DE' => 1, 'DU' => 1, 'DES' => 1, 'LA' => 1, 'LE' => 1, 'LES' => 1, 'ET' => 1, 'EN' => 1, 'AU' => 1, 'AUX' => 1, 'A' => 1, 'D' => 1, 'L' => 1, 'N' => 1, 'NO' => 1];
    $mots = fn(string $s) => array_values(array_filter(explode(' ', cle_texte($s)), fn($w) => $w !== '' && !isset($stop[$w])));
    $A = $mots($a); $B = $mots($b);
    if (!$A || !$B) return 0.0;
    if (cle_texte($a) === cle_texte($b)) return 1.0;
    $chiffres = fn(array $m) => preg_replace('/N(?=\d)/', '', implode(' ', preg_grep('/\d/', $m)));
    $ca = $chiffres($A); $cb = $chiffres($B);
    if ($ca !== '' && $cb !== '' && $ca !== $cb) return 0.0;
    $pris = []; $communs = 0;
    foreach ($A as $w) {
        foreach ($B as $k => $x) {
            $proche = $w === $x;
            if (!$proche && mb_strlen($w) >= 5 && mb_strlen($x) >= 5 && !preg_match('/\d/', $w . $x)) {
                $d = levenshtein($w, $x);
                $proche = $d <= 1 || ($d <= 2 && $w[0] === $x[0] && substr($w, -1) === substr($x, -1));
            }
            if (empty($pris[$k]) && $proche) { $pris[$k] = true; $communs++; break; }
        }
    }
    return round(($communs / (count($A) + count($B) - $communs) + $communs / min(count($A), count($B))) / 2, 2);
}

function emplacements(int $c, bool $tous = false): array
{
    return rows('SELECT * FROM emplacements WHERE client_id = ?' . ($tous ? '' : ' AND actif = 1') . ' ORDER BY nom', [$c]);
}
function alias_de(array $e): array { return json_decode((string)($e['alias'] ?? ''), true) ?: []; }
/** Emplacement actif connu sous ce nom ou l'une de ses anciennes écritures. */
function emplacement_connu(int $c, string $nom): ?array
{
    $k = cle_texte($nom);
    foreach (emplacements($c) as $e) foreach ([$e['nom'], ...alias_de($e)] as $x) if (cle_texte($x) === $k) return $e;
    return null;
}
function emplacement_creer(int $c, string $nom, ?string $uid = null): int
{
    $nom = propre($nom);
    if ($nom === '') throw new Refus('champs_invalides');
    if ($e = emplacement_connu($c, $nom)) return (int)$e['id'];
    q('INSERT INTO emplacements (client_id, uid, nom) VALUES (?,?,?)', [$c, $uid ?: uid('emp'), $nom]);
    return (int)db()->lastInsertId();
}
function emplacement(int $c, ?int $id): ?array { return $id ? row('SELECT * FROM emplacements WHERE id = ? AND client_id = ?', [$id, $c]) : null; }

/** Groupes d'emplacements qui se ressemblent. */
function suggestions_emplacements(int $c, float $seuil = 0.7): array
{
    $l = array_slice(emplacements($c), 0, 600); $vus = []; $groupes = [];
    foreach ($l as $i => $a) {
        if (isset($vus[$a['id']])) continue;
        $g = [$a];
        foreach (array_slice($l, $i + 1) as $b) if (!isset($vus[$b['id']]) && ressemblance($a['nom'], $b['nom']) >= $seuil) { $g[] = $b; $vus[$b['id']] = 1; }
        if (count($g) > 1) $groupes[] = $g;
    }
    return $groupes;
}
/** Fusion : le stock est transféré par mouvements, les anciens noms deviennent des alias. */
function fusionner(int $c, array $ids, int $cible, string $par): void
{
    $dest = emplacement($c, $cible);
    if (!$dest || !$dest['actif']) throw new Refus('introuvable');
    db()->beginTransaction();
    try {
        $alias = alias_de($dest);
        foreach (array_unique(array_map('intval', $ids)) as $id) {
            if ($id === $cible || !($e = emplacement($c, $id)) || !$e['actif']) continue;
            foreach (stock_par_emplacement($c, $id) as $s) {
                $q = (float)$s['quantite'];
                if ($q == 0.0) continue;
                // un stock négatif se transfère dans l'autre sens
                mouvement_inserer($c, ['type' => 'transfert', 'article_id' => (int)$s['article_id'], 'quantite' => number_format(abs($q), 3, '.', ''),
                    'de_id' => $q > 0 ? $id : $cible, 'vers_id' => $q > 0 ? $cible : $id, 'motif' => 'Fusion : ' . $e['nom'] . ' → ' . $dest['nom'], 'par' => $par]);
            }
            $alias = array_merge($alias, [$e['nom']], alias_de($e));
            q('UPDATE emplacements SET actif = 0 WHERE id = ? AND client_id = ?', [$id, $c]);
        }
        q('UPDATE emplacements SET alias = ? WHERE id = ?', [json_encode(array_values(array_unique($alias)), JSON_UNESCAPED_UNICODE), $cible]);
        db()->commit();
    } catch (Throwable $e) { db()->rollBack(); throw $e; }
}
function emplacement_renommer(int $c, int $id, string $nom): void
{
    $e = emplacement($c, $id); $nom = propre($nom);
    if (!$e || $nom === '') throw new Refus('introuvable');
    $autre = emplacement_connu($c, $nom);
    if ($autre && (int)$autre['id'] !== $id) throw new Refus('nom_pris');
    $alias = array_values(array_unique(array_merge(alias_de($e), [$e['nom']])));
    q('UPDATE emplacements SET nom = ?, alias = ? WHERE id = ? AND client_id = ?', [$nom, json_encode($alias, JSON_UNESCAPED_UNICODE), $id, $c]);
}

/* ---------- Articles ---------- */
function article(int $c, int $id): ?array { return row('SELECT * FROM articles WHERE id = ? AND client_id = ?', [$id, $c]); }
function article_par_code(int $c, string $code): ?array
{
    return $code === '' ? null : row('SELECT * FROM articles WHERE client_id = ? AND (code = ? OR code_barres = ? OR uid = ?) ORDER BY (code = ?) DESC LIMIT 1', [$c, $code, $code, $code, $code]);
}
/** Crée ($id null) ou modifie. $d : champs texte bruts. Retourne l'identifiant. */
function article_enregistrer(int $c, array $d, ?int $id = null, ?string $uid = null): int
{
    $designation = propre($d['designation'] ?? '', 200);
    if ($designation === '') throw new Refus('champs_invalides');
    $txt = fn(string $k, int $m) => propre($d[$k] ?? '', $m) ?: null;
    $unite = $txt('unite', 20) ?? 'piece';
    $suivi = ($d['suivi'] ?? '') === 'unitaire' ? 'unitaire' : 'quantite';
    $pos = function (string $k) use ($d) { $n = nombre($d[$k] ?? ''); if ($n !== null && (float)$n < 0) throw new Refus('nombre_invalide'); return $n; };
    $prix = $pos('prix_achat');
    $devise = strtoupper((string)$txt('devise', 3)) ?: null;
    if ($devise !== null && !preg_match('/^[A-Z]{3}$/', $devise)) throw new Refus('champs_invalides');
    $v = [$txt('code', 60), $designation, $txt('categorie', 80), $unite, $suivi, $txt('serie', 80), $txt('code_barres', 80), $pos('pieces_par_unite'), $pos('seuil'), $prix, $prix === null ? null : $devise, isset($d['actif']) && !$d['actif'] ? 0 : 1, maintenant()];
    try {
        if ($id) {
            if (!article($c, $id)) throw new Refus('introuvable');
            q('UPDATE articles SET code=?, designation=?, categorie=?, unite=?, suivi=?, serie=?, code_barres=?, pieces_par_unite=?, seuil=?, prix_achat=?, devise=?, actif=?, maj_le=? WHERE id=? AND client_id=?', [...$v, $id, $c]);
            return $id;
        }
        q('INSERT INTO articles (code, designation, categorie, unite, suivi, serie, code_barres, pieces_par_unite, seuil, prix_achat, devise, actif, maj_le, client_id, uid) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [...$v, $c, $uid ?: uid('art')]);
        return (int)db()->lastInsertId();
    } catch (PDOException $ex) {
        if ($ex->getCode() === '23000') throw new Refus('code_article_pris');
        throw $ex;
    }
}

/* ---------- Stock et mouvements ---------- */
/** Quantité d'un article à un emplacement (0 = sans emplacement ; null = partout), éventuellement à une date. */
function stock(int $c, int $article, ?int $emp = null, ?string $date = null): float
{
    $cond = 'client_id = ? AND article_id = ?' . ($date ? ' AND date <= ?' : '');
    $p = $date ? [$c, $article, $date] : [$c, $article];
    if ($emp === null) return (float)q("SELECT COALESCE(SUM(IF(vers_id IS NOT NULL, quantite, 0) - IF(de_id IS NOT NULL, quantite, 0)), 0) FROM mouvements WHERE $cond", $p)->fetchColumn();
    return (float)q("SELECT COALESCE(SUM(IF(vers_id = ?, quantite, 0) - IF(de_id = ?, quantite, 0)), 0) FROM mouvements WHERE $cond", [$emp, $emp, ...$p])->fetchColumn();
}
/** [article_id, emplacement_id, quantite] pour chaque couple non nul. */
function stock_par_emplacement(int $c, ?int $emp = null, ?int $article = null): array
{
    $sql = 'SELECT article_id, emplacement_id, SUM(q) AS quantite FROM (
              SELECT article_id, vers_id AS emplacement_id, quantite AS q FROM mouvements WHERE client_id = ? AND vers_id IS NOT NULL
              UNION ALL SELECT article_id, de_id, -quantite FROM mouvements WHERE client_id = ? AND de_id IS NOT NULL) x WHERE 1=1';
    $p = [$c, $c];
    if ($emp !== null) { $sql .= ' AND emplacement_id = ?'; $p[] = $emp; }
    if ($article !== null) { $sql .= ' AND article_id = ?'; $p[] = $article; }
    return rows($sql . ' GROUP BY article_id, emplacement_id HAVING SUM(q) <> 0', $p);
}

/** Insertion brute (dans une transaction de l'appelant). */
function mouvement_inserer(int $c, array $m): int
{
    q('INSERT INTO mouvements (client_id, uid, date, type, nature, article_id, quantite, de_id, vers_id, motif, par, origine_app, origine_ref, annule_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$c, $m['uid'] ?? uid('mvt'), $m['date'] ?? maintenant(), $m['type'], $m['nature'] ?? null, $m['article_id'], $m['quantite'], $m['de_id'] ?? null, $m['vers_id'] ?? null,
         propre($m['motif'] ?? '', 255) ?: null, $m['par'] ?? null, $m['origine_app'] ?? null, $m['origine_ref'] ?? null, $m['annule_id'] ?? null]);
    return (int)db()->lastInsertId();
}
/** Mouvement contrôlé : sens, quantité, emplacements du client, stock négatif. Retourne [id, stockNegatif]. */
function mouvement(int $c, array $m): array
{
    $type = $m['type'] ?? '';
    if (!in_array($type, ['entree', 'sortie', 'transfert', 'ajustement'], true)) throw new Refus('champs_invalides');
    $de = !empty($m['de_id']) ? (int)$m['de_id'] : null; $vers = !empty($m['vers_id']) ? (int)$m['vers_id'] : null;
    if (($type === 'entree' && ($de || !$vers)) || ($type === 'sortie' && (!$de || $vers)) || ($type === 'transfert' && (!$de || !$vers || $de === $vers)) || ($type === 'ajustement' && (bool)$de === (bool)$vers)) throw new Refus('emplacement_requis');
    foreach ([$de, $vers] as $x) if ($x && !emplacement($c, $x)) throw new Refus('introuvable');
    $q = nombre($m['quantite'] ?? '');
    if ($q === null || (float)$q <= 0) throw new Refus('nombre_invalide');
    if (($m['nature'] ?? null) !== null && !in_array($m['nature'], JARD_NATURES, true)) throw new Refus('champs_invalides');
    $propre = !db()->inTransaction();
    if ($propre) db()->beginTransaction();
    try {
        // verrou sur l'article : deux sorties simultanées ne passent pas sous zéro à l'insu l'une de l'autre
        $a = row('SELECT id, suivi FROM articles WHERE id = ? AND client_id = ? FOR UPDATE', [(int)$m['article_id'], $c]);
        if (!$a) throw new Refus('introuvable');
        if ($a['suivi'] === 'unitaire' && (float)$q !== 1.0) throw new Refus('quantite_unitaire');
        $negatif = false;
        if ($de && stock($c, (int)$a['id'], $de) - (float)$q < -0.0005) {
            if (q('SELECT stock_negatif FROM clients WHERE id = ?', [$c])->fetchColumn() === 'refuser') throw new Refus('stock_insuffisant');
            $negatif = true;
        }
        $id = mouvement_inserer($c, ['article_id' => (int)$a['id'], 'quantite' => $q, 'de_id' => $de, 'vers_id' => $vers] + $m);
        if ($propre) db()->commit();
        return [$id, $negatif];
    } catch (Throwable $e) { if ($propre) db()->rollBack(); throw $e; }
}
/** Annulation : un mouvement inverse, une seule fois ; le mouvement d'origine reste. */
function annuler(int $c, int $id, string $par, ?string $uid = null): int
{
    $m = row('SELECT * FROM mouvements WHERE id = ? AND client_id = ?', [$id, $c]);
    if (!$m || $m['type'] === 'annulation') throw new Refus('introuvable');
    try {
        return mouvement_inserer($c, ['uid' => $uid ?: uid('mvt'), 'type' => 'annulation', 'article_id' => $m['article_id'], 'quantite' => $m['quantite'],
            'de_id' => $m['vers_id'], 'vers_id' => $m['de_id'], 'motif' => 'Annulation', 'par' => $par, 'annule_id' => $id]);
    } catch (PDOException $ex) {
        if ($ex->getCode() === '23000') throw new Refus('deja_annule');
        throw $ex;
    }
}
/** Ramène le stock d'un article à un emplacement à la quantité voulue, par un ajustement. */
function ajuster(int $c, int $article, int $emp, float $voulu, string $motif, string $par): bool
{
    $ecart = round($voulu - stock($c, $article, $emp), 3);
    if ($ecart == 0.0) return false;
    mouvement_inserer($c, ['type' => 'ajustement', 'nature' => 'inventaire', 'article_id' => $article, 'quantite' => number_format(abs($ecart), 3, '.', ''),
        'de_id' => $ecart < 0 ? $emp : null, 'vers_id' => $ecart > 0 ? $emp : null, 'motif' => $motif, 'par' => $par]);
    return true;
}
