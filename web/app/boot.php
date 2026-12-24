<?php
declare(strict_types=1);

const JARD_LANGUES = ['fr', 'en', 'ar'];
const JARD_ROLES = ['proprietaire', 'gestionnaire', 'magasinier', 'lecteur'];
const JARD_MDP_MIN = 10;

function config(): array
{
    static $c = null;
    if ($c === null) {
        $f = getenv('JARD_CONFIG') ?: __DIR__ . '/config.php';
        if (!is_file($f)) { http_response_code(503); exit('Configuration absente.'); }
        $c = require $f;
    }
    return $c;
}

function db(): PDO
{
    static $p = null;
    if ($p === null) {
        $c = config();
        $p = new PDO($c['db_dsn'], $c['db_user'], $c['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $p;
}

function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function row(string $sql, array $p = []): ?array { return q($sql, $p)->fetch() ?: null; }
function rows(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }

function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

function https(): bool { return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'; }

function demarrer(): void
{
    header("Content-Security-Policy: default-src 'self'; connect-src 'self' https://naim.jawladev.com; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Cache-Control: no-store');
    ini_set('session.use_strict_mode', '1');
    session_name('jard');
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => https(), 'path' => '/']);
    session_start();
}

/* ---------- Langues ---------- */
function langue(): string
{
    static $l = null;
    if ($l !== null) return $l;
    $g = $_GET['lang'] ?? null;
    if (is_string($g) && in_array($g, JARD_LANGUES, true)) {
        setcookie('jard_lang', $g, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax', 'secure' => https()]);
        return $l = $g;
    }
    $c = $_COOKIE['jard_lang'] ?? '';
    return $l = in_array($c, JARD_LANGUES, true) ? $c : 'fr';
}

/** Texte traduit (non échappé) ; {x} est remplacé par $v['x']. */
function t(string $k, array $v = []): string
{
    static $d = [];
    $l = langue();
    $d[$l] ??= require __DIR__ . "/lang/$l.php";
    $s = $d[$l][$k] ?? $k;
    foreach ($v as $n => $x) $s = str_replace('{' . $n . '}', (string)$x, $s);
    return $s;
}

/* ---------- Session, droits, CSRF ---------- */
/** Utilisateur connecté, relu en base à chaque requête (désactivation et suspension immédiates). */
function moi(): ?array
{
    static $u = false;
    if ($u !== false) return $u;
    $id = (int)($_SESSION['uid'] ?? 0);
    $u = $id ? row('SELECT u.id, u.client_id, u.email, u.nom, u.role, u.actif, c.code, c.nom AS societe, c.statut, c.fin
                    FROM utilisateurs u LEFT JOIN clients c ON c.id = u.client_id WHERE u.id = ?', [$id]) : null;
    if ($u && (!$u['actif'] || ($u['client_id'] !== null && !client_ouvert($u)))) $u = null;
    if ($id && !$u) $_SESSION = [];
    return $u;
}

/** Un client suspendu, ou dont la date de fin est passée, n'a plus accès. */
function client_ouvert(array $c): bool
{
    return $c['statut'] !== 'suspendu' && ($c['fin'] === null || $c['fin'] >= date('Y-m-d'));
}

function exiger(array $roles): array
{
    $u = moi();
    if (!$u) aller('connexion');
    if (!in_array($u['role'], $roles, true)) { http_response_code(403); page(t('refuse'), '<p>' . e(t('refuse_detail')) . '</p>'); exit; }
    return $u;
}

function csrf(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function champ_csrf(): string { return '<input type="hidden" name="csrf" value="' . e(csrf()) . '">'; }
function verifier_csrf(): void
{
    if (!hash_equals(csrf(), (string)($_POST['csrf'] ?? ''))) { http_response_code(400); page(t('erreur'), '<p>' . e(t('formulaire_expire')) . '</p>'); exit; }
}

function poste(string $k, int $max = 150): string
{
    $v = $_POST[$k] ?? '';
    return is_string($v) ? mb_substr(trim($v), 0, $max) : '';
}

function aller(string $p, array $q = []): never { header('Location: ./?' . http_build_query(['p' => $p] + $q)); exit; }
function peut_gerer(array $u): bool { return in_array($u['role'], ['proprietaire', 'gestionnaire'], true); }
function refuser(): never { http_response_code(403); page(t('refuse'), '<p>' . e(t('refuse_detail')) . '</p>'); exit; }
function introuvable(): never { http_response_code(404); page(t('introuvable'), '<p><a href="./">' . e(t('accueil')) . '</a></p>'); exit; }

/** Champs d'un article (création et modification). */
function champs_article(?array $a): string
{
    $v = fn(string $k) => e((string)($a[$k] ?? ''));
    $num = fn(string $k) => isset($a[$k]) ? e($k === 'prix_achat' ? $a[$k] : qte($a[$k])) : '';
    $ch = fn(string $k, string $lib, string $attr = '', ?string $val = null) => '<label>' . e(t($lib)) . '<input name="' . $k . '" value="' . ($val ?? $v($k)) . '" ' . $attr . '></label>';
    $h = $ch('designation', 'designation', 'required maxlength="200"') . $ch('code', 'code', 'maxlength="60"') . $ch('categorie', 'categorie', 'maxlength="80"');
    $h .= '<label>' . e(t('unite')) . '<select name="unite">';
    foreach (JARD_UNITES as $u) $h .= '<option value="' . $u . '"' . (($a['unite'] ?? 'piece') === $u ? ' selected' : '') . '>' . e(t('unite_' . $u)) . '</option>';
    $h .= '</select></label><label>' . e(t('suivi')) . '<select name="suivi"><option value="quantite">' . e(t('suivi_quantite')) . '</option><option value="unitaire"' . (($a['suivi'] ?? '') === 'unitaire' ? ' selected' : '') . '>' . e(t('suivi_unitaire')) . '</option></select></label>';
    return $h . $ch('code_barres', 'code_barres', 'maxlength="80" dir="ltr"') . $ch('serie', 'serie', 'maxlength="80"')
        . $ch('pieces_par_unite', 'pieces_par_unite', 'inputmode="decimal"', $num('pieces_par_unite')) . $ch('seuil', 'seuil', 'inputmode="decimal"', $num('seuil'))
        . $ch('prix_achat', 'prix_achat', 'inputmode="decimal"', $num('prix_achat')) . $ch('devise', 'devise', 'maxlength="3" dir="ltr"');
}
function message(string $texte, string $type = 'ok'): void { $_SESSION['message'] = [$texte, $type]; }

function journal(string $evenement, string $detail = '', ?int $client = null, ?int $util = null): void
{
    q('INSERT INTO journal (client_id, utilisateur_id, evenement, detail) VALUES (?,?,?,?)', [$client, $util, $evenement, mb_substr($detail, 0, 255)]);
}

/* ---------- Connexion ---------- */
const JARD_ESSAIS = 5;
const JARD_FENETRE = 900;

/** Retourne '' si la connexion réussit, sinon la clé du message d'erreur (jamais de détail sur le compte). */
function connecter(string $code, string $email, string $mdp): string
{
    $code = strtoupper($code);
    $email = mb_strtolower($email);
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $cles = [hash('sha256', "c|$ip|$code|$email") => JARD_ESSAIS, hash('sha256', "ip|$ip") => JARD_ESSAIS * 6];
    q('DELETE FROM tentatives WHERE at < ?', [time() - JARD_FENETRE]);
    foreach ($cles as $k => $max) {
        if ((int)q('SELECT COUNT(*) FROM tentatives WHERE cle = ?', [$k])->fetchColumn() >= $max) return 'trop_essais';
    }
    if ($code === 'DEMO') demo_preparer();
    $u = $code === 'ADMIN'
        ? row('SELECT * FROM utilisateurs WHERE client_id IS NULL AND email = ?', [$email])
        : row('SELECT u.*, c.statut, c.fin FROM utilisateurs u JOIN clients c ON c.id = u.client_id WHERE c.code = ? AND u.email = ?', [$code, $email]);
    // empreinte factice : même durée que le compte existe ou non
    $ok = password_verify($mdp, $u['mot_de_passe'] ?? '$2y$10$usesomesillystringforsalt$abcdefghijklmnopqrstuv') && $u && $u['actif'];
    if (!$ok) {
        foreach (array_keys($cles) as $k) q('INSERT INTO tentatives (cle, at) VALUES (?,?)', [$k, time()]);
        return 'identifiants';
    }
    if ($u['client_id'] !== null && !client_ouvert($u)) return 'acces_ferme';
    session_regenerate_id(true);
    $_SESSION = ['uid' => (int)$u['id']];
    q('UPDATE utilisateurs SET derniere_connexion = NOW() WHERE id = ?', [$u['id']]);
    journal('connexion', '', $u['client_id'] === null ? null : (int)$u['client_id'], (int)$u['id']);
    return '';
}

/* ---------- Règles métier du socle ---------- */
function mdp_valide(string $m): bool { return mb_strlen($m) >= JARD_MDP_MIN && strlen($m) <= 72; }
function email_valide(string $m): bool { return filter_var($m, FILTER_VALIDATE_EMAIL) !== false; }

/** Crée un utilisateur d'un client. Retourne '' ou la clé d'erreur. La limite (facultative) compte les comptes actifs. */
function creer_utilisateur(int $client, string $nom, string $email, string $role, string $mdp): string
{
    if ($nom === '' || !email_valide($email) || !in_array($role, JARD_ROLES, true)) return 'champs_invalides';
    if (!mdp_valide($mdp)) return 'mdp_court';
    db()->beginTransaction();
    try {
        if (!place_libre($client)) { db()->rollBack(); return 'limite_atteinte'; }
        q('INSERT INTO utilisateurs (client_id, email, nom, role, mot_de_passe) VALUES (?,?,?,?,?)',
            [$client, mb_strtolower($email), $nom, $role, password_hash($mdp, PASSWORD_DEFAULT)]);
        db()->commit();
    } catch (PDOException $ex) {
        db()->rollBack();
        if ($ex->getCode() === '23000') return 'email_pris';
        throw $ex;
    }
    return '';
}

/** À appeler dans une transaction : verrouille la ligne du client pour que la limite tienne. */
function place_libre(int $client): bool
{
    $c = row('SELECT limite_utilisateurs FROM clients WHERE id = ? FOR UPDATE', [$client]);
    if (!$c) return false;
    if ($c['limite_utilisateurs'] === null) return true;
    return (int)q('SELECT COUNT(*) FROM utilisateurs WHERE client_id = ? AND actif = 1', [$client])->fetchColumn() < (int)$c['limite_utilisateurs'];
}

require __DIR__ . '/layout.php';
require __DIR__ . '/stock.php';
require __DIR__ . '/tableur.php';
require __DIR__ . '/format.php';
require __DIR__ . '/campagne.php';
require __DIR__ . '/securite.php';
require __DIR__ . '/demo.php';

function version_jard(): string { return (string)(json_decode((string)file_get_contents(__DIR__ . '/../version.json'), true)['version'] ?? ''); }
