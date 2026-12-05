<?php
/**
 * Assistant d'installation — à exécuter UNE SEULE FOIS, puis SUPPRIMER ce fichier du serveur.
 *   Étape 1 : connexion à la base de données (écrit config/config.local.php)
 *   Étape 2 : création des tables et du compte administrateur
 */
require_once dirname(__FILE__) . '/includes/auth.php';
require_once dirname(__FILE__) . '/includes/functions.php';

$verrou = dirname(__FILE__) . '/config/install.lock';
$fichierConfig = dirname(__FILE__) . '/config/config.local.php';

/** Découpe un script SQL en instructions (gère les quotes et les commentaires "--"). */
function decouperSql($sql)
{
    $stmts = array(); $cur = ''; $quote = ''; $n = strlen($sql);
    for ($i = 0; $i < $n; $i++) {
        $c = $sql[$i];
        if ($quote === '' && $c === '-' && substr($sql, $i, 2) === '--') {
            while ($i < $n && $sql[$i] !== "\n") { $i++; }
            continue;
        }
        if ($quote !== '') {
            $cur .= $c;
            if ($c === '\\') { $cur .= $sql[++$i]; }
            elseif ($c === $quote) { $quote = ''; }
            continue;
        }
        if ($c === "'" || $c === '"') { $quote = $c; $cur .= $c; continue; }
        if ($c === ';') {
            if (trim($cur) !== '') { $stmts[] = trim($cur); }
            $cur = '';
            continue;
        }
        $cur .= $c;
    }
    if (trim($cur) !== '') { $stmts[] = trim($cur); }
    return $stmts;
}

