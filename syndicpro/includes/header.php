<?php
/**
 * Attend les variables suivantes définies par la page appelante AVANT
 * l'inclusion de ce fichier :
 *   $utilisateur    -> tableau retourné par exigerRole()
 *   $titrePage      -> titre affiché en haut du contenu et dans <title>
 *   $pageActive     -> identifiant du lien de menu à surligner
 *   $filAriane      -> (optionnel) texte du fil d'ariane
 */
$racine = cheminRelatifVersRacine();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#10243b">
    <title><?php echo  e(isset($titrePage) ? $titrePage : 'Gestion de Syndic') ; ?> — <?php echo e(APP_NAME); ?></title>
    <link rel="icon" type="image/svg+xml" href="<?php echo  $racine ; ?>assets/img/favicon.svg">
    <link rel="stylesheet" href="<?php echo  $racine ; ?>assets/css/style.css?v=<?php echo (int) @filemtime(dirname(__FILE__) . '/../assets/css/style.css'); ?>">
</head>
<body>
<a class="lien-evitement" href="#contenu-principal">Aller au contenu</a>
<header class="barre-mobile">
    <button type="button" class="burger" id="burger" aria-label="Ouvrir le menu" aria-expanded="false" aria-controls="menu-principal"><?php echo icone('menu'); ?></button>
    <span class="barre-mobile-titre"><?php echo e(APP_NAME); ?></span>
</header>
<div class="voile-menu" id="voile-menu"></div>
<div class="app-layout">
    <?php include dirname(__FILE__) . '/sidebar.php'; ?>

    <main class="contenu" id="contenu-principal">
        <div class="entete-page">
            <div>
                <h1><?php echo  e(isset($titrePage) ? $titrePage : '') ; ?></h1>
                <?php if (!empty($filAriane)): ?>
                    <div class="fil-ariane"><?php echo  e($filAriane) ; ?></div>
                <?php endif; ?>
            </div>
            <?php
                $urlsProfil = array(
                    'ADMIN' => 'admin/parametres.php',
                    'SYNDIC' => 'syndic/profil.php',
                    'PROPRIETAIRE' => 'proprietaire/profil.php',
                );
            ?>
            <div class="utilisateur-connecte">
                Connecté en tant que<br>
                <strong><?php echo  e($utilisateur['prenom'] . ' ' . $utilisateur['nom']) ; ?></strong><br>
                <a href="<?php echo  $racine . e((isset($urlsProfil[$utilisateur['role']]) ? $urlsProfil[$utilisateur['role']] : '#')) ; ?>" style="font-size:.78rem;"><?php echo icone('edit'); ?> Modifier mon profil</a>
            </div>
        </div>

        <?php foreach (recupererFlashs() as $f): ?>
            <div class="alerte alerte-<?php echo  e($f['type']) ; ?>"><?php echo  e($f['message']) ; ?></div>
        <?php endforeach; ?>
