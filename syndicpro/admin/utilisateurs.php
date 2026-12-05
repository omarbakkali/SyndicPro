<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('ADMIN'));
$pdo = getPDO();

$rolesValides = array('ADMIN', 'SYNDIC', 'PROPRIETAIRE');

/* ---------------------------------------------------------------
 * Traitement des actions POST : créer / modifier / activer-désactiver
 * --------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifierCSRF((isset($_POST['csrf']) ? $_POST['csrf'] : null))) {
        flash('danger', 'Jeton de sécurité invalide, veuillez réessayer.');
        rediriger('admin/utilisateurs.php');
    }

    $action = (isset($_POST['action']) ? $_POST['action'] : '');

    if ($action === 'enregistrer') {
        $id      = (int) ((isset($_POST['id']) ? $_POST['id'] : 0));
        $nom     = trim((isset($_POST['nom']) ? $_POST['nom'] : ''));
        $prenom  = trim((isset($_POST['prenom']) ? $_POST['prenom'] : ''));
        $email   = trim((isset($_POST['email']) ? $_POST['email'] : ''));
        $tel     = trim((isset($_POST['telephone']) ? $_POST['telephone'] : ''));
        $role    = (isset($_POST['role']) ? $_POST['role'] : '');
        $mdp     = (isset($_POST['mot_de_passe']) ? $_POST['mot_de_passe'] : '');

        $erreurs = array();
        if ($nom === '' || $prenom === '') $erreurs[] = "Le nom et le prénom sont obligatoires.";
        if (!emailValide($email)) $erreurs[] = "L'adresse email est invalide.";
        if (!in_array($role, $rolesValides, true)) $erreurs[] = "Rôle invalide.";
        if ($id === (int) $utilisateur['id'] && $role !== $utilisateur['role']) $erreurs[] = "Vous ne pouvez pas modifier votre propre rôle.";
        if ($id === 0 && $mdp === '') $erreurs[] = "Un mot de passe est requis pour un nouveau compte.";
        if ($mdp !== '' && ($errMdp = erreurMotDePasse($mdp)) !== '') $erreurs[] = $errMdp;

        // Unicité de l'email
        if (!$erreurs) {
            $stmt = $pdo->prepare("SELECT id FROM utilisateurs WHERE email = :email AND id != :id");
            $stmt->execute(array('email' => $email, 'id' => $id));
            if ($stmt->fetch()) {
                $erreurs[] = "Cet email est déjà utilisé par un autre compte.";
            }
        }

        if ($erreurs) {
            flash('danger', implode(' ', $erreurs));
            rediriger('admin/utilisateurs.php?form=' . ($id ? 'modifier&id=' . $id : 'ajouter'));
        }

        if ($id > 0) {
            // Modification
            if ($mdp !== '') {
                $stmt = $pdo->prepare(
                    "UPDATE utilisateurs SET nom=:nom, prenom=:prenom, email=:email, telephone=:tel,
                     role=:role, mot_de_passe=:mdp WHERE id=:id"
                );
                $stmt->execute(array(
                    'nom' => $nom, 'prenom' => $prenom, 'email' => $email, 'tel' => $tel,
                    'role' => $role, 'mdp' => hasherMotDePasse($mdp), 'id' => $id,
                ));
            } else {
                $stmt = $pdo->prepare(
                    "UPDATE utilisateurs SET nom=:nom, prenom=:prenom, email=:email, telephone=:tel,
                     role=:role WHERE id=:id"
                );
                $stmt->execute(array(
                    'nom' => $nom, 'prenom' => $prenom, 'email' => $email, 'tel' => $tel,
                    'role' => $role, 'id' => $id,
                ));
            }
            journaliser('UTILISATEUR_MODIFIE', $prenom . ' ' . $nom . ' (' . $role . ')' . ($mdp !== '' ? ' — mot de passe réinitialisé' : ''));
            flash('success', "Le compte de {$prenom} {$nom} a été mis à jour.");
        } else {
            // Création
            $stmt = $pdo->prepare(
                "INSERT INTO utilisateurs (nom, prenom, email, telephone, role, mot_de_passe, actif)
                 VALUES (:nom, :prenom, :email, :tel, :role, :mdp, 1)"
            );
            $stmt->execute(array(
                'nom' => $nom, 'prenom' => $prenom, 'email' => $email, 'tel' => $tel,
                'role' => $role, 'mdp' => hasherMotDePasse($mdp),
            ));
            journaliser('UTILISATEUR_CREE', $prenom . ' ' . $nom . ' (' . $role . ') — ' . $email);
            flash('success', "Le compte {$role} de {$prenom} {$nom} a été créé.");
        }

        rediriger('admin/utilisateurs.php');
    }

    if ($action === 'basculer_statut') {
        $id = (int) ((isset($_POST['id']) ? $_POST['id'] : 0));
        if ($id === (int) $utilisateur['id']) {
            flash('danger', "Vous ne pouvez pas désactiver votre propre compte.");
        } else {
            $pdo->prepare("UPDATE utilisateurs SET actif = 1 - actif WHERE id = :id")->execute(array('id' => $id));
            journaliser('UTILISATEUR_STATUT', 'Compte n°' . $id . ' activé/désactivé');
            flash('success', "Statut du compte mis à jour.");
        }
        rediriger('admin/utilisateurs.php');
    }
}

/* ---------------------------------------------------------------
 * Préparation de l'affichage : filtre + liste + éventuel formulaire
 * --------------------------------------------------------------- */
