# Guide de mise en ligne — SyndicPro

Ce guide vous mène de zéro à un site en ligne, sécurisé. Durée : ~20 minutes.

## 0. Pour partager un lien
Une fois le site installé sur un hébergeur, son adresse (ex. `https://syndic.votre-domaine.ma`) est le lien à partager. Il faut donc :
- un **nom de domaine** (ou le sous-domaine gratuit fourni par l'hébergeur) ;
- un hébergement **PHP + MySQL**. Les offres gratuites existent mais sont limitées (publicité, envoi d'e-mails souvent bloqué, arrêts fréquents) : elles conviennent pour une **démonstration**, pas pour de vraies données de copropriétaires. Pour un usage réel, prenez une offre mutualisée payante (quelques euros par mois) avec certificat SSL inclus.

## 1. Choisir l'hébergement
Il vous faut un hébergement **PHP + MySQL** (cPanel, Hostinger, OVH, o2switch, Ayaz, Marocwebhost, etc.) :
- PHP **5.6 ou plus récent** (PHP 8.x recommandé), extension **mysqli** (activée par défaut)
- MySQL 5.5+ ou MariaDB
- Un **certificat SSL (HTTPS)** : gratuit chez presque tous les hébergeurs (« Let's Encrypt » / « AutoSSL »)

## 2. Créer la base de données (cPanel → « Bases de données MySQL »)
1. Créez une base, par exemple `monsite_syndic`.
2. Créez un utilisateur MySQL avec un **mot de passe solide**.
3. **Ajoutez l'utilisateur à la base** avec « Tous les privilèges ».
4. Notez : nom de la base, utilisateur, mot de passe (ils vous seront demandés à l'étape 4).

## 3. Envoyer les fichiers
1. Décompressez l'archive sur votre PC.
2. Envoyez **le contenu du dossier `syndic-app-php5`** dans `public_html` (ou dans un sous-domaine/dossier, ex. `public_html/syndic`) via FTP (FileZilla) ou le « Gestionnaire de fichiers » cPanel.
3. Vérifiez que les fichiers cachés `.htaccess` ont bien été envoyés (activez « afficher les fichiers cachés »).
4. Droits d'écriture (chmod **755**) sur : `config/`, `logs/`, `uploads/justificatifs/`, `uploads/depenses/`.

## 4. Lancer l'installation
1. Ouvrez `https://votre-site.ma/install.php`.
2. **Étape 1** : saisissez les identifiants MySQL de l'étape 2, l'adresse du site et l'adresse e-mail d'expédition (ex. `no-reply@votre-site.ma`, une adresse de **votre** domaine).
3. **Étape 2** : créez votre compte administrateur (mot de passe : 8 caractères min., lettre + chiffre). Ne cochez **pas** « données de démonstration ».
4. ⚠️ **Supprimez immédiatement `install.php`** du serveur. Le tableau de bord admin affiche une alerte rouge tant qu'il est présent.

## 5. Activer le HTTPS forcé
Si vous avez lancé l'installation en `https://`, c'est déjà fait. Sinon, ouvrez `config/config.local.php` et mettez :
```php
define('FORCER_HTTPS', true);
```
(uniquement quand le certificat SSL fonctionne, sinon le site deviendrait inaccessible).

## 6. Premiers pas dans l'application
1. Connectez-vous avec votre compte admin → **Gestion Résidences** : créez vos résidences.
2. **Gestion Utilisateurs** : créez les comptes des syndics et rattachez-les aux résidences.
3. Les syndics créent ensuite les appartements, les copropriétaires, génèrent les appels de cotisation.
4. Testez « Mot de passe oublié » avec votre propre adresse : vous devez recevoir l'e-mail (vérifiez les indésirables). Si rien n'arrive, vérifiez `MAIL_FROM` et demandez à l'hébergeur si la fonction `mail()` est activée.

## 7. Check-list de sécurité avant d'ouvrir au public
- [ ] `install.php` supprimé
- [ ] Site en HTTPS (cadenas) et `FORCER_HTTPS` à `true`
- [ ] Aucun compte de démonstration (le tableau de bord admin vous prévient s'il en reste)
- [ ] `config/config.local.php` présent, `APP_ENV` = `'production'`
- [ ] `https://votre-site.ma/config/config.php` et `https://votre-site.ma/sql/structure.sql` renvoient **403 / 404** (jamais le contenu)
- [ ] Une sauvegarde téléchargée (Admin → Sauvegarde) et conservée hors du serveur
- [ ] Mots de passe admin/syndics solides et uniques

## 8. Maintenance
- **Sauvegarde** : Admin → *Sauvegarde* → télécharger le `.sql`, chaque semaine au minimum. Copiez aussi le dossier `uploads/` par FTP (pièces jointes).
- **Restauration** : phpMyAdmin → votre base → *Importer* → fichier `.sql`.
- **Journal d'activité** : Admin → *Journal d'activité* (connexions, paiements, modifications de comptes, exports).
- **Journal technique** : `logs/erreurs.log` (via FTP). En cas de page « Une erreur est survenue », la cause y est consignée.
- **Mise à jour de l'application** : sauvegardez, remplacez les fichiers **sauf** `config/config.local.php` et `uploads/`. Les évolutions de la base s'appliquent automatiquement à la première connexion.

## 9. Si vous utilisez Nginx (au lieu d'Apache)
Les fichiers `.htaccess` sont ignorés : ajoutez à la configuration du site :
```nginx
location ~ ^/(config|includes|sql|logs)/ { deny all; }
location ~ ^/uploads/ { deny all; }
location ~ \.(sql|md|lock|log|example)$ { deny all; }
```

## 10. Dépannage
| Symptôme | Cause probable |
|---|---|
| « Service momentanément indisponible » | Identifiants MySQL erronés → corrigez `config/config.local.php` |
| Page blanche / erreur 500 | Regardez `logs/erreurs.log` ; vérifiez la version de PHP |
| « Trop de tentatives échouées » | 5 erreurs de mot de passe en 15 min : patientez 15 minutes |
| Les e-mails n'arrivent pas | `MAIL_FROM` doit être une adresse de votre domaine ; vérifiez les indésirables |
| Fichiers joints introuvables | Droits d'écriture sur `uploads/…` (755) |
| Besoin de réinstaller | Supprimez `config/config.local.php` et `config/install.lock`, videz la base, relancez `install.php` |
| Voir les erreurs en détail (test local) | Dans `config.local.php` : `define('APP_ENV', 'dev');` — **jamais** en production |
