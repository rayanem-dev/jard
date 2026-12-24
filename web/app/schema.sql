-- Lot 1 : socle multisite (base commune, client_id sur chaque table métier).
CREATE TABLE IF NOT EXISTS clients (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL UNIQUE,
  nom VARCHAR(150) NOT NULL,
  statut ENUM('essai','actif','suspendu') NOT NULL DEFAULT 'essai',
  fin DATE NULL,
  limite_utilisateurs INT UNSIGNED NULL,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS utilisateurs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  client_id INT UNSIGNED NULL,
  portee INT UNSIGNED AS (COALESCE(client_id, 0)) STORED,
  email VARCHAR(150) NOT NULL,
  nom VARCHAR(120) NOT NULL,
  role ENUM('editeur','proprietaire','gestionnaire','magasinier','lecteur') NOT NULL,
  mot_de_passe VARCHAR(255) NOT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  derniere_connexion DATETIME NULL,
  UNIQUE KEY uq_email (portee, email),
  CONSTRAINT fk_util_client FOREIGN KEY (client_id) REFERENCES clients(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tentatives (
  cle CHAR(64) NOT NULL,
  at INT UNSIGNED NOT NULL,
  KEY idx_tentatives (cle, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS journal (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  client_id INT UNSIGNED NULL,
  utilisateur_id INT UNSIGNED NULL,
  evenement VARCHAR(40) NOT NULL,
  detail VARCHAR(255) NULL,
  KEY idx_journal (client_id, at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
