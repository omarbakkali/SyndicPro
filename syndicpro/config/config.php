<?php
/**
 * Configuration générale de l'application.
 * --------------------------------------------------------------------------
 * NE MODIFIEZ PAS ce fichier : copiez config/config.local.php.example vers
 * config/config.local.php et mettez-y vos réglages (base de données, e-mail...).
 * Les valeurs ci-dessous ne sont que des valeurs par défaut.
 */
if (defined('APP_CONFIG_CHARGEE')) {
    return;
}
define('APP_CONFIG_CHARGEE', true);

if (file_exists(dirname(__FILE__) . '/config.local.php')) {
    require dirname(__FILE__) . '/config.local.php';
}

function configParDefaut($nom, $valeur)
{
    if (!defined($nom)) {
        define($nom, $valeur);
    }
}

function valeurEnv($nom, $defaut)
{
    $v = getenv($nom);
    return ($v !== false && $v !== '') ? $v : $defaut;
}

configParDefaut('APP_NAME', 'SyndicPro');
configParDefaut('APP_VERSION', '1.0');
// 'production' (par défaut, aucune erreur technique affichée) ou 'dev' (erreurs détaillées)
configParDefaut('APP_ENV', valeurEnv('SYNDIC_ENV', 'production'));
// URL publique du site SANS slash final, ex. https://syndic.mondomaine.ma (vide = détection automatique)
configParDefaut('APP_URL', '');
// Adresse d'expédition des e-mails (réinitialisation de mot de passe...)
configParDefaut('MAIL_FROM', '');
// Déconnexion automatique après X minutes d'inactivité
configParDefaut('SESSION_DUREE_MIN', 120);
// Redirection automatique vers HTTPS (à activer dès que le certificat SSL est en place)
configParDefaut('FORCER_HTTPS', false);

configParDefaut('DB_HOST', valeurEnv('SYNDIC_DB_HOST', 'localhost'));
configParDefaut('DB_NAME', valeurEnv('SYNDIC_DB_NAME', 'gestion_syndic'));
configParDefaut('DB_USER', valeurEnv('SYNDIC_DB_USER', 'root'));
configParDefaut('DB_PASS', valeurEnv('SYNDIC_DB_PASS', ''));

/* ---------------------------------------------------------------
 * Gestion des erreurs : jamais de détail technique en production
 * --------------------------------------------------------------- */
error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
@ini_set('display_errors', APP_ENV === 'dev' ? '1' : '0');
@ini_set('log_errors', '1');
$dossierLogs = dirname(__FILE__) . '/../logs';
if (is_dir($dossierLogs) && is_writable($dossierLogs)) {
    @ini_set('error_log', $dossierLogs . '/erreurs.log');
}

function ecrireLog($message)
{
    $dossier = dirname(__FILE__) . '/../logs';
    if (is_dir($dossier) && is_writable($dossier)) {
        @file_put_contents($dossier . '/erreurs.log', '[' . date('Y-m-d H:i:s') . '] ' . $message . "\n", FILE_APPEND);
    } else {
        error_log($message);
    }
}

/** Affiche une page d'erreur propre (autonome : n'utilise ni session ni base de données). */
function afficherPageErreur($code, $titre, $message, $detail = '')
{
    if (!headers_sent()) {
        header('HTTP/1.1 ' . (int) $code . ' ' . ($code == 404 ? 'Not Found' : ($code == 403 ? 'Forbidden' : 'Internal Server Error')));
        header('Content-Type: text/html; charset=UTF-8');
    }
    $nom = htmlspecialchars(APP_NAME, ENT_QUOTES, 'UTF-8');
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<meta name="robots" content="noindex"><title>' . (int) $code . ' — ' . $nom . '</title>'
       . '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:linear-gradient(135deg,#10243b,#2457a6);font-family:"Segoe UI",Roboto,Arial,sans-serif;color:#1f2937}'
       . '.c{background:#fff;border-radius:18px;padding:44px 40px;max-width:480px;width:calc(100% - 40px);box-shadow:0 24px 60px rgba(0,0,0,.28);text-align:center}'
       . '.k{font-size:4rem;font-weight:800;letter-spacing:-.04em;color:#2457a6;line-height:1}h1{font-size:1.3rem;margin:14px 0 8px;color:#10243b}p{color:#5b6b7e;line-height:1.6;margin:0 0 22px}'
       . 'a{display:inline-block;background:#2457a6;color:#fff;text-decoration:none;padding:11px 24px;border-radius:10px;font-weight:600}'
       . 'pre{text-align:left;background:#f3f6fa;border-radius:8px;padding:10px;font-size:.75rem;overflow:auto;color:#b91c1c}</style></head><body><div class="c">'
       . '<div class="k">' . (int) $code . '</div><h1>' . htmlspecialchars($titre, ENT_QUOTES, 'UTF-8') . '</h1><p>' . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . '</p>'
       . '<a href="' . htmlspecialchars(urlRacineApp(), ENT_QUOTES, 'UTF-8') . 'login.php">Retour à l’accueil</a>'
       . ($detail !== '' && APP_ENV === 'dev' ? '<pre>' . htmlspecialchars($detail, ENT_QUOTES, 'UTF-8') . '</pre>' : '')
       . '</div></body></html>';
}

/** Chemin web de la racine de l'application (avec slash final), ex. "/" ou "/syndic/". */
function urlRacineApp()
{
    $script = str_replace('\\', '/', isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/');
    $dir = dirname($script);
    $dir = rtrim($dir, '/');
    foreach (array('/admin', '/syndic', '/proprietaire') as $sous) {
        if (substr($dir, -strlen($sous)) === $sous) {
            $dir = substr($dir, 0, -strlen($sous));
            break;
        }
    }
    return $dir . '/';
}

function gestionnaireException($e)
{
    ecrireLog(get_class($e) . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    afficherPageErreur(500, 'Une erreur est survenue',
        'Le service rencontre un problème temporaire. Réessayez dans quelques instants ; si le problème persiste, contactez l’administrateur.',
        $e->getMessage() . "\n" . $e->getFile() . ':' . $e->getLine());
    exit;
}

function gestionnaireArret()
{
    $err = error_get_last();
    if ($err && in_array($err['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR))) {
        ecrireLog('FATAL: ' . $err['message'] . ' in ' . $err['file'] . ':' . $err['line']);
        if (APP_ENV !== 'dev' && !headers_sent()) {
            afficherPageErreur(500, 'Une erreur est survenue', 'Le service rencontre un problème temporaire. Réessayez dans quelques instants.');
        }
    }
}

set_exception_handler('gestionnaireException');
register_shutdown_function('gestionnaireArret');
