-- Lot 1 : socle multisite (base commune, client_id sur chaque table métier).
CREATE TABLE IF NOT EXISTS clients (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL UNIQUE,
  nom VARCHAR(150) NOT NULL,
  statut ENUM('essai','actif','suspendu') NOT NULL DEFAULT 'essai',
  fin DATE NULL,
  limite_utilisateurs INT UNSIGNED NULL,
  type_licence ENUM('essai','mensuel','annuel','gratuit') NOT NULL DEFAULT 'essai',
  debut DATE NULL,
  stock_negatif ENUM('signaler','refuser') NOT NULL DEFAULT 'signaler',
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

-- Stock : tout est filtré par client_id. Les mouvements ne sont jamais modifiés ni effacés.
CREATE TABLE IF NOT EXISTS articles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  client_id INT UNSIGNED NOT NULL,
  uid VARCHAR(64) NOT NULL,
  code VARCHAR(60) NULL,
  designation VARCHAR(200) NOT NULL,
  categorie VARCHAR(80) NULL,
  unite VARCHAR(20) NOT NULL DEFAULT 'piece',
  suivi ENUM('quantite','unitaire') NOT NULL DEFAULT 'quantite',
  serie VARCHAR(80) NULL,
  code_barres VARCHAR(80) NULL,
  pieces_par_unite DECIMAL(12,3) NULL,
  seuil DECIMAL(18,3) NULL,
  prix_achat DECIMAL(18,2) NULL,
  devise CHAR(3) NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  maj_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_art_uid (client_id, uid),
  UNIQUE KEY uq_art_code (client_id, code),
  KEY idx_art_barres (client_id, code_barres)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS emplacements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  client_id INT UNSIGNED NOT NULL,
  uid VARCHAR(64) NOT NULL,
  nom VARCHAR(150) NOT NULL,
  alias TEXT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_emp_uid (client_id, uid)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mouvements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  client_id INT UNSIGNED NOT NULL,
  uid VARCHAR(64) NOT NULL,
  date DATETIME NOT NULL,
  type ENUM('entree','sortie','transfert','ajustement','annulation') NOT NULL,
  nature VARCHAR(20) NULL,
  article_id INT UNSIGNED NOT NULL,
  quantite DECIMAL(18,3) NOT NULL,
  de_id INT UNSIGNED NULL,
  vers_id INT UNSIGNED NULL,
  motif VARCHAR(255) NULL,
  par VARCHAR(120) NULL,
  origine_app VARCHAR(40) NULL,
  origine_ref VARCHAR(80) NULL,
  annule_id INT UNSIGNED NULL,
  recu_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_mvt_uid (client_id, uid),
  UNIQUE KEY uq_mvt_annule (annule_id),
  KEY idx_mvt_article (client_id, article_id, date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS campagnes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  client_id INT UNSIGNED NOT NULL,
  uid VARCHAR(64) NOT NULL,
  nom VARCHAR(120) NOT NULL,
  etat ENUM('ouverte','cloturee') NOT NULL DEFAULT 'ouverte',
  cree_le DATETIME NOT NULL,
  cloture_le DATETIME NULL,
  cree_par VARCHAR(120) NULL,
  KEY idx_camp (client_id, etat)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Une ligne par article et emplacement (0 = sans emplacement). compte NULL = pas encore trouvé.
CREATE TABLE IF NOT EXISTS campagne_lignes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  client_id INT UNSIGNED NOT NULL,
  campagne_id INT UNSIGNED NOT NULL,
  article_id INT UNSIGNED NOT NULL,
  emplacement_id INT UNSIGNED NOT NULL DEFAULT 0,
  theorique DECIMAL(18,3) NOT NULL DEFAULT 0,
  compte DECIMAL(18,3) NULL,
  compte_par VARCHAR(120) NULL,
  compte_le DATETIME NULL,
  motif VARCHAR(255) NULL,
  UNIQUE KEY uq_ligne (campagne_id, article_id, emplacement_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Chaque saisie est gardée ; op_uid (créé sur le téléphone) empêche le double comptage.
CREATE TABLE IF NOT EXISTS saisies (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  client_id INT UNSIGNED NOT NULL,
  campagne_id INT UNSIGNED NOT NULL,
  op_uid VARCHAR(64) NOT NULL,
  article_id INT UNSIGNED NOT NULL,
  emplacement_id INT UNSIGNED NOT NULL DEFAULT 0,
  quantite DECIMAL(18,3) NOT NULL,
  motif VARCHAR(255) NULL,
  par VARCHAR(120) NULL,
  le DATETIME NOT NULL,
  photo VARCHAR(80) NULL,
  UNIQUE KEY uq_saisie (client_id, op_uid),
  KEY idx_saisie (campagne_id, article_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cles_api (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  client_id INT UNSIGNED NOT NULL,
  cle_id VARCHAR(32) NOT NULL UNIQUE,
  secret_chiffre VARCHAR(255) NOT NULL,
  app VARCHAR(40) NOT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  cree_le DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS nonces (
  h CHAR(64) NOT NULL PRIMARY KEY,
  at INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS idem (
  h CHAR(64) NOT NULL PRIMARY KEY,
  empreinte CHAR(64) NOT NULL,
  code SMALLINT NOT NULL,
  reponse MEDIUMTEXT NOT NULL,
  at INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS jetons (
  h CHAR(64) NOT NULL PRIMARY KEY,
  utilisateur_id INT UNSIGNED NOT NULL,
  expire INT UNSIGNED NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