$filtreRole = (isset($_GET['role']) ? $_GET['role'] : '');
$sql = "SELECT id, nom, prenom, email, telephone, role, actif, date_creation FROM utilisateurs";
$params = array();
if (in_array($filtreRole, $rolesValides, true)) {
    $sql .= " WHERE role = :role";
    $params['role'] = $filtreRole;
}
$sql .= " ORDER BY date_creation DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$listeUtilisateurs = $stmt->fetchAll();

$formulaireOuvert = (isset($_GET['form']) ? $_GET['form'] : null); // 'ajouter' ou 'modifier'
$utilisateurAEditer = null;
if ($formulaireOuvert === 'modifier' && !empty($_GET['id'])) {
    $stmt = $pdo->prepare("SELECT * FROM utilisateurs WHERE id = :id");
    $stmt->execute(array('id' => (int) $_GET['id']));
    $utilisateurAEditer = $stmt->fetch();
    if (!$utilisateurAEditer) {
        $formulaireOuvert = null;
    }
}

$jeton = jetonCSRF();
$titrePage = 'Gestion des Utilisateurs';
$filAriane = 'Espace Administrateur / Gestion Utilisateurs';
$pageActive = 'utilisateurs';
require dirname(__FILE__) . '/../includes/header.php';
?>

<?php if ($formulaireOuvert === 'ajouter' || $formulaireOuvert === 'modifier'): ?>
<div class="panneau">
    <h2><?php echo  $formulaireOuvert === 'ajouter' ? 'Ajouter un utilisateur' : 'Modifier le compte de ' . e($utilisateurAEditer['prenom'] . ' ' . $utilisateurAEditer['nom']) ; ?></h2>
    <form method="post" action="utilisateurs.php">
        <input type="hidden" name="csrf" value="<?php echo  e($jeton) ; ?>">
        <input type="hidden" name="action" value="enregistrer">
        <input type="hidden" name="id" value="<?php echo  e((string) ((isset($utilisateurAEditer['id']) ? $utilisateurAEditer['id'] : 0))) ; ?>">

        <div class="form-row">
            <div class="form-groupe">
                <label>Nom</label>
                <input type="text" name="nom" class="form-control" required
                       value="<?php echo  e((isset($utilisateurAEditer['nom']) ? $utilisateurAEditer['nom'] : '')) ; ?>">
            </div>
            <div class="form-groupe">
                <label>Prénom</label>
                <input type="text" name="prenom" class="form-control" required
                       value="<?php echo  e((isset($utilisateurAEditer['prenom']) ? $utilisateurAEditer['prenom'] : '')) ; ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-groupe">
                <label>Email</label>
                <input type="email" name="email" class="form-control" required
                       value="<?php echo  e((isset($utilisateurAEditer['email']) ? $utilisateurAEditer['email'] : '')) ; ?>">
            </div>
            <div class="form-groupe">
                <label>Téléphone</label>
                <input type="text" name="telephone" class="form-control"
                       value="<?php echo  e((isset($utilisateurAEditer['telephone']) ? $utilisateurAEditer['telephone'] : '')) ; ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-groupe">
                <label>Rôle</label>
                <select name="role" class="form-control" required>
                    <?php foreach ($rolesValides as $r): ?>
                        <option value="<?php echo  $r ; ?>" <?php echo  (((isset($utilisateurAEditer['role']) ? $utilisateurAEditer['role'] : '')) === $r) ? 'selected' : '' ; ?>>
                            <?php echo  $r ; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-groupe">
                <label>Mot de passe <?php echo  $utilisateurAEditer ? '(laisser vide pour ne pas changer)' : '' ; ?></label>
                <input type="password" name="mot_de_passe" class="form-control" minlength="8"
                       placeholder="<?php echo  $utilisateurAEditer ? '••••••••' : 'Min. 6 caractères' ; ?>">
            </div>
        </div>

        <button type="submit" class="btn btn-primaire"><?php echo icone('save'); ?> Enregistrer</button>
        <a href="utilisateurs.php" class="btn btn-secondaire">Annuler</a>
    </form>
