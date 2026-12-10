<div align="center">

# 🏢 SyndicPro — Gestion de Copropriété

**Plateforme web complète de gestion de copropriété multi-espaces (Administrateur, Syndic & Copropriétaire) avec suivi financier, appels de cotisations, gestion des impayés, assemblées générales et réclamations.**

[![PHP](https://img.shields.io/badge/PHP-5.x%20%E2%86%92%208.x-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-MariaDB-4479A1?style=for-the-badge&logo=mysql&logoColor=white)](https://www.mysql.com/)
[![HTML5](https://img.shields.io/badge/HTML5-E34F26?style=for-the-badge&logo=html5&logoColor=white)](#)
[![CSS3](https://img.shields.io/badge/CSS3-1572B6?style=for-the-badge&logo=css3&logoColor=white)](#)
[![JavaScript](https://img.shields.io/badge/JavaScript-F7DF1E?style=for-the-badge&logo=javascript&logoColor=black)](#)
[![Licence MIT](https://img.shields.io/badge/Licence-MIT-2ea44f?style=for-the-badge)](syndicpro/LICENSE)

<br />

[![Démo en ligne](https://img.shields.io/badge/%F0%9F%8C%90%20Voir%20la%20D%C3%A9mo%20en%20ligne-0F766E?style=for-the-badge)](https://omar.gt.tc/SyndicPro/syndic-app-php5/login.php)
[![Portfolio](https://img.shields.io/badge/%F0%9F%92%BC%20Portfolio%20Omar%20El%20Bakkali-111827?style=for-the-badge)](https://omarbk-portfolio.vercel.app)

<br />

<img src="syndicpro/docs/screenshots/02-tableau-de-bord-syndic.jpg" alt="SyndicPro — Tableau de bord du syndic" width="100%" />

</div>

---

## 📌 Présentation

**SyndicPro** est une application web métier développée en **PHP / MySQL** destinée à digitaliser et simplifier la gestion quotidienne des résidences en copropriété. Elle centralise la comptabilité, le recouvrement des charges, la maintenance et la communication entre le syndic et les résidents au sein d'une interface claire, moderne et sécurisée.

L'application repose sur un **cloisonnement strict par rôles** autour de trois espaces dédiés :
- 🛡️ **Espace Administrateur** — Supervision globale de la plateforme, des résidences, des syndics, des sauvegardes et de l'audit de sécurité.
- 🏢 **Espace Syndic** — Gestion opérationnelle et comptable des immeubles, copropriétaires, cotisations, dépenses, impayés et assemblées générales.
- 🏠 **Espace Copropriétaire** — Consultation de la situation financière, déclaration des paiements avec justificatifs, téléchargement des reçus et suivi des réclamations.

---

## 📸 Aperçu en images

| 🔐 Authentification sécurisée | 📊 Tableau de bord Syndic |
| :---: | :---: |
| ![Connexion](syndicpro/docs/screenshots/01-connexion.jpg) | ![Tableau de bord du syndic](syndicpro/docs/screenshots/02-tableau-de-bord-syndic.jpg) |
| *Portail de connexion unifié avec redirection selon le rôle* | *Indicateurs clés, trésorerie sur 6 mois et taux de recouvrement* |

| 💳 Cotisations & Paiements | 📈 Bilan Financier Annuel |
| :---: | :---: |
| ![Cotisations & paiements](syndicpro/docs/screenshots/03-cotisations.jpg) | ![Bilan financier](syndicpro/docs/screenshots/04-bilan-financier.jpg) |
| *Génération mensuelle des appels de fonds et encaissements* | *Synthèse comptable par résidence avec export CSV et impression PDF* |

| 🛠️ Réclamations & Maintenance | 🏠 Espace Copropriétaire |
| :---: | :---: |
| ![Réclamations & maintenance](syndicpro/docs/screenshots/05-reclamations.jpg) | ![Espace copropriétaire](syndicpro/docs/screenshots/06-espace-coproprietaire.jpg) |
| *Suivi des incidents signalés, priorisation et réponses aux résidents* | *Vue dédiée au résident : appartement, solde, reçus, AG et annonces* |

---

## ✨ Fonctionnalités détaillées

### 🏢 Espace Syndic (`syndicpro/syndic/`)
- **Tableau de bord analytique** : KPIs en temps réel (résidences, lots, copropriétaires, encaissements du mois, impayés, graphique de trésorerie sur 6 mois).
- **Parc immobilier & résidents** : Gestion complète des appartements (étage, superficie, quote-part/cotisation) et des fiches copropriétaires.
- **Appels de cotisations & encaissements** : Génération mensuelle automatisée, enregistrement des règlements (espèces, virement, chèque) et édition de reçus.
- **Validation des paiements en ligne** : Vérification et validation des déclarations de paiement soumises par les copropriétaires avec pièces justificatives.
- **Gestion des impayés & relances** : Détection automatique des retards et génération de lettres de relance prêtes à imprimer.
- **Dépenses & bilan financier** : Suivi des charges et factures fournisseurs, calcul automatique du solde de trésorerie, export **CSV** et rapport imprimable **PDF**.
- **Vie de la copropriété** : Planification des assemblées générales (ordre du jour, procès-verbaux), diffusion d'annonces et traitement des réclamations.

### 🏠 Espace Copropriétaire (`syndicpro/proprietaire/`)
- **Fiche appartement & situation financière** : Historique complet des cotisations appelées, montants réglés et reste à payer.
- **Déclaration de paiement & reçus** : Envoi d'une preuve de virement/paiement en ligne et téléchargement des reçus officiels validés.
- **Communication & maintenance** : Dépôt de réclamations avec suivi d'avancement (`Nouvelle`, `En cours`, `Résolue`), consultation des annonces et des convocations d'AG.

### 🛡️ Espace Administrateur (`syndicpro/admin/`)
- **Administration multi-résidences** : Création et affectation des syndics, gestion des comptes utilisateurs et paramétrage global.
- **Journal d'audit & sauvegardes** : Traçabilité des actions sensibles (`journal.php`), sauvegarde de la base SQL (`sauvegarde.php`) et diagnostic de configuration.

---

## 🔐 Architecture de sécurité

- **Authentification robuste** : Hachage sécurisé des mots de passe, politique de complexité et vérification du mot de passe actuel pour toute action critique.
- **Protection applicative** : Jetons **CSRF** sur tous les formulaires, requêtes SQL **préparées** (anti-injection SQL) et échappement systématique des sorties (**XSS**).
- **Anti brute-force & sessions** : Verrouillage temporaire après 5 tentatives échouées, expiration d'inactivité et revalidation des droits à chaque requête.
- **Cloisonnement des données** : Isolation stricte entre les portefeuilles de résidences gérés par différents syndics et contrôle d'accès sur le téléchargement des justificatifs (`telecharger.php`).
- **Récupération de compte** : Réinitialisation de mot de passe par jeton unique temporaire (validité d'une heure).
- **Durcissement serveur** : Protection `.htaccess`, en-têtes HTTP de sécurité et journalisation interne des erreurs (`logs/`) sans exposition publique.

---

## 🚀 Installation en local (XAMPP / WAMP / Laragon)

### 1. Cloner le dépôt
```bash
git clone https://github.com/omarbakkali/SyndicPro.git
```

### 2. Déployer dans le serveur web
Copiez le dossier `syndicpro/` dans le répertoire web de votre serveur local (`htdocs/` sur XAMPP ou `www/` sur WAMP).

### 3. Configurer la base de données
1. Ouvrez **phpMyAdmin** (`http://localhost/phpmyadmin`).
2. Importez le fichier tout-en-un [`syndicpro/sql/schema.sql`](syndicpro/sql/schema.sql) (crée la base, les tables et insère un jeu de données de démonstration).
3. *(Optionnel)* Adaptez la configuration via `syndicpro/config/config.local.php` (à partir de `config.local.php.example`) ou via les variables d'environnement `SYNDIC_DB_HOST`, `SYNDIC_DB_NAME`, `SYNDIC_DB_USER`, `SYNDIC_DB_PASS`.

### 4. Accéder à l'application & comptes de démonstration
Ouvrez `http://localhost/syndicpro/` dans votre navigateur.

| Rôle | Identifiant (E-mail) | Mot de passe |
| :--- | :--- | :--- |
| **Administrateur** | `admin@syndic.ma` | `password123` |
| **Syndic** | `ahmed.syndic@syndic.ma` | `password123` |
| **Copropriétaire** | `karim.b@mail.com` | `password123` |

> ⚠️ **Mise en production** : N'utilisez jamais les données de démonstration en production. Suivez le guide [`syndicpro/GUIDE_HEBERGEMENT.md`](syndicpro/GUIDE_HEBERGEMENT.md) et utilisez l'assistant [`install.php`](syndicpro/install.php) qui déploie `sql/structure.sql` et crée votre compte administrateur sécurisé.

---

## 📂 Structure du projet

```text
SyndicPro/
└── syndicpro/
    ├── admin/               # Espace Administrateur (dashboard, syndics, utilisateurs, journal, sauvegarde)
    ├── syndic/              # Espace Syndic (appartements, cotisations, impayés, dépenses, bilan, AG, réclamations)
    ├── proprietaire/        # Espace Copropriétaire (situation, paiement, reçus, réclamations, annonces, AG)
    ├── includes/            # Authentification, contrôle des rôles, fonctions métier, migrations et gabarits
    ├── config/              # Connexion MySQL et configuration d'environnement
    ├── assets/              # Feuilles de style CSS, scripts JS et icônes
    ├── sql/                 # Scripts SQL (structure.sql, demo_data.sql, schema.sql)
    ├── docs/screenshots/    # Captures d'écran officielles de l'application
    ├── install.php          # Assistant d'installation pour la mise en production
    └── GUIDE_HEBERGEMENT.md # Documentation complète de déploiement
```

---

## 🌐 Découvrir mes autres projets & repositories

Retrouvez l'ensemble de mes réalisations web et logicielles sur mon portfolio et mon profil GitHub :

| Aperçu | Projet & Repository | Technologies | Liens |
| :---: | :--- | :--- | :---: |
| <img src="https://raw.githubusercontent.com/omarbakkali/Omarbk-portfolio/main/portfolio_omar_pro_v22/assets/og-image.jpg" width="180" alt="Portfolio Omar El Bakkali" /> | **[Omarbk-portfolio](https://github.com/omarbakkali/Omarbk-portfolio)**<br/>Portfolio interactif trilingue (FR/EN/AR) avec études de cas détaillées, galeries et CV. | `HTML5` `CSS3` `JS` `i18n/RTL` | [🌐 Site](https://omarbk-portfolio.vercel.app) · [💻 Repo](https://github.com/omarbakkali/Omarbk-portfolio) |
| <img src="https://raw.githubusercontent.com/omarbakkali/Omarbk-portfolio/main/portfolio_omar_pro_v22/assets/project-previews/morea-preview.jpg" width="180" alt="MOREA Concierge" /> | **MOREA — Conciergerie & Réservation**<br/>Plateforme vitrine et réservation pour conciergerie premium au nord du Maroc (4 langues). | `HTML5` `CSS3` `JS` `i18n/RTL` | [🌐 Site](https://moreaconcierge.com/) · [📖 Étude](https://omarbk-portfolio.vercel.app/project-morea.html) |
| <img src="https://raw.githubusercontent.com/omarbakkali/Omarbk-portfolio/main/portfolio_omar_pro_v22/assets/projects/daranfa/1.jpg" width="180" alt="Dar Anfa Palace" /> | **[Dar-Anfa-Palace](https://github.com/omarbakkali/Dar-Anfa-Palace)**<br/>Site d'hôtel de luxe à Casablanca : suites, gastronomie, spa et réservation directe. | `HTML5` `CSS3` `JS` `JSON` | [🌐 Site](https://dar-anfa-palace.vercel.app/) · [💻 Repo](https://github.com/omarbakkali/Dar-Anfa-Palace) |
| <img src="https://raw.githubusercontent.com/omarbakkali/Omarbk-portfolio/main/portfolio_omar_pro_v22/assets/projects/zonedejeux/1.jpg" width="180" alt="Zone de Jeux" /> | **[zone-des-jeux](https://github.com/omarbakkali/zone-des-jeux)**<br/>Boutique gaming en ligne avec animations GSAP/Lenis, panier, codes promo et API serverless. | `JS` `GSAP` `Node.js` `Redis` | [🌐 Site](https://zone-de-jeux.vercel.app) · [💻 Repo](https://github.com/omarbakkali/zone-des-jeux) |
| <img src="https://raw.githubusercontent.com/omarbakkali/TECHSOL/main/techsol-reservation/docs/screenshots/06-tableau-de-bord-admin.jpg" width="180" alt="TECHSOL" /> | **[TECHSOL](https://github.com/omarbakkali/TECHSOL)**<br/>Portail web de réservation d'espaces professionnels avec calendrier, reçus PDF et admin. | `PHP` `MySQL` `CSS3` `JS` | [🌐 Démo](https://omar.gt.tc/techsol_portail_reservation_v3/) · [💻 Repo](https://github.com/omarbakkali/TECHSOL) |
| <img src="https://raw.githubusercontent.com/omarbakkali/Omarbk-portfolio/main/portfolio_omar_pro_v22/assets/project-previews/nettocar/1.jpg" width="180" alt="NETTOCAR" /> | **[NETTOCAR](https://github.com/omarbakkali/NETTOCAR)**<br/>Application desktop Windows de gestion de centres de lavage auto, stocks et statistiques. | `VB.NET` `WinForms` `Access` | [💻 Repo](https://github.com/omarbakkali/NETTOCAR) · [📖 Étude](https://omarbk-portfolio.vercel.app/project-nettocar.html) |

---

## 👤 Auteur

**Omar El Bakkali** — *Développeur Web & Logiciel Full-Stack*
- 🌐 **Portfolio** : [omarbk-portfolio.vercel.app](https://omarbk-portfolio.vercel.app)
- 🐙 **GitHub** : [@omarbakkali](https://github.com/omarbakkali)
- 💼 **LinkedIn** : [linkedin.com/in/omar-bakkali](https://www.linkedin.com/in/omar-bakkali/)
- ✉️ **E-mail** : [bakkaliomar26@gmail.com](mailto:bakkaliomar26@gmail.com)

---

## 📄 Licence

Ce projet est distribué sous licence **MIT** — consultez le fichier [`LICENSE`](syndicpro/LICENSE) pour plus de détails.
