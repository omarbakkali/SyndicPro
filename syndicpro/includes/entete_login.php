<?php
/** Gabarit commun des pages publiques (connexion, mot de passe oublié...). Attend $titreLogin et $sousTitre. */
$racine = '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#10243b">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo e($titreLogin); ?> | <?php echo e(APP_NAME); ?></title>
    <link rel="icon" type="image/svg+xml" href="assets/img/favicon.svg">
    <link rel="stylesheet" href="assets/css/style.css?v=<?php echo (int) @filemtime(dirname(__FILE__) . '/../assets/css/style.css'); ?>">
</head>
<body class="page-login">
    <a class="lien-evitement" href="#contenu-principal">Aller au contenu</a>
    <main class="login-shell" id="contenu-principal">
        <section class="login-presentation" aria-label="Présentation">
            <div class="login-brand"><span class="brand-mark"><?php echo icone('home'); ?></span><span><?php echo e(APP_NAME); ?></span></div>
            <div class="presentation-copy">
                <h1>Gestion de copropriété</h1>
                <p>Cotisations, charges, assemblées générales et communication avec les copropriétaires, réunies dans un seul espace.</p>
                <ul class="presentation-liste">
                    <li><?php echo icone('check'); ?> Suivi des cotisations et des impayés</li>
                    <li><?php echo icone('check'); ?> Dépenses, bilan financier et reçus</li>
                    <li><?php echo icone('check'); ?> Annonces, réclamations et assemblées</li>
                </ul>
            </div>
        </section>
        <section class="login-form-side">
            <div class="carte-login">
                <div class="login-mobile-brand"><span class="brand-mark"><?php echo icone('home'); ?></span> <?php echo e(APP_NAME); ?></div>
                <h2><?php echo e($titreLogin); ?></h2>
                <?php if (!empty($sousTitre)): ?><p class="sous-titre"><?php echo e($sousTitre); ?></p><?php endif; ?>
