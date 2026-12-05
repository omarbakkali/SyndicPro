# SyndicPro — Gestion de copropriété

Application web de gestion de copropriété avec trois espaces : **administrateur**, **syndic** et **copropriétaire**. Cotisations, impayés, dépenses, bilan financier, assemblées générales, annonces et réclamations.

![PHP](https://img.shields.io/badge/PHP-5.x%20→%208.x-777BB4) ![MySQL](https://img.shields.io/badge/MySQL-MariaDB-4479A1) ![HTML5](https://img.shields.io/badge/HTML5-CSS3%20·%20JS-E34F26) ![licence](https://img.shields.io/badge/licence-MIT-green)

> **English summary** — PHP/MySQL property-management web app (syndic, owners, admin): monthly dues, unpaid follow-up, expenses, annual balance sheet, meetings, announcements and claims. Role-based access, CSRF protection, prepared statements.

🔗 **Démo en ligne** : https://omar.gt.tc/SyndicPro/syndic-app-php5/login.php

## Aperçu

| Connexion | Tableau de bord du syndic |
|---|---|
| ![Connexion](docs/screenshots/01-connexion.jpg) | ![Tableau de bord du syndic](docs/screenshots/02-tableau-de-bord-syndic.jpg) |

| Cotisations & paiements | Bilan financier |
|---|---|
| ![Cotisations & paiements](docs/screenshots/03-cotisations.jpg) | ![Bilan financier](docs/screenshots/04-bilan-financier.jpg) |

| Réclamations & maintenance | Espace copropriétaire |
|---|---|
| ![Réclamations & maintenance](docs/screenshots/05-reclamations.jpg) | ![Espace copropriétaire](docs/screenshots/06-espace-coproprietaire.jpg) |

## Fonctionnalités

**Syndic** : copropriétaires et appartements, appels de cotisation mensuels, encaissements et reçus, validation des paiements déclarés en ligne, suivi des impayés avec lettre de relance, dépenses et factures, bilan financier annuel (export CSV / impression), assemblées générales et procès-verbaux, annonces, réclamations.
**Copropriétaire** : situation financière, déclaration de paiement avec justificatif, téléchargement des reçus, annonces, réclamations, assemblées générales.
**Administrateur** : comptes utilisateurs, résidences et syndics, journal d'activité, sauvegarde de la base, diagnostic de sécurité.

## Sécurité

- Mots de passe hachés, politique de robustesse, mot de passe actuel exigé pour toute modification sensible
- Protection CSRF, requêtes préparées, échappement systématique des sorties
- Blocage temporaire après 5 échecs de connexion, expiration de session, comptes revalidés à chaque requête
- Cloisonnement strict entre syndics, pièces jointes servies uniquement après contrôle des droits
- En-têtes HTTP de sécurité, HTTPS forçable, erreurs techniques jamais affichées aux visiteurs (journal `logs/erreurs.log`)
- « Mot de passe oublié » par e-mail (jeton à usage unique, 1 heure)

## Installation locale (XAMPP / WAMP)

1. Copier le dossier dans `htdocs` (ou `www`).
2. Importer `sql/schema.sql` dans phpMyAdmin (base + tables + données de démonstration).
3. Ouvrir `http://localhost/syndic-app-php5/`.
4. Comptes de **démonstration** (mot de passe `password123`) : `admin@syndic.ma`, `ahmed.syndic@syndic.ma`, `karim.b@mail.com`.
5. Optionnel — erreurs détaillées en local : copier `config/config.local.php.example` en `config/config.local.php` et définir `APP_ENV` à `dev`.

Variables d'environnement possibles (voir `.env.example`) : `SYNDIC_DB_HOST`, `SYNDIC_DB_NAME`, `SYNDIC_DB_USER`, `SYNDIC_DB_PASS`, `SYNDIC_ENV`.

> ⚠️ Les comptes et données de démonstration ne doivent **jamais** être utilisés en production. Pour une mise en ligne, suivre [`GUIDE_HEBERGEMENT.md`](GUIDE_HEBERGEMENT.md) : l'assistant `install.php` configure la base et crée le compte administrateur.

## Base de données

| Fichier | Usage |
|---|---|
| `sql/structure.sql` | Structure seule (utilisée par `install.php`) |
| `sql/demo_data.sql` | Données de démonstration |
| `sql/schema.sql` | Tout-en-un pour XAMPP (base + structure + démo) |

## Structure

```
admin/  syndic/  proprietaire/   pages par espace
includes/                        authentification, fonctions, gabarits
config/                          réglages
assets/                          styles, scripts, images
sql/                             base de données
uploads/  logs/                  pièces jointes et journaux (accès direct interdit)
```

## Auteur

**Omar El Bakkali** — Développeur Full-Stack junior, étudiant en cycle ingénieur (ISGI Tétouan).
[GitHub](https://github.com/omarbakkali) · [LinkedIn](https://www.linkedin.com/in/omar-bakkali/) · bakkaliomar26@gmail.com

## Licence

Distribué sous licence MIT — voir [`LICENSE`](LICENSE).
