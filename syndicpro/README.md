<div align="center">

# 🏢 SyndicPro — Gestion de Copropriété

**Plateforme web complète de gestion de copropriété multi-espaces (Administrateur, Syndic & Copropriétaire) avec suivi financier, appels de cotisations, gestion des impayés, assemblées générales et réclamations.**

[![PHP](https://img.shields.io/badge/PHP-5.x%20%E2%86%92%208.x-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-MariaDB-4479A1?style=for-the-badge&logo=mysql&logoColor=white)](https://www.mysql.com/)
[![HTML5](https://img.shields.io/badge/HTML5-E34F26?style=for-the-badge&logo=html5&logoColor=white)](#)
[![CSS3](https://img.shields.io/badge/CSS3-1572B6?style=for-the-badge&logo=css3&logoColor=white)](#)
[![JavaScript](https://img.shields.io/badge/JavaScript-F7DF1E?style=for-the-badge&logo=javascript&logoColor=black)](#)
[![Licence MIT](https://img.shields.io/badge/Licence-MIT-2ea44f?style=for-the-badge)](LICENSE)

<br />

[![Démo en ligne](https://img.shields.io/badge/%F0%9F%8C%90%20Voir%20la%20D%C3%A9mo%20en%20ligne-0F766E?style=for-the-badge)](https://omar.gt.tc/SyndicPro/syndic-app-php5/login.php)
[![Portfolio](https://img.shields.io/badge/%F0%9F%92%BC%20Portfolio%20Omar%20El%20Bakkali-111827?style=for-the-badge)](https://omarbk-portfolio.vercel.app)

<br />

<img src="docs/screenshots/02-tableau-de-bord-syndic.jpg" alt="SyndicPro — Tableau de bord du syndic" width="100%" />

</div>

---

## 📌 Présentation

**SyndicPro** est une application web métier développée en **PHP / MySQL** destinée à digitaliser et simplifier la gestion quotidienne des résidences en copropriété. Elle centralise la comptabilité, le recouvrement des charges, la maintenance et la communication entre le syndic et les résidents au sein d'une interface claire, moderne et sécurisée.

---

## 📸 Aperçu en images

| 🔐 Authentification sécurisée | 📊 Tableau de bord Syndic |
| :---: | :---: |
| ![Connexion](docs/screenshots/01-connexion.jpg) | ![Tableau de bord du syndic](docs/screenshots/02-tableau-de-bord-syndic.jpg) |
| *Portail de connexion unifié avec redirection selon le rôle* | *Indicateurs clés, trésorerie sur 6 mois et taux de recouvrement* |

| 💳 Cotisations & Paiements | 📈 Bilan Financier Annuel |
| :---: | :---: |
| ![Cotisations & paiements](docs/screenshots/03-cotisations.jpg) | ![Bilan financier](docs/screenshots/04-bilan-financier.jpg) |
| *Génération mensuelle des appels de fonds et encaissements* | *Synthèse comptable par résidence avec export CSV et impression PDF* |

| 🛠️ Réclamations & Maintenance | 🏠 Espace Copropriétaire |
| :---: | :---: |
| ![Réclamations & maintenance](docs/screenshots/05-reclamations.jpg) | ![Espace copropriétaire](docs/screenshots/06-espace-coproprietaire.jpg) |
| *Suivi des incidents signalés, priorisation et réponses aux résidents* | *Vue dédiée au résident : appartement, solde, reçus, AG et annonces* |

---

## ✨ Fonctionnalités par espace

- **Espace Syndic** (`syndic/`) : Gestion des copropriétaires et appartements, appels de cotisation mensuels, encaissements et reçus, validation des paiements déclarés en ligne, suivi des impayés avec lettre de relance, dépenses et factures, bilan financier annuel (export CSV / impression PDF), assemblées générales et procès-verbaux, annonces, réclamations.
- **Espace Copropriétaire** (`proprietaire/`) : Situation financière détaillée, déclaration de paiement avec justificatif, téléchargement des reçus officiels, annonces de la résidence, réclamations avec suivi de statut, convocations aux assemblées générales.
- **Espace Administrateur** (`admin/`) : Gestion des comptes utilisateurs, des résidences et des syndics, journal d'activité complet, sauvegarde SQL de la base et diagnostic de sécurité.

---

## 🔐 Sécurité

- Mots de passe hachés, politique de robustesse et mot de passe actuel exigé pour toute modification sensible
- Protection **CSRF**, requêtes **préparées** (anti-injection SQL) et échappement systématique des sorties (**XSS**)
- Blocage temporaire après 5 échecs de connexion, expiration de session et revalidation des comptes à chaque requête
- Cloisonnement strict entre syndics et pièces jointes servies uniquement après contrôle des droits
- En-têtes HTTP de sécurité, HTTPS forçable et journalisation interne (`logs/erreurs.log`) sans affichage technique aux visiteurs
- Réinitialisation de mot de passe par jeton unique temporaire (validité 1 heure)

---

## 🚀 Installation locale (XAMPP / WAMP)

1. Copier ce dossier dans `htdocs/` (ou `www/`).
2. Importer `sql/schema.sql` dans **phpMyAdmin** (crée la base, les tables et les données de démonstration).
3. Ouvrir l'application dans le navigateur.
4. Comptes de **démonstration** (mot de passe `password123`) :
   - Administrateur : `admin@syndic.ma`
   - Syndic : `ahmed.syndic@syndic.ma`
   - Copropriétaire : `karim.b@mail.com`
5. *Optionnel* — copier `config/config.local.php.example` en `config/config.local.php` et définir `APP_ENV` à `dev` en développement local.

> ⚠️ En production, suivre [`GUIDE_HEBERGEMENT.md`](GUIDE_HEBERGEMENT.md) et utiliser l'assistant [`install.php`](install.php) (`sql/structure.sql`).

---

## 👤 Auteur & Licence

**Omar El Bakkali** — *Développeur Web & Logiciel Full-Stack*
[Portfolio](https://omarbk-portfolio.vercel.app) · [GitHub](https://github.com/omarbakkali) · [LinkedIn](https://www.linkedin.com/in/omar-bakkali/) · [bakkaliomar26@gmail.com](mailto:bakkaliomar26@gmail.com)

Distribué sous licence **MIT** — voir [`LICENSE`](LICENSE).