function connexionBrute($h, $n, $u, $p, $creerBase)
{
    if (!function_exists('mysqli_connect')) {
        throw new Exception("L'extension PHP mysqli est absente du serveur.");
    }
    mysqli_report(MYSQLI_REPORT_OFF);
    $l = @mysqli_connect($h, $u, $p);
    if (!$l) { throw new Exception('Connexion refusée : ' . mysqli_connect_error()); }
    if ($creerBase) { @mysqli_query($l, 'CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '', $n) . '` CHARACTER SET utf8mb4'); }
    if (!@mysqli_select_db($l, $n)) { throw new Exception("La base « {$n} » est introuvable. Créez-la d'abord dans cPanel / phpMyAdmin."); }
    return $l;
}

function exigencesServeur()
{
    $dossiers = array('config' => 'config', 'logs' => 'logs', 'uploads/justificatifs' => 'uploads/justificatifs', 'uploads/depenses' => 'uploads/depenses');
    $r = array();
    $r[] = array('PHP ≥ 5.3 (version ' . PHP_VERSION . ')', version_compare(PHP_VERSION, '5.3.0', '>='));
    $r[] = array('Extension MySQL (mysqli ou PDO)', function_exists('mysqli_connect') || class_exists('PDO'));
    $r[] = array('Extension mbstring / fonctions de chaînes', function_exists('strlen'));
    foreach ($dossiers as $nom => $chemin) {
        $abs = dirname(__FILE__) . '/' . $chemin;
        if (!is_dir($abs)) { @mkdir($abs, 0755, true); }
        $r[] = array('Dossier « ' . $nom . ' » accessible en écriture', is_dir($abs) && is_writable($abs));
    }
    return $r;
}

$erreur = '';
$etape = 1;
$termine = false;
$configEcrite = file_exists($fichierConfig);
$instruction = '';

// --- Déjà installé ? -> on verrouille
$dejaInstalle = false;
if (file_exists($verrou)) {
    $dejaInstalle = true;
} elseif ($configEcrite) {
    try {
        // la connexion configurée fonctionne-t-elle ? sinon on revient à l'étape 1
        $lienTest = connexionBrute(DB_HOST, DB_NAME, DB_USER, DB_PASS, false);
        mysqli_close($lienTest);
        $pdoTest = getPDO();
        if (tableExiste($pdoTest, 'utilisateurs')) {
            $st = $pdoTest->query('SELECT COUNT(*) FROM utilisateurs');
            if ((int) $st->fetchColumn() > 0) { $dejaInstalle = true; }
        }
    } catch (Exception $ex) {
        $configEcrite = false;
        $erreur = 'La configuration existante est inutilisable (' . $ex->getMessage() . '). Saisissez à nouveau vos paramètres.';
    }
}
if ($dejaInstalle) {
    afficherPageErreur(403, 'Installation déjà effectuée', "Pour votre sécurité, supprimez le fichier install.php de votre serveur.");
    exit;
}

if ($configEcrite) { $etape = 2; }
$ancienneConfig = array('h' => 'localhost', 'n' => '', 'u' => '', 'url' => '', 'mail' => '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifierCSRF(isset($_POST['csrf']) ? $_POST['csrf'] : null)) {
        $erreur = 'Session expirée : rechargez la page.';
    } elseif (isset($_POST['etape1'])) {
        $h = trim($_POST['db_host']); $n = trim($_POST['db_name']); $u = trim($_POST['db_user']); $p = $_POST['db_pass'];
        $url = rtrim(trim($_POST['app_url']), '/'); $mail = trim($_POST['mail_from']);
        $ancienneConfig = array('h' => $h, 'n' => $n, 'u' => $u, 'url' => $url, 'mail' => $mail);
        try {
            if ($n === '' || $u === '') { throw new Exception('Le nom de la base et l\'utilisateur sont obligatoires.'); }
            if ($mail !== '' && !emailValide($mail)) { throw new Exception("L'adresse d'expédition des e-mails est invalide."); }
            $lien = connexionBrute($h, $n, $u, $p, isset($_POST['creer_base']));
            mysqli_close($lien);
            // HTTPS forcé seulement si cette installation se fait déjà en HTTPS (sinon un SSL absent bloquerait l'accès au site)
            $enHttps = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
            $https = $url !== '' && strpos($url, 'https://') === 0 && $enHttps;
            $contenu = "<?php\n// Généré par install.php le " . date('d/m/Y H:i') . " — ne partagez jamais ce fichier.\n"
                . "define('DB_HOST', " . var_export($h, true) . ");\n"
                . "define('DB_NAME', " . var_export($n, true) . ");\n"
                . "define('DB_USER', " . var_export($u, true) . ");\n"
                . "define('DB_PASS', " . var_export($p, true) . ");\n"
                . "define('APP_NAME', 'SyndicPro');\n"
                . "define('APP_ENV', 'production');\n"
                . "define('APP_URL', " . var_export($url, true) . ");\n"
                . "define('MAIL_FROM', " . var_export($mail, true) . ");\n"
                . "define('SESSION_DUREE_MIN', 120);\n"
                . "define('FORCER_HTTPS', " . ($https ? 'true' : 'false') . ");\n";
            if (@file_put_contents($fichierConfig, $contenu) === false) {
                $instruction = $contenu;
                throw new Exception("Impossible d'écrire config/config.local.php (droits insuffisants). Créez ce fichier vous-même avec le contenu affiché ci-dessous, puis rechargez la page.");
            }
            @chmod($fichierConfig, 0640);
            header('Location: install.php');
            exit;
        } catch (Exception $ex) {
            $erreur = $ex->getMessage();
        }
    } elseif (isset($_POST['etape2'])) {
        $etape = 2;
        $prenom = trim($_POST['prenom']); $nom = trim($_POST['nom']); $email = strtolower(trim($_POST['email']));
        $mdp = $_POST['mot_de_passe']; $conf = $_POST['mot_de_passe_confirm'];
        if ($prenom === '' || $nom === '') { $erreur = 'Nom et prénom obligatoires.'; }
        elseif (!emailValide($email)) { $erreur = 'Adresse e-mail invalide.'; }
        elseif (($e2 = erreurMotDePasse($mdp)) !== '') { $erreur = $e2; }
        elseif ($mdp !== $conf) { $erreur = 'Les deux mots de passe ne correspondent pas.'; }
        else {
            try {
                $pdo = getPDO();
                $script = file_get_contents(dirname(__FILE__) . '/sql/structure.sql');
                $utf8mb4 = true;
                try { $pdo->query('SELECT 1'); $pdo->run("SET NAMES utf8mb4"); } catch (Exception $ex) { $utf8mb4 = false; }
                if (!$utf8mb4) { $script = str_replace('utf8mb4', 'utf8', $script); }
                foreach (decouperSql($script) as $instr) { $pdo->run($instr); }
                if (!empty($_POST['donnees_demo'])) {
                    $demo = file_get_contents(dirname(__FILE__) . '/sql/demo_data.sql');
                    foreach (decouperSql($demo) as $instr) { $pdo->run($instr); }
                }
                $st = $pdo->prepare("SELECT id FROM utilisateurs WHERE email = :e");
                $st->execute(array('e' => $email));
                if ($st->fetch()) { throw new Exception('Un compte existe déjà avec cet e-mail.'); }
                $st = $pdo->prepare("INSERT INTO utilisateurs (nom, prenom, email, mot_de_passe, role, actif) VALUES (:n, :p, :e, :m, 'ADMIN', 1)");
                $st->execute(array('n' => $nom, 'p' => $prenom, 'e' => $email, 'm' => hasherMotDePasse($mdp)));
                @file_put_contents($verrou, 'Installé le ' . date('d/m/Y H:i') . "\n");
                $termine = true;
            } catch (Exception $ex) {
                ecrireLog('install.php : ' . $ex->getMessage());
                $erreur = "L'installation a échoué : " . $ex->getMessage();
            }
        }
    }
}
$jeton = jetonCSRF();
$exigences = exigencesServeur();
$toutOk = true;
foreach ($exigences as $x) { if (!$x[1]) { $toutOk = false; } }
$titreLogin = $termine ? 'Installation terminée' : 'Installation de ' . APP_NAME;
$sousTitre = $termine ? '' : ($etape === 1 ? 'Étape 1 sur 2 — connexion à la base de données' : 'Étape 2 sur 2 — création du compte administrateur');
require dirname(__FILE__) . '/includes/entete_login.php';
?>
                <?php if ($erreur): ?><div class="alerte alerte-danger" role="alert"><?php echo e($erreur); ?></div><?php endif; ?>
                <?php if ($instruction): ?><pre class="bloc-code"><?php echo e($instruction); ?></pre><?php endif; ?>

                <?php if ($termine): ?>
                    <div class="alerte alerte-success">Votre application est prête. Le compte administrateur a été créé.</div>
                    <div class="alerte alerte-warning"><strong>Dernière étape importante :</strong> supprimez maintenant le fichier <code>install.php</code> de votre serveur (FTP ou gestionnaire de fichiers cPanel).</div>
                    <p><a class="btn-login" style="text-decoration:none;" href="login.php"><span>Aller à la connexion</span><span aria-hidden="true">→</span></a></p>
                <?php else: ?>
                    <ul class="liste-exigences">
                        <?php foreach ($exigences as $x): ?>
                            <li class="<?php echo $x[1] ? 'ok' : 'ko'; ?>"><?php echo icone($x[1] ? 'check' : 'x'); ?> <?php echo e($x[0]); ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if (!$toutOk): ?><div class="alerte alerte-warning">Corrigez les points en rouge ci-dessus (droits d'écriture : chmod 755), puis rechargez la page.</div><?php endif; ?>

                    <?php if ($etape === 1): ?>
                    <form method="post" action="install.php">
                        <input type="hidden" name="csrf" value="<?php echo e($jeton); ?>"><input type="hidden" name="etape1" value="1">
                        <div class="form-groupe login-field"><label>Serveur MySQL</label><input class="form-control" name="db_host" required value="<?php echo e($ancienneConfig['h']); ?>"></div>
                        <div class="form-groupe login-field"><label>Nom de la base</label><input class="form-control" name="db_name" required value="<?php echo e($ancienneConfig['n']); ?>" placeholder="ex. monsite_syndic"></div>
                        <div class="form-groupe login-field"><label>Utilisateur MySQL</label><input class="form-control" name="db_user" required value="<?php echo e($ancienneConfig['u']); ?>" autocomplete="off"></div>
                        <div class="form-groupe login-field"><label>Mot de passe MySQL</label><input class="form-control" type="password" name="db_pass" autocomplete="off"></div>
                        <div class="form-groupe login-field"><label>Adresse du site <small class="muted">(ex. https://syndic.mondomaine.ma — le HTTPS est forcé automatiquement si vous installez en https://)</small></label><input class="form-control" name="app_url" value="<?php echo e($ancienneConfig['url']); ?>" placeholder="https://..."></div>
                        <div class="form-groupe login-field"><label>E-mail d'expédition <small class="muted">(adresse de VOTRE domaine, pour « mot de passe oublié »)</small></label><input class="form-control" type="email" name="mail_from" value="<?php echo e($ancienneConfig['mail']); ?>" placeholder="no-reply@mondomaine.ma"></div>
                        <label class="checkline"><input type="checkbox" name="creer_base" value="1"> Créer la base si elle n'existe pas (PC local / XAMPP)</label>
                        <button type="submit" class="btn-login" <?php echo $toutOk ? '' : 'disabled'; ?>><span>Tester et enregistrer</span><span aria-hidden="true">→</span></button>
                    </form>
                    <?php else: ?>
                    <form method="post" action="install.php">
                        <input type="hidden" name="csrf" value="<?php echo e($jeton); ?>"><input type="hidden" name="etape2" value="1">
                        <div class="form-row">
                            <div class="form-groupe login-field"><label>Prénom</label><input class="form-control" name="prenom" required></div>
                            <div class="form-groupe login-field"><label>Nom</label><input class="form-control" name="nom" required></div>
                        </div>
                        <div class="form-groupe login-field"><label>E-mail de connexion</label><input class="form-control" type="email" name="email" required autocomplete="off"></div>
                        <div class="form-groupe login-field"><label>Mot de passe <small class="muted">(8 caractères min., lettre + chiffre)</small></label><input class="form-control" type="password" name="mot_de_passe" required minlength="8" autocomplete="new-password"></div>
                        <div class="form-groupe login-field"><label>Confirmer le mot de passe</label><input class="form-control" type="password" name="mot_de_passe_confirm" required minlength="8" autocomplete="new-password"></div>
                        <label class="checkline"><input type="checkbox" name="donnees_demo" value="1"> Charger des données de démonstration <small class="muted">(test uniquement — jamais en production)</small></label>
                        <button type="submit" class="btn-login" <?php echo $toutOk ? '' : 'disabled'; ?>><span>Installer</span><span aria-hidden="true">→</span></button>
                    </form>
                    <?php endif; ?>
                <?php endif; ?>
<?php require dirname(__FILE__) . '/includes/pied_login.php'; ?>
