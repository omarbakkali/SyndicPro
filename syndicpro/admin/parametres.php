<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('ADMIN'));
$pdo = getPDO();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifierCSRF((isset($_POST['csrf']) ? $_POST['csrf'] : null))) {
        flash('danger', 'Jeton de sécurité invalide, veuillez réessayer.');
        rediriger('admin/parametres.php');
    }

    $nom = trim((isset($_POST['nom']) ? $_POST['nom'] : ''));
    $prenom = trim((isset($_POST['prenom']) ? $_POST['prenom'] : ''));
    $email = trim((isset($_POST['email']) ? $_POST['email'] : ''));
    $mdp = (isset($_POST['mot_de_passe']) ? $_POST['mot_de_passe'] : '');
    $mdpConfirm = (isset($_POST['mot_de_passe_confirm']) ? $_POST['mot_de_passe_confirm'] : '');
    $mdpActuel = (isset($_POST['mot_de_passe_actuel']) ? $_POST['mot_de_passe_actuel'] : '');

    $erreurs = array();
    if ($nom === '' || $prenom === '') $erreurs[] = "Nom et prénom obligatoires.";
    if (!emailValide($email)) $erreurs[] = "Email invalide.";
    if ($mdp !== '' && ($errMdp = erreurMotDePasse($mdp)) !== '') $erreurs[] = $errMdp;
    if ($mdp !== '' && $mdp !== $mdpConfirm) $erreurs[] = "Les deux mots de passe ne correspondent pas.";

    $changeSensible = ($mdp !== '' || strtolower($email) !== strtolower($utilisateur['email']));
    if (!$erreurs && $changeSensible && !verifierMotDePasseActuel($pdo, $utilisateur['id'], $mdpActuel)) {
        $erreurs[] = "Mot de passe actuel incorrect : il est requis pour changer l'e-mail ou le mot de passe.";
    }

    if (!$erreurs) {
        $stmt = $pdo->prepare("SELECT id FROM utilisateurs WHERE email = :email AND id != :id");
        $stmt->execute(array('email' => $email, 'id' => $utilisateur['id']));
        if ($stmt->fetch()) $erreurs[] = "Cet email est déjà utilisé.";
    }

    if ($erreurs) {
        flash('danger', implode(' ', $erreurs));
    } else {
        if ($mdp !== '') {
            $stmt = $pdo->prepare("UPDATE utilisateurs SET nom=:nom, prenom=:prenom, email=:email, mot_de_passe=:mdp WHERE id=:id");
            $stmt->execute(array('nom' => $nom, 'prenom' => $prenom, 'email' => $email, 'mdp' => hasherMotDePasse($mdp), 'id' => $utilisateur['id']));
        } else {
            $stmt = $pdo->prepare("UPDATE utilisateurs SET nom=:nom, prenom=:prenom, email=:email WHERE id=:id");
            $stmt->execute(array('nom' => $nom, 'prenom' => $prenom, 'email' => $email, 'id' => $utilisateur['id']));
        }
        $_SESSION['utilisateur']['nom'] = $nom;
        $_SESSION['utilisateur']['prenom'] = $prenom;
        $_SESSION['utilisateur']['email'] = $email;
        if ($changeSensible) {
            journaliser('PROFIL_SECURITE', ($mdp !== '' ? 'Mot de passe modifié' : 'E-mail modifié'));
            session_regenerate_id(true);
        }
        flash('success', 'Profil administrateur mis à jour.');
    }
    rediriger('admin/parametres.php');
}

$stmt = $pdo->prepare("SELECT * FROM utilisateurs WHERE id = :id");
$stmt->execute(array('id' => $utilisateur['id']));
$profil = $stmt->fetch();

$jeton = jetonCSRF();
$titrePage = 'Paramètres Système';
$filAriane = 'Espace Administrateur / Paramètres Système';
$pageActive = 'parametres';
require dirname(__FILE__) . '/../includes/header.php';
?>

<div class="panneau">
    <h2>Informations système</h2>
    <div class="table-responsive"><table class="table-syndic">
        <tbody>
            <tr><td style="width:240px;">Version PHP</td><td><?php echo  e(PHP_VERSION) ; ?></td></tr>
            <tr><td>Base de données</td><td><?php echo  e(DB_NAME) ; ?> (MySQL)</td></tr>
            <tr><td>Serveur</td><td><?php echo  e((isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : 'N/A')) ; ?></td></tr>
            <tr><td>Date/heure serveur</td><td><?php echo  fmtDate('now', 'd/m/Y H:i:s') ; ?></td></tr>
        </tbody>
    </table></div>
</div>

<div class="panneau">
    <h2>Mon profil administrateur</h2>
    <form method="post" action="parametres.php">
        <input type="hidden" name="csrf" value="<?php echo  e($jeton) ; ?>">
        <div class="form-row">
            <div class="form-groupe">
                <label>Nom</label>
                <input type="text" name="nom" class="form-control" required value="<?php echo  e($profil['nom']) ; ?>">
            </div>
            <div class="form-groupe">
                <label>Prénom</label>
                <input type="text" name="prenom" class="form-control" required value="<?php echo  e($profil['prenom']) ; ?>">
            </div>
        </div>
        <div class="form-groupe">
            <label>Email</label>
            <input type="email" name="email" class="form-control" required value="<?php echo  e($profil['email']) ; ?>">
        </div>
        <div class="form-row">
            <div class="form-groupe">
                <label>Nouveau mot de passe (optionnel)</label>
                <input type="password" name="mot_de_passe" class="form-control" minlength="8">
            </div>
            <div class="form-groupe">
                <label>Confirmer le mot de passe</label>
                <input type="password" name="mot_de_passe_confirm" class="form-control" minlength="8">
            </div>
        </div>
        <div class="form-groupe">
            <label>Mot de passe actuel <small class="muted">(requis uniquement pour changer l'e-mail ou le mot de passe)</small></label>
            <input type="password" name="mot_de_passe_actuel" class="form-control" autocomplete="current-password">
        </div>
        <p class="muted small" style="margin-top:-6px;">Nouveau mot de passe : 8 caractères minimum, avec au moins une lettre et un chiffre.</p>
        <button type="submit" class="btn btn-primaire"><?php echo icone('save'); ?> Enregistrer les modifications</button>
    </form>
</div>

<?php require dirname(__FILE__) . '/../includes/footer.php'; ?>
