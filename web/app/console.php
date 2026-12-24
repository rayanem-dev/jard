<?php
declare(strict_types=1);
/* Routes clients / évaluation / licence de la console JawlaDev (docs/reference/API-ADMIN-APPS.md). Aucune suppression, aucune donnée métier. */

trait JawlaClients
{
    private static function listeClients(?int $seul = null): array
    {
        $l = [];
        foreach (rows("SELECT c.*, (SELECT COUNT(*) FROM utilisateurs u WHERE u.client_id = c.id AND u.actif = 1) AS comptes,
                (SELECT email FROM utilisateurs u WHERE u.client_id = c.id AND u.role = 'proprietaire' ORDER BY u.id LIMIT 1) AS contact,
                (SELECT MAX(derniere_connexion) FROM utilisateurs u WHERE u.client_id = c.id) AS vu
                FROM clients c WHERE c.code <> 'DEMO'" . ($seul ? ' AND c.id = ' . $seul : '') . ' ORDER BY c.id LIMIT 2000') as $c) {
            $expire = $c['fin'] !== null && $c['fin'] < date('Y-m-d');
            $l[] = ['id' => 'c' . $c['id'], 'nom' => $c['nom'], 'contact_email' => $c['contact'],
                'licence' => ['type' => $c['type_licence'], 'debut' => $c['debut'] ?? substr($c['cree_le'], 0, 10), 'fin' => $c['fin'],
                    'statut' => $c['statut'] === 'suspendu' ? 'suspendu' : ($expire ? 'expire' : $c['statut'])],
                'utilisateurs' => (int)$c['comptes'], 'limite_utilisateurs' => $c['limite_utilisateurs'] === null ? null : (int)$c['limite_utilisateurs'], 'modules' => ['inventaire'],
                'cree' => substr($c['cree_le'], 0, 10), 'derniere_connexion' => $c['vu'] ? date('c', strtotime($c['vu'])) : null];
        }
        return ['api' => 1, 'app' => 'jard', 'version' => version_jard(), 'generated' => date('c'), 'clients' => $l];
    }
    private static function ok(int $id, string $action): array { return [200, ['ok' => true, 'client' => self::listeClients($id)['clients'][0]], 'c' . $id, $action]; }
    private static function non(int $code, string $err, string $action, string $client = '-'): array { return [$code, ['ok' => false, 'err' => $err], $client, $action]; }

    private static function evaluation(array $b): array
    {
        $nom = propre(is_string($b['nom'] ?? null) ? $b['nom'] : '');
        $email = mb_strtolower(is_string($b['contact_email'] ?? null) ? trim($b['contact_email']) : '');
        $jours = $b['jours'] ?? null;
        if ($nom === '' || !email_valide($email) || !is_int($jours)) return self::non(400, 'corps', 'evaluation');
        if ($jours < 1 || $jours > 60) return self::non(422, 'jours', 'evaluation');
        if (row('SELECT 1 FROM utilisateurs WHERE email = ? AND client_id IS NOT NULL', [$email])) return self::non(409, 'existe', 'evaluation');
        $base = substr((string)preg_replace('/[^A-Z0-9]/', '', strtoupper((string)@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nom))), 0, 14);
        if (strlen($base) < 3 || in_array($base, ['ADMIN', 'DEMO'], true)) $base = 'SOC';
        for ($code = $base, $i = 2; row('SELECT 1 FROM clients WHERE code = ?', [$code]); $i++) $code = $base . $i;
        db()->beginTransaction();
        q("INSERT INTO clients (code, nom, statut, type_licence, debut, fin) VALUES (?,?,'essai','essai',?,?)", [$code, $nom, date('Y-m-d'), date('Y-m-d', strtotime("+$jours day"))]);
        $id = (int)db()->lastInsertId();
        q("INSERT INTO utilisateurs (client_id, email, nom, role, mot_de_passe) VALUES (?,?,?,'proprietaire',?)", [$id, $email, $nom, password_hash(bin2hex(random_bytes(20)), PASSWORD_DEFAULT)]);
        $uid = (int)db()->lastInsertId();
        journal('evaluation', $code, $id);
        db()->commit();
        envoyer_mail($email, 'Jard : votre évaluation / Your free evaluation / تجربتك المجانية',
            "Bonjour,\nVotre évaluation gratuite de Jard est prête ($jours jours). Code société : $code. Choisissez votre mot de passe : " . lien_definir($uid)
            . "\n\nYour free Jard evaluation is ready. Company code: $code. Use the link above to choose your password.\n\nتجربتكم المجانية جاهزة. رمز الشركة: $code. استعملوا الرابط أعلاه لاختيار كلمة المرور.\n");
        return self::ok($id, 'evaluation');
    }
    private static function licence(array $b): array
    {
        $ref = is_string($b['id'] ?? null) ? $b['id'] : '';
        $action = is_string($b['action'] ?? null) ? $b['action'] : '';
        if (!preg_match('/^c(\d{1,9})$/', $ref, $m) || $action === '') return self::non(400, 'corps', 'licence');
        $c = row("SELECT * FROM clients WHERE id = ? AND code <> 'DEMO'", [(int)$m[1]]);
        if (!$c) return self::non(404, 'client', 'licence', $ref);
        $date = function (mixed $d): ?string { $x = is_string($d) ? DateTimeImmutable::createFromFormat('!Y-m-d', $d) : false; return $x && $x->format('Y-m-d') === $d ? $d : null; };
        switch ($action) {
            case 'prolonger':
                $j = $b['jours'] ?? null;
                if (!is_int($j) || $j < 1 || $j > 1100) return self::non(422, 'jours', 'licence', $ref);
                q('UPDATE clients SET fin = ? WHERE id = ?', [date('Y-m-d', strtotime(max($c['fin'] ?? '', date('Y-m-d')) . " +$j day")), $c['id']]);
                break;
            case 'fin':
                if (!($d = $date($b['date'] ?? null))) return self::non(422, 'date', 'licence', $ref);
                q('UPDATE clients SET fin = ? WHERE id = ?', [$d, $c['id']]);
                break;
            case 'suspendre': q("UPDATE clients SET statut = 'suspendu' WHERE id = ?", [$c['id']]); break;
            case 'reactiver': q('UPDATE clients SET statut = ? WHERE id = ?', [$c['type_licence'] === 'essai' ? 'essai' : 'actif', $c['id']]); break;
            case 'convertir':
                if ($c['type_licence'] !== 'essai') return self::non(409, 'deja_payant', 'licence', $ref);
                $type = $b['type'] ?? ''; $d = $date($b['fin'] ?? null); $lim = $b['limite_utilisateurs'] ?? null;
                if (!in_array($type, ['mensuel', 'annuel'], true) || !$d || ($lim !== null && (!is_int($lim) || $lim < 1 || $lim > 99999))) return self::non(422, 'valeur', 'licence', $ref);
                q("UPDATE clients SET type_licence = ?, statut = 'actif', fin = ?, limite_utilisateurs = ? WHERE id = ?", [$type, $d, $lim, $c['id']]);
                break;
            default: return self::non(400, 'action', 'licence', $ref);
        }
        journal('licence', $action, (int)$c['id']);
        return self::ok((int)$c['id'], 'licence');
    }
}
