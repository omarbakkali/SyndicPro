-- =====================================================================
-- Structure de la base de données (production, aucune donnée de démonstration)
-- Utilisé automatiquement par install.php. Peut aussi être importé à la main
-- dans une base VIDE (phpMyAdmin > Importer). Compatible MySQL 5.5+ / MariaDB.
-- =====================================================================
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS utilisateurs (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    nom             VARCHAR(100) NOT NULL,
    prenom          VARCHAR(100) NOT NULL,
    email           VARCHAR(150) NOT NULL UNIQUE,
    mot_de_passe    VARCHAR(255) NOT NULL,
    telephone       VARCHAR(30)  DEFAULT NULL,
    role            ENUM('ADMIN','SYNDIC','PROPRIETAIRE') NOT NULL,
    actif           TINYINT(1)   NOT NULL DEFAULT 1,
    cree_par        INT DEFAULT NULL,
    date_creation   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS residences (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    nom             VARCHAR(150) NOT NULL,
    adresse         VARCHAR(255) NOT NULL,
    ville           VARCHAR(100) DEFAULT NULL,
    syndic_id       INT DEFAULT NULL,
    date_creation   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_residence_syndic FOREIGN KEY (syndic_id)
        REFERENCES utilisateurs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS appartements (
    id                          INT AUTO_INCREMENT PRIMARY KEY,
    residence_id                INT NOT NULL,
    proprietaire_id             INT DEFAULT NULL,
    numero                      VARCHAR(20) NOT NULL,
    etage                       VARCHAR(10) DEFAULT NULL,
    superficie                  DECIMAL(6,2) DEFAULT NULL,
    nombre_pieces               TINYINT DEFAULT NULL,
    cotisation_mensuelle        DECIMAL(10,2) NOT NULL DEFAULT 0,
    date_creation               TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_appart_residence FOREIGN KEY (residence_id)
        REFERENCES residences(id) ON DELETE CASCADE,
    CONSTRAINT fk_appart_proprietaire FOREIGN KEY (proprietaire_id)
        REFERENCES utilisateurs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cotisations (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    appartement_id  INT NOT NULL,
    mois            TINYINT NOT NULL,      -- 1 à 12
    annee           SMALLINT NOT NULL,
    montant_du      DECIMAL(10,2) NOT NULL,
    date_creation   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_appel (appartement_id, mois, annee),
    CONSTRAINT fk_cotisation_appart FOREIGN KEY (appartement_id)
        REFERENCES appartements(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS paiements (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    cotisation_id   INT NOT NULL,
    montant_paye    DECIMAL(10,2) NOT NULL,
    date_paiement   DATE NOT NULL,
    mode_paiement   ENUM('ESPECES','CHEQUE','VIREMENT','CARTE') NOT NULL DEFAULT 'ESPECES',
    reference       VARCHAR(50) DEFAULT NULL,
    enregistre_par  INT DEFAULT NULL,
    date_creation   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_paiement_cotisation FOREIGN KEY (cotisation_id)
        REFERENCES cotisations(id) ON DELETE CASCADE,
    CONSTRAINT fk_paiement_syndic FOREIGN KEY (enregistre_par)
        REFERENCES utilisateurs(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS reclamations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    appartement_id INT NOT NULL,
    auteur_id INT NOT NULL,
    titre VARCHAR(150) NOT NULL,
    description TEXT NOT NULL,
    categorie ENUM('PLOMBERIE','ELECTRICITE','ASCENSEUR','NETTOYAGE','SECURITE','AUTRE') NOT NULL DEFAULT 'AUTRE',
    priorite ENUM('BASSE','NORMALE','URGENTE') NOT NULL DEFAULT 'NORMALE',
    statut ENUM('NOUVELLE','EN_COURS','RESOLUE','REJETEE') NOT NULL DEFAULT 'NOUVELLE',
    reponse_syndic TEXT DEFAULT NULL,
    date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_maj TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT fk_reclamation_appart FOREIGN KEY (appartement_id) REFERENCES appartements(id) ON DELETE CASCADE,
    CONSTRAINT fk_reclamation_auteur FOREIGN KEY (auteur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS annonces (
    id INT AUTO_INCREMENT PRIMARY KEY,
    residence_id INT NOT NULL,
    auteur_id INT NOT NULL,
    titre VARCHAR(150) NOT NULL,
    contenu TEXT NOT NULL,
    important TINYINT(1) NOT NULL DEFAULT 0,
    date_publication TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_annonce_residence FOREIGN KEY (residence_id) REFERENCES residences(id) ON DELETE CASCADE,
    CONSTRAINT fk_annonce_auteur FOREIGN KEY (auteur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS demandes_paiement (
 id INT AUTO_INCREMENT PRIMARY KEY,
 cotisation_id INT NOT NULL,
 proprietaire_id INT NOT NULL,
 montant DECIMAL(10,2) NOT NULL,
 mode_paiement ENUM('ESPECES','VIREMENT','CHEQUE') NOT NULL DEFAULT 'VIREMENT',
 reference VARCHAR(100) DEFAULT NULL,
 justificatif VARCHAR(255) DEFAULT NULL,
 commentaire VARCHAR(500) DEFAULT NULL,
 statut ENUM('EN_ATTENTE','ACCEPTEE','REFUSEE') NOT NULL DEFAULT 'EN_ATTENTE',
 commentaire_syndic VARCHAR(500) DEFAULT NULL,
 traite_par INT DEFAULT NULL,
 date_demande TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 date_traitement DATETIME DEFAULT NULL,
 CONSTRAINT fk_dp_cotisation FOREIGN KEY (cotisation_id) REFERENCES cotisations(id) ON DELETE CASCADE,
 CONSTRAINT fk_dp_proprietaire FOREIGN KEY (proprietaire_id) REFERENCES utilisateurs(id) ON DELETE CASCADE,
 CONSTRAINT fk_dp_syndic FOREIGN KEY (traite_par) REFERENCES utilisateurs(id) ON DELETE SET NULL,
 INDEX idx_dp_statut (statut), INDEX idx_dp_proprietaire (proprietaire_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS depenses (
 id INT AUTO_INCREMENT PRIMARY KEY,
 residence_id INT NOT NULL,
 categorie ENUM('EAU_ELECTRICITE','NETTOYAGE','ASCENSEUR','GARDIENNAGE','JARDINAGE','MAINTENANCE','ASSURANCE','HONORAIRES','TRAVAUX','AUTRE') NOT NULL DEFAULT 'AUTRE',
 libelle VARCHAR(180) NOT NULL,
 fournisseur VARCHAR(150) DEFAULT NULL,
 montant DECIMAL(10,2) NOT NULL,
 date_depense DATE NOT NULL,
 mode_paiement ENUM('ESPECES','CHEQUE','VIREMENT','CARTE') NOT NULL DEFAULT 'VIREMENT',
 reference VARCHAR(80) DEFAULT NULL,
 justificatif VARCHAR(255) DEFAULT NULL,
 enregistre_par INT DEFAULT NULL,
 date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_dep_residence FOREIGN KEY (residence_id) REFERENCES residences(id) ON DELETE CASCADE,
 CONSTRAINT fk_dep_user FOREIGN KEY (enregistre_par) REFERENCES utilisateurs(id) ON DELETE SET NULL,
 INDEX idx_dep_date (date_depense), INDEX idx_dep_residence (residence_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS assemblees (
 id INT AUTO_INCREMENT PRIMARY KEY,
 residence_id INT NOT NULL,
 titre VARCHAR(160) NOT NULL,
 type_ag ENUM('ORDINAIRE','EXTRAORDINAIRE') NOT NULL DEFAULT 'ORDINAIRE',
 date_ag DATETIME NOT NULL,
 lieu VARCHAR(180) DEFAULT NULL,
 ordre_du_jour TEXT NOT NULL,
 statut ENUM('PLANIFIEE','TENUE','ANNULEE') NOT NULL DEFAULT 'PLANIFIEE',
 proces_verbal TEXT DEFAULT NULL,
 auteur_id INT DEFAULT NULL,
 date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_ag_residence FOREIGN KEY (residence_id) REFERENCES residences(id) ON DELETE CASCADE,
 CONSTRAINT fk_ag_auteur FOREIGN KEY (auteur_id) REFERENCES utilisateurs(id) ON DELETE SET NULL,
 INDEX idx_ag_date (date_ag)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS journal_activite (
 id INT AUTO_INCREMENT PRIMARY KEY,
 utilisateur_id INT DEFAULT NULL,
 utilisateur_nom VARCHAR(200) DEFAULT NULL,
 role VARCHAR(20) DEFAULT NULL,
 action VARCHAR(60) NOT NULL,
 details VARCHAR(500) DEFAULT NULL,
 adresse_ip VARCHAR(45) DEFAULT NULL,
 date_action TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_journal_date (date_action), INDEX idx_journal_action (action)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tentatives_connexion (
 id INT AUTO_INCREMENT PRIMARY KEY,
 email VARCHAR(150) NOT NULL,
 adresse_ip VARCHAR(45) NOT NULL,
 date_tentative TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_tc_email (email), INDEX idx_tc_ip (adresse_ip), INDEX idx_tc_date (date_tentative)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS reinitialisations_mdp (
 id INT AUTO_INCREMENT PRIMARY KEY, utilisateur_id INT DEFAULT NULL, email VARCHAR(150) NOT NULL,
 jeton_hash CHAR(64) NOT NULL, expire_le DATETIME NOT NULL, utilise TINYINT(1) NOT NULL DEFAULT 0,
 adresse_ip VARCHAR(45) DEFAULT NULL, date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_rm_hash (jeton_hash), INDEX idx_rm_email (email), INDEX idx_rm_date (date_creation)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
