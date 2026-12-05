<?php
/**
 * Mises à niveau automatiques de la base de données (idempotentes : sans danger si déjà appliquées).
 * Appelées à la connexion et quand un module détecte qu'une table manque.
 * Si l'utilisateur MySQL n'a pas le droit CREATE/ALTER, l'erreur est consignée dans logs/erreurs.log.
 */
function migrerBase($pdo)
{
    $ok = true;
    $tables = array(
        'depenses' => "CREATE TABLE IF NOT EXISTS depenses (
            id INT AUTO_INCREMENT PRIMARY KEY, residence_id INT NOT NULL,
            categorie ENUM('EAU_ELECTRICITE','NETTOYAGE','ASCENSEUR','GARDIENNAGE','JARDINAGE','MAINTENANCE','ASSURANCE','HONORAIRES','TRAVAUX','AUTRE') NOT NULL DEFAULT 'AUTRE',
            libelle VARCHAR(180) NOT NULL, fournisseur VARCHAR(150) DEFAULT NULL, montant DECIMAL(10,2) NOT NULL,
            date_depense DATE NOT NULL, mode_paiement ENUM('ESPECES','CHEQUE','VIREMENT','CARTE') NOT NULL DEFAULT 'VIREMENT',
            reference VARCHAR(80) DEFAULT NULL, justificatif VARCHAR(255) DEFAULT NULL, enregistre_par INT DEFAULT NULL,
            date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_dep_date (date_depense), INDEX idx_dep_residence (residence_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8",
        'assemblees' => "CREATE TABLE IF NOT EXISTS assemblees (
            id INT AUTO_INCREMENT PRIMARY KEY, residence_id INT NOT NULL, titre VARCHAR(160) NOT NULL,
            type_ag ENUM('ORDINAIRE','EXTRAORDINAIRE') NOT NULL DEFAULT 'ORDINAIRE', date_ag DATETIME NOT NULL,
            lieu VARCHAR(180) DEFAULT NULL, ordre_du_jour TEXT NOT NULL,
            statut ENUM('PLANIFIEE','TENUE','ANNULEE') NOT NULL DEFAULT 'PLANIFIEE', proces_verbal TEXT DEFAULT NULL,
            auteur_id INT DEFAULT NULL, date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_ag_date (date_ag)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8",
        'journal_activite' => "CREATE TABLE IF NOT EXISTS journal_activite (
            id INT AUTO_INCREMENT PRIMARY KEY, utilisateur_id INT DEFAULT NULL, utilisateur_nom VARCHAR(200) DEFAULT NULL,
            role VARCHAR(20) DEFAULT NULL, action VARCHAR(60) NOT NULL, details VARCHAR(500) DEFAULT NULL,
            adresse_ip VARCHAR(45) DEFAULT NULL, date_action TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_journal_date (date_action), INDEX idx_journal_action (action)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8",
        'tentatives_connexion' => "CREATE TABLE IF NOT EXISTS tentatives_connexion (
            id INT AUTO_INCREMENT PRIMARY KEY, email VARCHAR(150) NOT NULL, adresse_ip VARCHAR(45) NOT NULL,
            date_tentative TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_tc_email (email), INDEX idx_tc_ip (adresse_ip), INDEX idx_tc_date (date_tentative)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8",
        'reinitialisations_mdp' => "CREATE TABLE IF NOT EXISTS reinitialisations_mdp (
            id INT AUTO_INCREMENT PRIMARY KEY, utilisateur_id INT DEFAULT NULL, email VARCHAR(150) NOT NULL,
            jeton_hash CHAR(64) NOT NULL, expire_le DATETIME NOT NULL, utilise TINYINT(1) NOT NULL DEFAULT 0,
            adresse_ip VARCHAR(45) DEFAULT NULL, date_creation TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_rm_hash (jeton_hash), INDEX idx_rm_email (email), INDEX idx_rm_date (date_creation)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8",
    );
    foreach ($tables as $nom => $sql) {
        if (!tableExiste($pdo, $nom)) {
            try {
                $pdo->query($sql);
            } catch (Exception $ex) {
                ecrireLog('Migration (' . $nom . ') impossible : ' . $ex->getMessage());
                $ok = false;
            }
        }
    }
    if (!colonneExiste($pdo, 'utilisateurs', 'cree_par')) {
        try {
            $pdo->query("ALTER TABLE utilisateurs ADD COLUMN cree_par INT DEFAULT NULL");
        } catch (Exception $ex) {
            ecrireLog('Migration (utilisateurs.cree_par) impossible : ' . $ex->getMessage());
            $ok = false;
        }
        // le cache de colonneExiste est statique : on laisse la prochaine requête relire l'état réel
    }
    if (!tableExiste($pdo, 'demandes_paiement')) {
        try {
            $pdo->query("CREATE TABLE IF NOT EXISTS demandes_paiement (
                id INT AUTO_INCREMENT PRIMARY KEY, cotisation_id INT NOT NULL, proprietaire_id INT NOT NULL,
                montant DECIMAL(10,2) NOT NULL, mode_paiement ENUM('ESPECES','VIREMENT','CHEQUE') NOT NULL DEFAULT 'VIREMENT',
                reference VARCHAR(100) DEFAULT NULL, justificatif VARCHAR(255) DEFAULT NULL, commentaire VARCHAR(500) DEFAULT NULL,
                statut ENUM('EN_ATTENTE','ACCEPTEE','REFUSEE') NOT NULL DEFAULT 'EN_ATTENTE', commentaire_syndic VARCHAR(500) DEFAULT NULL,
                traite_par INT DEFAULT NULL, date_demande TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, date_traitement DATETIME DEFAULT NULL,
                INDEX idx_dp_statut (statut), INDEX idx_dp_proprietaire (proprietaire_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8");
        } catch (Exception $ex) {
            ecrireLog('Migration (demandes_paiement) impossible : ' . $ex->getMessage());
            $ok = false;
        }
    }
    return $ok;
}

/** Vérifie rapidement si la base est à jour (sans rien modifier). */
function baseAJour($pdo)
{
    foreach (array('depenses', 'assemblees', 'journal_activite', 'tentatives_connexion', 'reinitialisations_mdp', 'demandes_paiement') as $t) {
        if (!tableExiste($pdo, $t)) {
            return false;
        }
    }
    return colonneExiste($pdo, 'utilisateurs', 'cree_par');
}
