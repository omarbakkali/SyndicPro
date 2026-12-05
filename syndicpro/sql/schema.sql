-- =====================================================================
-- Installation locale tout-en-un (XAMPP / phpMyAdmin)
-- Crée la base gestion_syndic + les 13 tables + des données de DÉMONSTRATION.
-- Mot de passe de tous les comptes de démo : password123
-- /!\ NE PAS UTILISER EN PRODUCTION : sur un hébergement, utilisez install.php
-- =====================================================================
SET NAMES utf8mb4;
CREATE DATABASE IF NOT EXISTS gestion_syndic CHARACTER SET utf8mb4;
USE gestion_syndic;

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

-- ---- Données de démonstration ----
INSERT INTO utilisateurs (nom, prenom, email, mot_de_passe, telephone, role, actif) VALUES
('Bennani',  'Youssef', 'admin@syndic.ma',   's1$8e634684de2bf67b$bce5e29c90f9180fa4d2f38de85a120fe271bcea65e681153644d6d72efe26e8', '0600000001', 'ADMIN', 1),
('M.',       'Ahmed',   'ahmed.syndic@syndic.ma', 's1$8e634684de2bf67b$bce5e29c90f9180fa4d2f38de85a120fe271bcea65e681153644d6d72efe26e8', '0600000002', 'SYNDIC', 1),
('Alaoui',   'Sara',    'sara.syndic@syndic.ma',  's1$8e634684de2bf67b$bce5e29c90f9180fa4d2f38de85a120fe271bcea65e681153644d6d72efe26e8', '0600000003', 'SYNDIC', 1),
('B.',       'Karim',   'karim.b@mail.com',  's1$8e634684de2bf67b$bce5e29c90f9180fa4d2f38de85a120fe271bcea65e681153644d6d72efe26e8', '0600000004', 'PROPRIETAIRE', 1),
('Z.',       'Fatima',  'fatima.z@mail.com', 's1$8e634684de2bf67b$bce5e29c90f9180fa4d2f38de85a120fe271bcea65e681153644d6d72efe26e8', '0600000005', 'PROPRIETAIRE', 1),
('Idrissi',  'Hamza',   'hamza.i@mail.com',  's1$8e634684de2bf67b$bce5e29c90f9180fa4d2f38de85a120fe271bcea65e681153644d6d72efe26e8', '0600000006', 'PROPRIETAIRE', 1);

INSERT INTO residences (nom, adresse, ville, syndic_id) VALUES
('Résidence Al Andalous', '12 Avenue Hassan II', 'Rabat', 2),
('Résidence Les Palmiers', '45 Rue Ibn Sina', 'Casablanca', 3),
('Résidence Riad Al Manar', '8 Boulevard Zerktouni', 'Rabat', 2);

INSERT INTO appartements (residence_id, proprietaire_id, numero, etage, superficie, nombre_pieces, cotisation_mensuelle) VALUES
(1, 4, '12', '3ème', 85.00, 3, 250.00),
(1, 5, '04', '1er',  65.00, 2, 250.00),
(1, NULL, '07', '2ème', 90.00, 3, 250.00),
(2, 6, '01', 'RDC',  70.00, 2, 300.00);

INSERT INTO cotisations (appartement_id, mois, annee, montant_du) VALUES
(1, 3, 2026, 250.00),
(2, 3, 2026, 250.00),
(2, 2, 2026, 250.00),
(4, 3, 2026, 300.00);

INSERT INTO paiements (cotisation_id, montant_paye, date_paiement, mode_paiement, reference, enregistre_par) VALUES
(1, 250.00, '2026-03-05', 'ESPECES', 'REC-2026-03-01', 2),
(3, 250.00, '2026-02-04', 'VIREMENT', 'REC-2026-02-04', 2);

INSERT INTO depenses (residence_id, categorie, libelle, fournisseur, montant, date_depense, mode_paiement, reference, enregistre_par) VALUES
(1, 'NETTOYAGE', 'Entretien des parties communes — mars', 'Clean Service SARL', 600.00, '2026-03-02', 'VIREMENT', 'FAC-0312', 2),
(1, 'EAU_ELECTRICITE', 'Électricité parties communes', 'Lydec / Redal', 340.50, '2026-03-10', 'VIREMENT', 'FAC-EL-03', 2),
(1, 'ASCENSEUR', 'Contrat de maintenance ascenseur', 'Ascenseurs Atlas', 450.00, '2026-02-15', 'CHEQUE', 'CHQ-1042', 2),
(2, 'GARDIENNAGE', 'Gardiennage — mars', 'Sécurité Plus', 800.00, '2026-03-01', 'VIREMENT', 'FAC-G-03', 3);

INSERT INTO assemblees (residence_id, titre, type_ag, date_ag, lieu, ordre_du_jour, statut, auteur_id) VALUES
(1, 'Assemblée générale annuelle 2026', 'ORDINAIRE', '2026-12-12 18:30:00', 'Hall de la résidence Al Andalous', '1. Approbation des comptes de l\'exercice\n2. Vote du budget prévisionnel\n3. Travaux de ravalement de façade\n4. Questions diverses', 'PLANIFIEE', 2);
