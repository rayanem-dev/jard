<?php
declare(strict_types=1);
/* « Société Démo » : données fictives, remise à zéro à la première connexion de chaque jour. Accès demo / demo. */

function est_demo(?array $u): bool { return ($u['code'] ?? '') === 'DEMO'; }

function demo_preparer(): void
{
    q('SELECT GET_LOCK(?, 30)', ['jard_demo']);
    try {
        $c = row("SELECT id, debut FROM clients WHERE code = 'DEMO'");
        if ($c && $c['debut'] === date('Y-m-d')) return;
        if (!$c) { q("INSERT INTO clients (code, nom, statut, type_licence) VALUES ('DEMO','Société Démo','actif','gratuit')"); $id = (int)db()->lastInsertId(); }
        else $id = (int)$c['id'];
        foreach (['saisies', 'campagne_lignes', 'campagnes', 'mouvements', 'articles', 'emplacements', 'cles_api', 'utilisateurs'] as $t) q("DELETE FROM $t WHERE client_id = ?", [$id]);
        q("INSERT INTO utilisateurs (client_id, email, nom, role, mot_de_passe) VALUES (?, 'demo', 'Démo', 'proprietaire', ?)", [$id, password_hash('demo', PASSWORD_DEFAULT)]);
        $lieux = [];
        foreach (['Magasin', 'Réserve', 'Atelier'] as $n) $lieux[] = emplacement_creer($id, $n);
        foreach ([['A-001', 'Ramette de papier A4', 'Bureau', 'paquet', 40, '10', 0], ['A-002', 'Cartouche d’encre noire', 'Bureau', 'piece', 3, '5', 0], ['A-003', 'Huile végétale 5 L', 'Cuisine', 'piece', 24, '8', 1],
                  ['A-004', 'Farine 25 kg', 'Cuisine', 'sac', 12, '4', 1], ['A-005', 'Vis 4 × 40 (boîte de 200)', 'Atelier', 'boite', 15, '3', 2], ['A-006', 'Gants de travail', 'Atelier', 'paquet', 9, '10', 2]] as [$code, $d, $cat, $un, $q, $seuil, $l]) {
            $a = article_enregistrer($id, ['code' => $code, 'designation' => $d, 'categorie' => $cat, 'unite' => $un, 'seuil' => $seuil]);
            mouvement_inserer($id, ['type' => 'entree', 'nature' => 'reception', 'article_id' => $a, 'quantite' => (string)$q, 'vers_id' => $lieux[$l], 'motif' => 'Stock de départ', 'par' => 'Démo']);
        }
        $m = article_enregistrer($id, ['code' => 'M-001', 'designation' => 'Perceuse à percussion', 'categorie' => 'Outillage', 'suivi' => 'unitaire', 'serie' => 'DEMO-0001']);
        mouvement_inserer($id, ['type' => 'entree', 'article_id' => $m, 'quantite' => '1', 'vers_id' => $lieux[2], 'par' => 'Démo']);
        campagne_creer($id, 'Inventaire de démonstration', 'Démo');
        q('UPDATE clients SET debut = ? WHERE id = ?', [date('Y-m-d'), $id]);
    } finally { q('SELECT RELEASE_LOCK(?)', ['jard_demo']); }
}
