<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('PROPRIETAIRE'));
$pdo = getPDO();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifierCSRF((isset($_POST['csrf']) ? $_POST['csrf'] : null))) {
        flash('danger', 'Jeton de sécurité invalide, veuillez réessayer.');
        rediriger('proprietaire/profil.php');
    }

    $nom = trim((isset($_POST['nom']) ? $_POST['nom'] : ''));
    $prenom = trim((isset($_POST['prenom']) ? $_POST['prenom'] : ''));
    $email = trim((isset($_POST['email']) ? $_POST['email'] : ''));
    $tel = trim((isset($_POST['telephone']) ? $_POST['telephone'] : ''));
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
            $stmt = $pdo->prepare("UPDATE utilisateurs SET nom=:nom, prenom=:prenom, email=:email, telephone=:tel, mot_de_passe=:mdp WHERE id=:id");
            $stmt->execute(array('nom' => $nom, 'prenom' => $prenom, 'email' => $email, 'tel' => $tel, 'mdp' => hasherMotDePasse($mdp), 'id' => $utilisateur['id']));
        } else {
            $stmt = $pdo->prepare("UPDATE utilisateurs SET nom=:nom, prenom=:prenom, email=:email, telephone=:tel WHERE id=:id");
            $stmt->execute(array('nom' => $nom, 'prenom' => $prenom, 'email' => $email, 'tel' => $tel, 'id' => $utilisateur['id']));
        }
        $_SESSION['utilisateur']['nom'] = $nom;
        $_SESSION['utilisateur']['prenom'] = $prenom;
        $_SESSION['utilisateur']['email'] = $email;
        if ($changeSensible) {
            journaliser('PROFIL_SECURITE', ($mdp !== '' ? 'Mot de passe modifié' : 'E-mail modifié'));
            session_regenerate_id(true);
        }
        flash('success', 'Votre profil a été mis à jour.');
    }
    rediriger('proprietaire/profil.php');
}

$stmt = $pdo->prepare("SELECT * FROM utilisateurs WHERE id = :id");
$stmt->execute(array('id' => $utilisateur['id']));
$profil = $stmt->fetch();

$jeton = jetonCSRF();
$titrePage = 'Mon Profil';
$filAriane = 'Espace Résidant / Mon Profil';
$pageActive = 'profil';
require dirname(__FILE__) . '/../includes/header.php';
?>

<div class="panneau">
    <h2>Mes informations</h2>
    <form method="post" action="profil.php">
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
        <div class="form-row">
            <div class="form-groupe">
                <label>Email</label>
                <input type="email" name="email" class="form-control" required value="<?php echo  e($profil['email']) ; ?>">
            </div>
            <div class="form-groupe">
                <label>Téléphone</label>
                <input type="text" name="telephone" class="form-control" value="<?php echo  e($profil['telephone']) ; ?>">
            </div>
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
        <button type="submit" class="btn btn-primaire"><?php echo icone('save'); ?> Enregistrer</button>
    </form>
</div>

<?php require dirname(__FILE__) . '/../includes/footer.php'; ?>
