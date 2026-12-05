<?php
require_once dirname(__FILE__) . '/includes/auth.php';
require_once dirname(__FILE__) . '/includes/functions.php';
if ($u = utilisateurConnecte()) {
    header('Location: ' . ltrim(urlEspace($u['role']), '/'));
    exit;
}
$erreur = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifierCSRF(isset($_POST['csrf']) ? $_POST['csrf'] : null)) {
        $erreur = "Votre session a expiré. Actualisez la page puis réessayez.";
    } else {
        $email = strtolower(trim(isset($_POST['email']) ? $_POST['email'] : ''));
        $motDePasse = isset($_POST['mot_de_passe']) ? $_POST['mot_de_passe'] : '';
        if ($email === '' || $motDePasse === '') {
            $erreur = 'Veuillez saisir votre adresse e-mail et votre mot de passe.';
        } elseif (!emailValide($email)) {
            $erreur = 'Veuillez saisir une adresse e-mail valide.';
        } else {
            if (connexionBloquee($email)) {
                $erreur = 'Trop de tentatives échouées. Pour votre sécurité, réessayez dans ' . CONNEXION_FENETRE_MIN . ' minutes.';
                journaliser('CONNEXION_BLOQUEE', 'Compte visé : ' . $email, array('id' => 0, 'prenom' => '', 'nom' => '', 'role' => ''));
            } else {
                $utilisateur = tenterConnexion($email, $motDePasse);
                if ($utilisateur) {
                    effacerEchecsConnexion($email);
                    require_once dirname(__FILE__) . '/includes/migrations.php';
                    if (!baseAJour(getPDO())) { migrerBase(getPDO()); }
                    unset($_SESSION['csrf_token']);
                    journaliser('CONNEXION', 'Connexion réussie', $utilisateur);
                    header('Location: ' . ltrim(urlEspace($utilisateur['role']), '/'));
                    exit;
                }
                enregistrerEchecConnexion($email);
                $restant = CONNEXION_MAX_ECHECS - nombreEchecsRecents($email);
                $erreur = 'Adresse e-mail ou mot de passe incorrect.';
                if ($restant > 0 && $restant <= 2) {
                    $erreur .= ' Il vous reste ' . $restant . ' tentative(s) avant blocage temporaire.';
                }
            }
        }
    }
}
$jeton = jetonCSRF();
$info = '';
if (isset($_GET['expire'])) { $info = 'Votre session a expiré par inactivité. Veuillez vous reconnecter.'; }
if (isset($_GET['inactif'])) { $erreur = $erreur ? $erreur : "Votre compte n'est plus actif. Contactez l'administrateur."; }
if (isset($_GET['reset'])) { $info = 'Votre mot de passe a été modifié. Vous pouvez vous connecter.'; }
$titreLogin = 'Connexion';
$sousTitre = 'Identifiez-vous pour accéder à votre espace.';
require dirname(__FILE__) . '/includes/entete_login.php';
?>
                <?php if ($info): ?><div class="alerte alerte-success" role="status"><?php echo e($info); ?></div><?php endif; ?>
                <?php if ($erreur): ?><div class="alerte alerte-danger" role="alert"><?php echo e($erreur); ?></div><?php endif; ?>
                <form method="post" action="login.php">
                    <input type="hidden" name="csrf" value="<?php echo e($jeton); ?>">
                    <div class="form-groupe login-field">
                        <label for="email">Adresse e-mail</label>
                        <div class="input-with-icon"><span class="field-icon" aria-hidden="true"><?php echo icone('mail'); ?></span><input type="email" id="email" name="email" class="form-control" required autocomplete="username" autofocus value="<?php echo e(isset($_POST['email']) ? $_POST['email'] : ''); ?>" placeholder="exemple@email.com"></div>
                    </div>
                    <div class="form-groupe login-field">
                        <div class="password-label"><label for="mot_de_passe">Mot de passe</label><a class="lien-oublie" href="mot_de_passe_oublie.php">Mot de passe oublié ?</a></div>
                        <div class="input-with-icon"><span class="field-icon" aria-hidden="true"><?php echo icone('lock'); ?></span><input type="password" id="mot_de_passe" name="mot_de_passe" class="form-control" required autocomplete="current-password" placeholder="Saisissez votre mot de passe"><button class="toggle-password" type="button" id="togglePassword" aria-label="Afficher le mot de passe" aria-pressed="false">Afficher</button></div>
                    </div>
                    <button type="submit" class="btn-login"><span>Se connecter</span><span aria-hidden="true">→</span></button>
                </form>
                <p class="login-help">Un autre problème d'accès ? Contactez le syndic de votre résidence.</p>
<script>
(function () {
    var button = document.getElementById('togglePassword');
    var field = document.getElementById('mot_de_passe');
    if (button && field) {
        button.addEventListener('click', function () {
            var visible = field.type === 'password';
            field.type = visible ? 'text' : 'password';
            button.textContent = visible ? 'Masquer' : 'Afficher';
            button.setAttribute('aria-pressed', visible ? 'true' : 'false');
            button.setAttribute('aria-label', visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
        });
    }
}());
</script>
<?php require dirname(__FILE__) . '/includes/pied_login.php'; ?>
