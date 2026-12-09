# SyndicPro

Application web de gestion de copropriété développée en PHP et SQL, structurée autour de trois espaces distincts (**Admin**, **Syndic** et **Propriétaire**) avec authentification, migrations, sauvegardes et suivi financier.

## Espaces & fonctionnalités principales
- **Espace Admin** (`admin/`) : tableau de bord global, gestion des syndics et utilisateurs, paramètres, sauvegardes (`sauvegarde.php`) et journal d'activité (`journal.php`).
- **Espace Syndic** (`syndic/`) : gestion des appartements et copropriétaires, appels de cotisations, suivi des dépenses, bilan financier, impayés et relances, assemblées générales, annonces, réclamations et demandes de paiement.
- **Espace Propriétaire** (`proprietaire/`) : tableau de bord, situation financière, cotisations, paiements et reçus, assemblées, annonces, réclamations et profil.
- **Sécurité, base de données & déploiement** : gestion de session/authentification (`includes/auth.php`), réinitialisation mot de passe, scripts SQL (`sql/schema.sql`, `sql/structure.sql`, `sql/demo_data.sql`, `includes/migrations.php`), assistant d'installation (`install.php`), `.htaccess` et guide d'hébergement (`GUIDE_HEBERGEMENT.md`).

## Stack technique
- **Backend** : PHP (`syndic-app-php5`), SQL (scripts `schema.sql`, `structure.sql`, `demo_data.sql`)
- **Frontend** : HTML/PHP, CSS (`assets/css/style.css`), JavaScript (`assets/js/app.js`)
- **Serveur & hébergement** : Apache (`.htaccess`), configuration via `config/config.php` et `config/db.php`
