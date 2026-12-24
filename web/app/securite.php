<?php
declare(strict_types=1);
/* Secrets des clés d'échange (chiffrés au repos), jetons d'invitation, courrier. */

function cle_maitre(): string
{
    $k = (string)(config()['app_key'] ?? '') ?: (string)(config()['install_key'] ?? '');
    if (strlen($k) < 32) throw new RuntimeException('app_key absente');
    return hash('sha256', 'jard|' . $k, true);
}
function chiffrer(string $clair): string
{
    $iv = random_bytes(12);
    $c = openssl_encrypt($clair, 'aes-256-gcm', cle_maitre(), OPENSSL_RAW_DATA, $iv, $tag);
    return base64_encode($iv . $tag . $c);
}
function dechiffrer(string $b): string
{
    $b = (string)base64_decode($b, true);
    $c = openssl_decrypt(substr($b, 28), 'aes-256-gcm', cle_maitre(), OPENSSL_RAW_DATA, substr($b, 0, 12), substr($b, 12, 16));
    if ($c === false) throw new RuntimeException('clé illisible');
    return $c;
}
function url_app(): string { return rtrim((string)(config()['app_url'] ?? 'https://jard.jawladev.com'), '/'); }

/** Lien à usage unique pour choisir son mot de passe (7 jours). L'adresse vient de la configuration, jamais de la requête. */
function lien_definir(int $utilisateur): string
{
    $t = bin2hex(random_bytes(32));
    q('INSERT INTO jetons (h, utilisateur_id, expire) VALUES (?,?,?)', [hash('sha256', $t), $utilisateur, time() + 7 * 86400]);
    return url_app() . '/?p=definir&t=' . $t;
}
function envoyer_mail(string $a, string $sujet, string $texte): bool
{
    $de = (string)(config()['mail_from'] ?? '');
    if ($de === '' || !email_valide($a)) return false;
    return @mail($a, '=?UTF-8?B?' . base64_encode($sujet) . '?=', $texte, "From: Jard <$de>\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n");
}
