<?php
declare(strict_types=1);
/* Adaptateur de Jard pour la brique sauvegardes. Un espace = un client (ou l'éditeur) ; DEMO est exclue. */
require_once __DIR__ . '/Sauvegardes.php';

/** Tables d'un client, dans l'ordre de réinsertion. Les clés d'échange sont comprises (chiffrées). */
const JARD_TABLES = ['utilisateurs', 'emplacements', 'articles', 'mouvements', 'campagnes', 'campagne_lignes', 'saisies', 'cles_api'];

final class SauvegardesHoteJard implements SauvegardesHote
{
    public function application(): string { return 'jard'; }
    public function version(): string { return version_jard(); }
    public function schema(): int { return 1; }
    public function espaces(): array
    {
        $o = ['ADMIN' => ['code' => 'ADMIN', 'nom' => 'JawlaDev', 'prefixe' => '', 'portee' => 'editeur']];
        foreach (rows("SELECT code, nom FROM clients WHERE code <> 'DEMO'") as $c) $o[$c['code']] = ['code' => $c['code'], 'nom' => $c['nom'], 'prefixe' => '', 'portee' => 'espace'];
        return $o;
    }
    private function id(array $e): int { return (int)q('SELECT id FROM clients WHERE code = ?', [$e['code']])->fetchColumn(); }
    public function exporter(array $e): array
    {
        if ($e['portee'] === 'editeur') return ['tables' => ['utilisateurs' => rows('SELECT * FROM utilisateurs WHERE client_id IS NULL')], 'photos' => []];
        $c = $this->id($e); $t = [];
        foreach (JARD_TABLES as $n) $t[$n] = rows("SELECT * FROM $n WHERE client_id = ?", [$c]);
        $photos = [];
        foreach ($t['saisies'] as $s) if ($s['photo'] && ($f = photo_chemin($c, $s['photo'])) && is_file($f)) $photos[$s['photo']] = base64_encode((string)file_get_contents($f));
        return ['tables' => $t, 'photos' => $photos];
    }
    public function importer(array $e, array $contenu): array
    {
        $editeur = $e['portee'] === 'editeur';
        $c = $editeur ? null : $this->id($e);
        $n = 0;
        db()->beginTransaction();
        try {
            $tables = $editeur ? ['utilisateurs'] : JARD_TABLES;
            foreach (array_reverse($tables) as $nom) q("DELETE FROM $nom WHERE client_id " . ($editeur ? 'IS NULL' : '= ' . (int)$c));
            foreach ($tables as $nom) {
                $cols = array_column(rows("SHOW COLUMNS FROM $nom"), 'Field');
                foreach ($contenu['tables'][$nom] ?? [] as $ligne) {
                    // seules les colonnes connues sont reprises, et toujours dans l'espace cible
                    $l = array_intersect_key($ligne, array_flip($cols));
                    unset($l['portee']);
                    $l['client_id'] = $c;
                    q("INSERT INTO $nom (`" . implode('`,`', array_keys($l)) . '`) VALUES (' . implode(',', array_fill(0, count($l), '?')) . ')', array_values($l));
                    $n++;
                }
            }
            db()->commit();
        } catch (Throwable $x) { db()->rollBack(); throw $x; }
        foreach ($contenu['photos'] ?? [] as $nom => $b64) {
            if ($c && ($f = photo_chemin($c, (string)$nom))) { if (!is_dir(dirname($f))) @mkdir(dirname($f), 0700, true); file_put_contents($f, base64_decode($b64)); }
        }
        return ['tables' => count($tables), 'lignes' => $n];
    }
    public function exclusif(callable $f)
    {
        q('SELECT GET_LOCK(?, 30)', ['jard_restauration']);
        try { return $f(); } finally { q('SELECT RELEASE_LOCK(?)', ['jard_restauration']); }
    }
    public function nomsConfirmation(array $e): array { return []; }
    public function dossierDonnees(): string { return dossier_donnees(); }
    public function urlBase(): string { return url_app(); }
    public function cleConfiguree(): string { return (string)(config()['backup_key'] ?? ''); }
}
Sauvegardes::hote(new SauvegardesHoteJard());
