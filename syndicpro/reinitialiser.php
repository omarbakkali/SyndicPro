<?php
require_once dirname(__FILE__) . '/includes/auth.php';
require_once dirname(__FILE__) . '/includes/functions.php';

$pdo = getPDO();
$jetonUrl = isset($_GET['jeton']) ? $_GET['jeton'] : (isset($_POST['jeton_reset']) ? $_POST['jeton_reset'] : '');
$jetonUrl = preg_replace('/[^a-f0-9]/', '', strtolower($jetonUrl));

$ligne = false;
if ($jetonUrl !== '' && tableExiste($pdo, 'reinitialisations_mdp')) {
    $st = $pdo->prepare("SELECT r.id, r.utilisateur_id, u.email, u.prenom FROM reinitialisations_mdp r
                         JOIN utilisateurs u ON u.id = r.utilisateur_id
                         WHERE r.jeton_hash = :h AND r.utilise = 0 AND r.expire_le >= NOW() AND u.actif = 1");
    $st->execute(array('h' => empreinte($jetonUrl)));
    $ligne = $st->fetch();
}

$erreur = '';
if ($ligne && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifierCSRF(isset($_POST['csrf']) ? $_POST['csrf'] : null)) {
        $erreur = 'Votre session a expiré. Actualisez la page puis réessayez.';
    } else {
        $mdp = isset($_POST['mot_de_passe']) ? $_POST['mot_de_passe'] : '';
        $conf = isset($_POST['mot_de_passe_confirm']) ? $_POST['mot_de_passe_confirm'] : '';
        if (($err = erreurMotDePasse($mdp)) !== '') {
            $erreur = $err;
        } elseif ($mdp !== $conf) {
            $erreur = 'Les deux mots de passe ne correspondent pas.';
        } else {
            $pdo->beginTransaction();
            try {
                $st = $pdo->prepare("UPDATE utilisateurs SET mot_de_passe = :m WHERE id = :id");
                $st->execute(array('m' => hasherMotDePasse($mdp), 'id' => (int) $ligne['utilisateur_id']));
                // le jeton est à usage unique, et tous les autres jetons de ce compte sont invalidés
                $st = $pdo->prepare("UPDATE reinitialisations_mdp SET utilise = 1 WHERE utilisateur_id = :id");
                $st->execute(array('id' => (int) $ligne['utilisateur_id']));
                $pdo->commit();
            } catch (Exception $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            effacerEchecsConnexion($ligne['email']);
            journaliser('MDP_REINITIALISE', 'Compte ' . $ligne['email'], array('id' => (int) $ligne['utilisateur_id'], 'prenom' => $ligne['prenom'], 'nom' => '', 'role' => ''));
            header('Location: login.php?reset=1');
            exit;
        }
    }
}
$jeton = jetonCSRF();
$titreLogin = 'Nouveau mot de passe';
$sousTitre = $ligne ? 'Bonjour ' . $ligne['prenom'] . ', choisissez votre nouveau mot de passe.' : '';
require dirname(__FILE__) . '/includes/entete_login.php';
?>
                <?php if (!$ligne): ?>
                    <div class="alerte alerte-danger" role="alert">Ce lien est invalide, expiré ou déjà utilisé.</div>
                    <p><a class="btn-login" style="text-decoration:none;" href="mot_de_passe_oublie.php"><span>Demander un nouveau lien</span><span aria-hidden="true">→</span></a></p>
                <?php else: ?>
                    <?php if ($erreur): ?><div class="alerte alerte-danger" role="alert"><?php echo e($erreur); ?></div><?php endif; ?>
                    <form method="post" action="reinitialiser.php">
                        <input type="hidden" name="csrf" value="<?php echo e($jeton); ?>">
                        <input type="hidden" name="jeton_reset" value="<?php echo e($jetonUrl); ?>">
                        <div class="form-groupe login-field">
                            <label for="mot_de_passe">Nouveau mot de passe</label>
                            <div class="input-with-icon"><span class="field-icon" aria-hidden="true"><?php echo icone('lock'); ?></span><input type="password" id="mot_de_passe" name="mot_de_passe" class="form-control" required minlength="8" autocomplete="new-password" autofocus placeholder="8 caractères minimum"></div>
                        </div>
                        <div class="form-groupe login-field">
                            <label for="mot_de_passe_confirm">Confirmer le mot de passe</label>
                            <div class="input-with-icon"><span class="field-icon" aria-hidden="true"><?php echo icone('lock'); ?></span><input type="password" id="mot_de_passe_confirm" name="mot_de_passe_confirm" class="form-control" required minlength="8" autocomplete="new-password"></div>
                        </div>
                        <p class="muted small">Au moins 8 caractères, avec une lettre et un chiffre.</p>
                        <button type="submit" class="btn-login"><span>Enregistrer</span><span aria-hidden="true">→</span></button>
                    </form>
                <?php endif; ?>
<?php require dirname(__FILE__) . '/includes/pied_login.php'; ?>