</div>
<?php endif; ?>

<div class="panneau">
    <div class="filtres-barre" style="justify-content:space-between;">
        <form method="get" style="display:flex; gap:10px; align-items:end;">
            <div class="form-groupe" style="margin-bottom:0;">
                <label>Filtrer par rôle</label>
                <select name="role" class="form-control" onchange="this.form.submit()">
                    <option value="">Tous les rôles</option>
                    <?php foreach ($rolesValides as $r): ?>
                        <option value="<?php echo  $r ; ?>" <?php echo  $filtreRole === $r ? 'selected' : '' ; ?>><?php echo  $r ; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>
        <a href="utilisateurs.php?form=ajouter" class="btn btn-primaire"><?php echo icone('plus'); ?> Ajouter un utilisateur</a>
    </div>

    <?php if (!$listeUtilisateurs): ?>
        <p class="vide">Aucun utilisateur trouvé pour ce filtre.</p>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <div class="table-responsive"><table class="table-syndic">
        <thead>
        <tr>
            <th>Nom complet</th><th>Email</th><th>Téléphone</th><th>Rôle</th><th>Statut</th><th>Créé le</th><th>Actions</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($listeUtilisateurs as $u): ?>
            <tr>
                <td><?php echo  e($u['prenom'] . ' ' . $u['nom']) ; ?></td>
                <td><?php echo  e($u['email']) ; ?></td>
                <td><?php echo  e(($u['telephone'] ? $u['telephone'] : '—')) ; ?></td>
                <td><span class="badge-role-tag <?php echo  e($u['role']) ; ?>"><?php echo  e($u['role']) ; ?></span></td>
                <td>
                    <span class="badge-statut <?php echo  $u['actif'] ? 'success' : 'secondary' ; ?>">
                        <?php echo  $u['actif'] ? 'Actif' : 'Désactivé' ; ?>
                    </span>
                </td>
                <td><?php echo  fmtDate($u['date_creation'], 'd/m/Y') ; ?></td>
                <td style="white-space:nowrap;">
                    <a href="utilisateurs.php?form=modifier&id=<?php echo  (int) $u['id'] ; ?>" class="btn btn-secondaire btn-petit">Modifier</a>
                    <?php if ((int) $u['id'] !== (int) $utilisateur['id']): ?>
                        <form method="post" style="display:inline;" onsubmit="return confirm('Confirmer le changement de statut ?');">
                            <input type="hidden" name="csrf" value="<?php echo  e($jeton) ; ?>">
                            <input type="hidden" name="action" value="basculer_statut">
                            <input type="hidden" name="id" value="<?php echo  (int) $u['id'] ; ?>">
                            <button type="submit" class="btn btn-petit <?php echo  $u['actif'] ? 'btn-danger' : 'btn-succes' ; ?>">
                                <?php echo  $u['actif'] ? 'Désactiver' : 'Activer' ; ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    </div>
    <?php endif; ?>
</div>

<?php require dirname(__FILE__) . '/../includes/footer.php'; ?>
