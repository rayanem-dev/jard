<?php
// API d'administration JawlaDev : /jawla-admin/v1/… (brique lib/sauvegardes). Ni session ni compte de l'application.
declare(strict_types=1);
header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Content-Type: application/json; charset=utf-8');
try {
    require __DIR__ . '/app/boot.php';
    function conf(string $k, mixed $d = null): mixed { return $k === 'data_dir' ? dossier_donnees() : (config()[$k] ?? $d); }
    require __DIR__ . '/app/sauvegarde_hote.php';
    require __DIR__ . '/app/console.php';
    require __DIR__ . '/app/JawlaAdmin.php';
    $chemin = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    if (preg_match('#/jawla-admin/v1/telechargement/([a-f0-9]{32})$#', $chemin, $mt)) {
        $f = https() || conf('jawla_admin_http') ? Sauvegardes::fichierParJeton($mt[1]) : null;
        if (!$f) { http_response_code(404); exit; }
        header('Content-Type: application/octet-stream'); header('Content-Disposition: attachment; filename="' . $f['nom'] . '"'); header('Content-Length: ' . strlen($f['octets'])); header('X-Content-SHA256: ' . $f['sha256']);
        echo $f['octets']; exit;
    }
    [$code, $corps] = JawlaAdmin::repondre((string)($_SERVER['REQUEST_METHOD'] ?? ''), $chemin, $_SERVER, (string)file_get_contents('php://input'), JawlaAdmin::cle());
} catch (Throwable $e) { error_log('jawla-admin : ' . $e->getMessage()); $code = 503; $corps = null; }
http_response_code($code);
if ($corps !== null) echo $corps;
