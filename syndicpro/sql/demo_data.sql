-- Données de DÉMONSTRATION (mot de passe de tous les comptes : password123)
-- À ne JAMAIS charger sur un site en production. Chargées seulement si vous cochez l'option dans install.php.
SET NAMES utf8mb4;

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
