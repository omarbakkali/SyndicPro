<?php
/**
 * Authentification unique par sessions PHP.
 * Compatible PHP 5.x. À inclure en premier sur chaque page protégée.
 */

require_once dirname(__FILE__) . '/../config/config.php';

if (function_exists('date_default_timezone_set')) {
    date_default_timezone_set('Africa/Casablanca');
}

$https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
      || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);

// Redirection vers HTTPS (activée par FORCER_HTTPS dans config.local.php)
if (FORCER_HTTPS && !$https && PHP_SAPI !== 'cli' && isset($_SERVER['HTTP_HOST'])) {
    header('Location: https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'], true, 301);
    exit;
}

/** En-têtes de sécurité envoyés sur chaque page. */
function envoyerEnTetesSecurite($https)
{
    if (headers_sent()) {
        return;
    }
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; "
         . "script-src 'self' 'unsafe-inline'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'; object-src 'none'");
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('X-Robots-Tag: noindex, nofollow');
    if ($https) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}
envoyerEnTetesSecurite($https);

if (session_id() == '') {
    // Cookies de session non accessibles en JavaScript, SameSite=Lax, transmis en HTTPS si disponible.
    if (function_exists('ini_set')) {
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_strict_mode', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Lax');
        ini_set('session.gc_maxlifetime', (string) (SESSION_DUREE_MIN * 60 + 600));
    }
    session_set_cookie_params(0, '/', '', $https, true);
    session_start();
}

// Expiration après inactivité
$GLOBALS['session_expiree'] = false;
if (isset($_SESSION['derniere_activite']) && (time() - $_SESSION['derniere_activite']) > SESSION_DUREE_MIN * 60) {
    if (isset($_SESSION['utilisateur'])) {
        $GLOBALS['session_expiree'] = true;
    }
    $_SESSION = array();
}
$_SESSION['derniere_activite'] = time();

require_once dirname(__FILE__) . '/../config/db.php';

function utilisateurConnecte()
{
    return isset($_SESSION['utilisateur']) ? $_SESSION['utilisateur'] : null;
}

function urlEspace($role)
{
    switch ($role) {
        case 'ADMIN':        return '/admin/dashboard.php';
        case 'SYNDIC':       return '/syndic/dashboard.php';
        case 'PROPRIETAIRE': return '/proprietaire/dashboard.php';
        default:             return '/login.php';
    }
}

/**
 * Préfixe relatif ("../" ou "") pour revenir à la racine du site
 * depuis les sous-dossiers admin/, syndic/, proprietaire/.
 */
function cheminRelatifVersRacine()
{
    $script = str_replace('\\', '/', isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '');
    $dossier = trim(dirname($script), '/');
    $segments = ($dossier === '') ? array() : explode('/', $dossier);
    $dernier = end($segments);
    if (in_array($dernier, array('admin', 'syndic', 'proprietaire'))) {
        return '../';
    }
    return '';
}

/**
 * Bloque la page si non connecté ou si le rôle n'est pas autorisé.
 * Retourne le tableau de l'utilisateur connecté.
 */
function exigerRole($rolesAutorises)
{
    $utilisateur = utilisateurConnecte();

    if (!$utilisateur) {
        header('Location: ' . cheminRelatifVersRacine() . 'login.php' . (!empty($GLOBALS['session_expiree']) ? '?expire=1' : ''));
        exit;
    }

    // Revalidation à chaque requête : compte supprimé, désactivé ou rôle modifié => effet immédiat.
    $pdo = getPDO();
    $st = $pdo->prepare('SELECT id, nom, prenom, email, role, actif FROM utilisateurs WHERE id = :id LIMIT 1');
    $st->execute(array('id' => (int) $utilisateur['id']));
    $frais = $st->fetch();
    if (!$frais || (int) $frais['actif'] !== 1) {
        deconnecter();
        header('Location: ' . cheminRelatifVersRacine() . 'login.php?inactif=1');
        exit;
    }
    $_SESSION['utilisateur'] = array(
        'id' => (int) $frais['id'], 'nom' => $frais['nom'], 'prenom' => $frais['prenom'],
        'email' => $frais['email'], 'role' => $frais['role'], 'actif' => (int) $frais['actif'],
    );
    $utilisateur = $_SESSION['utilisateur'];

    if (!in_array($utilisateur['role'], $rolesAutorises)) {
        header('Location: ' . cheminRelatifVersRacine() . ltrim(urlEspace($utilisateur['role']), '/'));
        exit;
    }

    return $utilisateur;
}

