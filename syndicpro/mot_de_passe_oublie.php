<?php
require_once dirname(__FILE__) . '/includes/auth.php';
require_once dirname(__FILE__) . '/includes/functions.php';

if (utilisateurConnecte()) {
    header('Location: ' . ltrim(urlEspace($_SESSION['utilisateur']['role']), '/'));
    exit;
}

$pdo = getPDO();
$moduleActif = tableExiste($pdo, 'reinitialisations_mdp');
$message = '';
$lienDev = '';

if ($moduleActif && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifierCSRF(isset($_POST['csrf']) ? $_POST['csrf'] : null)) {
        $message = 'Votre session a expiré. Actualisez la page puis réessayez.';
    } else {
        $email = strtolower(trim(isset($_POST['email']) ? $_POST['email'] : ''));
        // Réponse identique que le compte existe ou non (pas d'énumération des comptes)
        $reponseGenerique = "Si cette adresse correspond à un compte actif, un e-mail contenant un lien de réinitialisation valable 1 heure vient d'être envoyé. Pensez à vérifier vos courriers indésirables.";

        if (!emailValide($email)) {
            $message = 'Veuillez saisir une adresse e-mail valide.';
        } else {
            // Limitation : 3 demandes / heure / e-mail et 10 / heure / IP
            $depuis = date('Y-m-d H:i:s', time() - 3600);
            $st = $pdo->prepare("SELECT COUNT(*) FROM reinitialisations_mdp WHERE date_creation >= :d AND (email = :e OR adresse_ip = :ip)");
            $st->execute(array('d' => $depuis, 'e' => $email, 'ip' => adresseIp()));
            $nb = (int) $st->fetchColumn();

            $st = $pdo->prepare("SELECT COUNT(*) FROM reinitialisations_mdp WHERE date_creation >= :d AND adresse_ip = :ip");
            $st->execute(array('d' => $depuis, 'ip' => adresseIp()));
            $nbIp = (int) $st->fetchColumn();

            if ($nb >= 3 || $nbIp >= 10) {
                $message = 'Trop de demandes. Réessayez dans une heure.';
            } else {
                $st = $pdo->prepare("SELECT id, prenom FROM utilisateurs WHERE email = :e AND actif = 1 LIMIT 1");
                $st->execute(array('e' => $email));
                $u = $st->fetch();

                $jeton = jetonAleatoire(32);
                $st = $pdo->prepare("INSERT INTO reinitialisations_mdp (utilisateur_id, email, jeton_hash, expire_le, adresse_ip)
                                     VALUES (:uid, :e, :h, :exp, :ip)");
                $st->execute(array('uid' => $u ? (int) $u['id'] : null, 'e' => $email, 'h' => empreinte($jeton),
                    'exp' => date('Y-m-d H:i:s', time() + 3600), 'ip' => adresseIp()));

                if ($u) {
                    $lien = urlPubliqueBase() . '/reinitialiser.php?jeton=' . $jeton;
                    $corps = "Bonjour " . $u['prenom'] . ",\n\n"
                           . "Vous avez demandé la réinitialisation de votre mot de passe " . APP_NAME . ".\n"
                           . "Cliquez sur le lien ci-dessous (valable 1 heure, utilisable une seule fois) :\n\n" . $lien . "\n\n"
                           . "Si vous n'êtes pas à l'origine de cette demande, ignorez simplement ce message : votre mot de passe reste inchangé.\n\n"
                           . "— " . APP_NAME;
                    $envoye = envoyerEmail($email, 'Réinitialisation de votre mot de passe', $corps);
                    if (!$envoye) {
                        ecrireLog('mail() a échoué pour la réinitialisation de ' . $email);
                    }
                    if (APP_ENV === 'dev') {
                        $lienDev = $lien;   // pratique en local : pas de serveur de messagerie
                    }
                }
                journaliser('MDP_OUBLIE', 'Demande pour ' . $email);
                $message = $reponseGenerique;
            }
        }
    }
}
$jeton = jetonCSRF();
$titreLogin = 'Mot de passe oublié';
$sousTitre = 'Saisissez votre adresse e-mail pour recevoir un lien de réinitialisation.';
require dirname(__FILE__) . '/includes/entete_login.php';
?>
                <?php if (!$moduleActif): ?>
                    <div class="alerte alerte-warning">Cette fonction n'est pas encore activée. Contactez l'administrateur pour réinitialiser votre mot de passe.</div>
                <?php else: ?>
                    <?php if ($message): ?><div class="alerte <?php echo (strpos($message, 'vient d') !== false) ? 'alerte-success' : 'alerte-danger'; ?>" role="alert"><?php echo e($message); ?></div><?php endif; ?>
                    <?php if ($lienDev): ?><div class="alerte alerte-info">Mode développement — lien : <a href="<?php echo e($lienDev); ?>"><?php echo e($lienDev); ?></a></div><?php endif; ?>
                    <form method="post" action="mot_de_passe_oublie.php">
                        <input type="hidden" name="csrf" value="<?php echo e($jeton); ?>">
                        <div class="form-groupe login-field">
                            <label for="email">Adresse e-mail</label>
                            <div class="input-with-icon"><span class="field-icon" aria-hidden="true"><?php echo icone('mail'); ?></span><input type="email" id="email" name="email" class="form-control" required autofocus autocomplete="username" placeholder="exemple@email.com"></div>
                        </div>
                        <button type="submit" class="btn-login"><span>Envoyer le lien</span><span aria-hidden="true">→</span></button>
                    </form>
                <?php endif; ?>
                <p class="login-help"><a href="login.php">← Retour à la connexion</a></p>
<?php require dirname(__FILE__) . '/includes/pied_login.php'; ?>
