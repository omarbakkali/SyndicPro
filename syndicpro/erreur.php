<?php
/** Page d'erreur commune (utilisée par ErrorDocument si activé dans .htaccess). */
require_once dirname(__FILE__) . '/config/config.php';
$code = isset($_GET['code']) ? (int) $_GET['code'] : 404;
$textes = array(
    403 => array('Accès refusé', "Vous n'avez pas l'autorisation d'accéder à cette page."),
    404 => array('Page introuvable', "La page que vous cherchez n'existe pas ou a été déplacée."),
    500 => array('Une erreur est survenue', 'Le service rencontre un problème temporaire. Réessayez dans quelques instants.'),
);
if (!isset($textes[$code])) { $code = 404; }
afficherPageErreur($code, $textes[$code][0], $textes[$code][1]);
