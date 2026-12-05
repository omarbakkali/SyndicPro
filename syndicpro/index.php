<?php
require_once dirname(__FILE__) . '/includes/auth.php';

$utilisateur = utilisateurConnecte();

if ($utilisateur) {
    header('Location: ' . ltrim(urlEspace($utilisateur['role']), '/'));
} else {
    header('Location: login.php');
}
exit;