function tenterConnexion($email, $motDePasse)
{
    $pdo = getPDO();
    $stmt = $pdo->prepare(
        'SELECT id, nom, prenom, email, mot_de_passe, role, actif
         FROM utilisateurs WHERE email = :email LIMIT 1'
    );
    $stmt->execute(array('email' => $email));
    $utilisateur = $stmt->fetch();

    if (!$utilisateur) {
        return null;
    }
    if (!verifierMotDePasse($motDePasse, $utilisateur['mot_de_passe'])) {
        return null;
    }
    if ((int) $utilisateur['actif'] !== 1) {
        return null;
    }

    unset($utilisateur['mot_de_passe']);

    session_regenerate_id(true);
    $_SESSION['utilisateur'] = $utilisateur;

    return $utilisateur;
}

function deconnecter()
{
    $_SESSION = array();
    if (isset($_COOKIE[session_name()])) {
        setcookie(session_name(), '', time() - 42000, '/');
    }
    session_destroy();
}

/* ---------------------------------------------------------------
 * Protection CSRF
 * --------------------------------------------------------------- */
function jetonCSRF()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = jetonAleatoire(16);
    }
    return $_SESSION['csrf_token'];
}

function verifierCSRF($jeton)
{
    return !empty($jeton) && !empty($_SESSION['csrf_token'])
        && comparerChaines($_SESSION['csrf_token'], $jeton);
}

/* ---------------------------------------------------------------
 * Protection contre les attaques par force brute
 * 5 échecs sur 15 minutes pour un même e-mail OU une même IP => blocage temporaire.
 * Si la table n'existe pas encore, la protection est simplement inactive.
 * --------------------------------------------------------------- */
define('CONNEXION_MAX_ECHECS', 5);
define('CONNEXION_FENETRE_MIN', 15);

function nombreEchecsRecents($email)
{
    try {
        $pdo = getPDO();
        $depuis = date('Y-m-d H:i:s', time() - CONNEXION_FENETRE_MIN * 60);
        $st = $pdo->prepare(
            "SELECT COUNT(*) FROM tentatives_connexion
             WHERE date_tentative >= :depuis AND (email = :email OR adresse_ip = :ip)"
        );
        $st->execute(array('depuis' => $depuis, 'email' => $email, 'ip' => adresseIp()));
        return (int) $st->fetchColumn();
    } catch (Exception $ex) {
        return 0;
    }
}

function connexionBloquee($email)
{
    return nombreEchecsRecents($email) >= CONNEXION_MAX_ECHECS;
}

function enregistrerEchecConnexion($email)
{
    try {
        $pdo = getPDO();
        $st = $pdo->prepare("INSERT INTO tentatives_connexion (email, adresse_ip) VALUES (:email, :ip)");
        $st->execute(array('email' => substr($email, 0, 150), 'ip' => adresseIp()));
        // Nettoyage des anciennes tentatives (> 1 jour)
        $pdo->query("DELETE FROM tentatives_connexion WHERE date_tentative < DATE_SUB(NOW(), INTERVAL 1 DAY)");
    } catch (Exception $ex) {
    }
}

function effacerEchecsConnexion($email)
{
    try {
        $pdo = getPDO();
        $st = $pdo->prepare("DELETE FROM tentatives_connexion WHERE email = :email");
        $st->execute(array('email' => $email));
    } catch (Exception $ex) {
    }
}
