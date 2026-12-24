<?php
// Échange entre applications : GET / POST /api/v1/inventaire, signé (docs/FORMAT-INVENTAIRE.md, § Signature).
declare(strict_types=1);
header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Content-Type: application/json; charset=utf-8');
function repondre(int $code, ?array $x = null): never { http_response_code($code); if ($x !== null) echo json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }
try {
    require __DIR__ . '/app/boot.php';
    if (!https() && empty(config()['api_http'])) repondre(403);
    $chemin = (string)($_SERVER['REQUEST_URI'] ?? '');
    $methode = (string)($_SERVER['REQUEST_METHOD'] ?? '');
    if (!preg_match('#/api/v1/inventaire(\?|$)#', $chemin) || !in_array($methode, ['GET', 'POST'], true)) repondre(404);
    $t = (int)($_SERVER['HTTP_X_JD_TIME'] ?? 0); $n = (string)($_SERVER['HTTP_X_JD_NONCE'] ?? ''); $sig = (string)($_SERVER['HTTP_X_JD_SIG'] ?? ''); $kid = (string)($_SERVER['HTTP_X_JD_KEY'] ?? '');
    if (abs(time() - $t) > 120 || !preg_match('/^[a-f0-9]{16,64}$/', $n) || !preg_match('/^[A-Za-z0-9_-]{8,32}$/', $kid)) repondre(401);
    $k = row("SELECT k.*, c.statut, c.fin FROM cles_api k JOIN clients c ON c.id = k.client_id WHERE k.cle_id = ? AND k.actif = 1", [$kid]);
    $corps = (string)file_get_contents('php://input', false, null, 0, 4_000_001);
    if (strlen($corps) > 4_000_000) repondre(413);
    if (!$k || !hash_equals(hash_hmac('sha256', implode("\n", [$methode, $chemin, $t, $n, hash('sha256', $corps)]), dechiffrer($k['secret_chiffre'])), $sig)) repondre(401);
    if (!client_ouvert($k)) repondre(403);
    q('DELETE FROM nonces WHERE at < ?', [time() - 300]);
    try { q('INSERT INTO nonces (h, at) VALUES (?,?)', [hash('sha256', "$kid|$n"), time()]); } catch (PDOException) { repondre(401); }
    $c = (int)$k['client_id'];

    if ($methode === 'GET') {
        $env = exporter_inventaire($c, null, max(0, (int)($_GET['depuis'] ?? 0)), 2000);
        repondre(200, $env);
    }
    $idem = (string)($_SERVER['HTTP_X_JD_IDEM'] ?? '');
    if (!preg_match('/^[a-f0-9]{16,64}$/', $idem)) repondre(400, ['ok' => false, 'err' => 'idem']);
    $h = hash('sha256', "$kid|$idem"); $empreinte = hash('sha256', $corps);
    q('DELETE FROM idem WHERE at < ?', [time() - 60 * 86400]);
    q('SELECT GET_LOCK(?, 30)', ["jard_api_$c"]);
    $deja = row('SELECT * FROM idem WHERE h = ?', [$h]);
    if ($deja) {
        if ($deja['empreinte'] !== $empreinte) repondre(409, ['ok' => false, 'err' => 'idem']);
        http_response_code((int)$deja['code']); echo $deja['reponse']; exit;
    }
    $env = json_decode($corps, true);
    if (!is_array($env)) repondre(400, ['ok' => false, 'err' => 'corps']);
    try { $rep = ['ok' => true, 'resultats' => importer_inventaire($c, $env, $k['app'])]; }
    catch (Refus $r) { repondre(422, ['ok' => false, 'err' => $r->getMessage()]); }
    q('INSERT INTO idem (h, empreinte, code, reponse, at) VALUES (?,?,200,?,?)', [$h, $empreinte, json_encode($rep, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), time()]);
    journal('api_recu', $k['app'] . ' ' . count($rep['resultats']), $c);
    repondre(200, $rep);
} catch (Throwable $e) { error_log('api : ' . $e->getMessage()); repondre(500); }
