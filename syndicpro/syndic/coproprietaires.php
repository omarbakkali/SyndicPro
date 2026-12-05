<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('SYNDIC'));
$pdo = getPDO();
$syndicId = (int) $utilisateur['id'];
$residenceIds = residencesDuSyndic($pdo, $syndicId);
$in = clauseIn($residenceIds, 'r');

/* ---------------------------------------------------------------
 * Traitement POST : créer / modifier un copropriétaire + affectation
 * --------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifierCSRF((isset($_POST['csrf']) ? $_POST['csrf'] : null))) {
        flash('danger', 'Jeton de sécurité invalide, veuillez réessayer.');
        rediriger('syndic/coproprietaires.php');
    }

    $id          = (int) ((isset($_POST['id']) ? $_POST['id'] : 0));
    $nom         = trim((isset($_POST['nom']) ? $_POST['nom'] : ''));
    $prenom      = trim((isset($_POST['prenom']) ? $_POST['prenom'] : ''));
    $email       = trim((isset($_POST['email']) ? $_POST['email'] : ''));
    $tel         = trim((isset($_POST['telephone']) ? $_POST['telephone'] : ''));
    $mdp         = (isset($_POST['mot_de_passe']) ? $_POST['mot_de_passe'] : '');
    $appartId    = $_POST['appartement_id'] !== '' ? (int) $_POST['appartement_id'] : null;

    $erreurs = array();
    if ($nom === '' || $prenom === '') $erreurs[] = "Le nom et le prénom sont obligatoires.";
    if (!emailValide($email)) $erreurs[] = "Email invalide.";
    if ($id === 0 && $mdp === '') $erreurs[] = "Un mot de passe est requis pour un nouveau compte.";
    if ($mdp !== '' && ($errMdp = erreurMotDePasse($mdp)) !== '') $erreurs[] = $errMdp;

    if (!$erreurs) {
        $stmt = $pdo->prepare("SELECT id FROM utilisateurs WHERE email = :email AND id != :id");
        $stmt->execute(array('email' => $email, 'id' => $id));
        if ($stmt->fetch()) $erreurs[] = "Cet email est déjà utilisé.";
    }

    // Cloisonnement : on ne modifie que les copropriétaires de ses propres résidences
    if (!$erreurs && $id > 0 && !coproprietaireGerable($pdo, $id, $syndicId, $residenceIds)) {
        $erreurs[] = "Ce copropriétaire n'est pas rattaché à vos résidences : modification refusée.";
    }

    // Vérifie que l'appartement choisi appartient bien à une résidence du syndic
    if (!$erreurs && $appartId !== null) {
        $stmt = $pdo->prepare("SELECT id FROM appartements WHERE id = :id AND residence_id {$in['sql']}");
        $stmt->execute(array('id' => $appartId) + $in['params']);
        if (!$stmt->fetch()) $erreurs[] = "Appartement invalide.";
    }

    if ($erreurs) {
        flash('danger', implode(' ', $erreurs));
        rediriger('syndic/coproprietaires.php?form=' . ($id ? 'modifier&id=' . $id : 'ajouter'));
    }

    $pdo->beginTransaction();
    try {
        if ($id > 0) {
            if ($mdp !== '') {
                $stmt = $pdo->prepare("UPDATE utilisateurs SET nom=:nom, prenom=:prenom, email=:email, telephone=:tel, mot_de_passe=:mdp WHERE id=:id AND role='PROPRIETAIRE'");
                $stmt->execute(array('nom' => $nom, 'prenom' => $prenom, 'email' => $email, 'tel' => $tel, 'mdp' => hasherMotDePasse($mdp), 'id' => $id));
            } else {
                $stmt = $pdo->prepare("UPDATE utilisateurs SET nom=:nom, prenom=:prenom, email=:email, telephone=:tel WHERE id=:id AND role='PROPRIETAIRE'");
                $stmt->execute(array('nom' => $nom, 'prenom' => $prenom, 'email' => $email, 'tel' => $tel, 'id' => $id));
            }
            $proprietaireId = $id;
        } else {
            if (colonneExiste($pdo, 'utilisateurs', 'cree_par')) {
                $stmt = $pdo->prepare("INSERT INTO utilisateurs (nom, prenom, email, telephone, role, mot_de_passe, actif, cree_par) VALUES (:nom, :prenom, :email, :tel, 'PROPRIETAIRE', :mdp, 1, :cp)");
                $stmt->execute(array('nom' => $nom, 'prenom' => $prenom, 'email' => $email, 'tel' => $tel, 'mdp' => hasherMotDePasse($mdp), 'cp' => $syndicId));
            } else {
                $stmt = $pdo->prepare("INSERT INTO utilisateurs (nom, prenom, email, telephone, role, mot_de_passe, actif) VALUES (:nom, :prenom, :email, :tel, 'PROPRIETAIRE', :mdp, 1)");
                $stmt->execute(array('nom' => $nom, 'prenom' => $prenom, 'email' => $email, 'tel' => $tel, 'mdp' => hasherMotDePasse($mdp)));
            }
            $proprietaireId = (int) $pdo->lastInsertId();
        }

        // Libère l'ancien appartement de ce copropriétaire (s'il en avait un autre)
        $pdo->prepare("UPDATE appartements SET proprietaire_id = NULL WHERE proprietaire_id = :pid AND residence_id {$in['sql']}")
            ->execute(array('pid' => $proprietaireId) + $in['params']);

        // Affecte le nouvel appartement choisi
        if ($appartId !== null) {
            $pdo->prepare("UPDATE appartements SET proprietaire_id = :pid WHERE id = :aid")
                ->execute(array('pid' => $proprietaireId, 'aid' => $appartId));
        }

        $pdo->commit();
        journaliser($id > 0 ? 'COPROPRIETAIRE_MODIFIE' : 'COPROPRIETAIRE_CREE', $prenom . ' ' . $nom . ' (' . $email . ')' . ($mdp !== '' ? ' — mot de passe défini' : ''));
        flash('success', "Le copropriétaire {$prenom} {$nom} a été enregistré.");
    } catch (Exception $e) {
        $pdo->rollBack();
        ecrireLog('coproprietaires: ' . $e->getMessage());
        flash('danger', "Une erreur est survenue lors de l'enregistrement.");
    }

    rediriger('syndic/coproprietaires.php');
}

/* ---------------------------------------------------------------
 * Recherche multicritère + liste des copropriétaires du syndic
 * --------------------------------------------------------------- */
$recherche = trim((isset($_GET['q']) ? $_GET['q'] : ''));

$sql = "SELECT u.id, u.nom, u.prenom, u.email, u.telephone, u.actif,
               GROUP_CONCAT(a.numero SEPARATOR ', ') AS appartements,
               GROUP_CONCAT(r.nom SEPARATOR ', ') AS residences
        FROM utilisateurs u
        LEFT JOIN appartements a ON a.proprietaire_id = u.id AND a.residence_id {$in['sql']}
        LEFT JOIN residences r ON r.id = a.residence_id
        WHERE u.role = 'PROPRIETAIRE' AND (a.id IS NOT NULL" . (colonneExiste($pdo, 'utilisateurs', 'cree_par') ? " OR u.cree_par = :cp" : "") . ")";
$params = $in['params'];
if (colonneExiste($pdo, 'utilisateurs', 'cree_par')) { $params['cp'] = $syndicId; }

if ($recherche !== '') {
    $sql .= " AND (u.nom LIKE :q OR u.prenom LIKE :q OR u.email LIKE :q OR a.numero LIKE :q)";
    $params['q'] = '%' . $recherche . '%';
}
$sql .= " GROUP BY u.id ORDER BY u.nom";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$coproprietaires = $stmt->fetchAll();

// Appartements de la résidence sans propriétaire (pour l'affectation), + apparts déjà occupé par la personne en édition
$stmtLibres = $pdo->prepare(
    "SELECT a.id, a.numero, r.nom AS residence_nom FROM appartements a
     JOIN residences r ON r.id = a.residence_id
     WHERE a.residence_id {$in['sql']} AND a.proprietaire_id IS NULL
     ORDER BY r.nom, a.numero"
);
$stmtLibres->execute($in['params']);
$appartementsLibres = $stmtLibres->fetchAll();

$formulaireOuvert = (isset($_GET['form']) ? $_GET['form'] : null);
$coproprietaireAEditer = null;
$appartementActuelId = null;
if ($formulaireOuvert === 'modifier' && !empty($_GET['id'])) {
    $stmt = $pdo->prepare("SELECT * FROM utilisateurs WHERE id = :id AND role = 'PROPRIETAIRE'");
    $stmt->execute(array('id' => (int) $_GET['id']));
    $coproprietaireAEditer = $stmt->fetch();
    if ($coproprietaireAEditer && !coproprietaireGerable($pdo, $coproprietaireAEditer['id'], $syndicId, $residenceIds)) {
        flash('danger', "Ce copropriétaire n'est pas rattaché à vos résidences.");
        $coproprietaireAEditer = false;
    }

    if ($coproprietaireAEditer) {
        $stmt = $pdo->prepare("SELECT id, numero, residence_id FROM appartements WHERE proprietaire_id = :pid AND residence_id {$in['sql']} LIMIT 1");
        $stmt->execute(array('pid' => $coproprietaireAEditer['id']) + $in['params']);
        $app = $stmt->fetch();
        $appartementActuelId = (isset($app['id']) ? $app['id'] : null);
        if ($app) {
            $appartementsLibres[] = array('id' => $app['id'], 'numero' => $app['numero'], 'residence_nom' => '');
        }
    } else {
        $formulaireOuvert = null;
    }
}

$jeton = jetonCSRF();
$titrePage = 'Copropriétaires';
$filAriane = 'Espace Syndic / Gestion des Copropriétaires';
$pageActive = 'coproprietaires';
require dirname(__FILE__) . '/../includes/header.php';
?>

<?php if ($formulaireOuvert === 'ajouter' || $formulaireOuvert === 'modifier'): ?>
<div class="panneau">
    <h2><?php echo  $formulaireOuvert === 'ajouter' ? 'Ajouter un copropriétaire' : 'Modifier ' . e($coproprietaireAEditer['prenom'] . ' ' . $coproprietaireAEditer['nom']) ; ?></h2>
    <form method="post" action="coproprietaires.php">
        <input type="hidden" name="csrf" value="<?php echo  e($jeton) ; ?>">
        <input type="hidden" name="id" value="<?php echo  e((string) ((isset($coproprietaireAEditer['id']) ? $coproprietaireAEditer['id'] : 0))) ; ?>">

        <div class="form-row">
            <div class="form-groupe">
                <label>Nom</label>
                <input type="text" name="nom" class="form-control" required value="<?php echo  e((isset($coproprietaireAEditer['nom']) ? $coproprietaireAEditer['nom'] : '')) ; ?>">
            </div>
            <div class="form-groupe">
                <label>Prénom</label>
                <input type="text" name="prenom" class="form-control" required value="<?php echo  e((isset($coproprietaireAEditer['prenom']) ? $coproprietaireAEditer['prenom'] : '')) ; ?>">
            </div>
        </div>
        <div class="form-row">
            <div class="form-groupe">
                <label>Email</label>
                <input type="email" name="email" class="form-control" required value="<?php echo  e((isset($coproprietaireAEditer['email']) ? $coproprietaireAEditer['email'] : '')) ; ?>">
            </div>
            <div class="form-groupe">
                <label>Téléphone</label>
                <input type="text" name="telephone" class="form-control" value="<?php echo  e((isset($coproprietaireAEditer['telephone']) ? $coproprietaireAEditer['telephone'] : '')) ; ?>">
            </div>
        </div>
        <div class="form-row">
            <div class="form-groupe">
                <label>Mot de passe <?php echo  $coproprietaireAEditer ? '(laisser vide pour ne pas changer)' : '' ; ?></label>
                <input type="password" name="mot_de_passe" class="form-control" minlength="8">
            </div>
            <div class="form-groupe">
                <label>Appartement affecté</label>
                <select name="appartement_id" class="form-control">
                    <option value="">— Aucun —</option>
                    <?php foreach ($appartementsLibres as $a): ?>
                        <option value="<?php echo  (int) $a['id'] ; ?>" <?php echo  ((int) $appartementActuelId === (int) $a['id']) ? 'selected' : '' ; ?>>
                            <?php echo  e(($a['residence_nom'] ? $a['residence_nom'] . ' — ' : '') . 'Appt ' . $a['numero']) ; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <button type="submit" class="btn btn-primaire"><?php echo icone('save'); ?> Enregistrer</button>
        <a href="coproprietaires.php" class="btn btn-secondaire">Annuler</a>
    </form>
</div>
<?php endif; ?>

<div class="panneau">
    <div class="filtres-barre" style="justify-content:space-between;">
        <form method="get" class="form-recherche">
            <input type="text" name="q" class="form-control" placeholder="Rechercher (nom, email, n° appartement)…"
                   value="<?php echo  e($recherche) ; ?>" >
            <button type="submit" class="btn btn-secondaire"><?php echo icone('search'); ?> Rechercher</button>
        </form>
        <a href="coproprietaires.php?form=ajouter" class="btn btn-primaire"><?php echo icone('plus'); ?> Ajouter un copropriétaire</a>
    </div>

    <?php if (!$coproprietaires): ?>
        <p class="vide">Aucun copropriétaire trouvé.</p>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <div class="table-responsive"><table class="table-syndic">
        <thead><tr><th>Copropriétaire</th><th>Email</th><th>Téléphone</th><th>Résidence</th><th>Appartement(s)</th><th>Statut</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($coproprietaires as $c): ?>
            <tr>
                <td><strong><?php echo  e($c['prenom'] . ' ' . $c['nom']) ; ?></strong></td>
                <td><?php echo  e($c['email']) ; ?></td>
                <td><?php echo  e(($c['telephone'] ? $c['telephone'] : '—')) ; ?></td>
                <td><?php echo  e($c['residences']) ; ?></td>
                <td><?php echo  e($c['appartements']) ; ?></td>
                <td><span class="badge-statut <?php echo  $c['actif'] ? 'success' : 'secondary' ; ?>"><?php echo  $c['actif'] ? 'Actif' : 'Désactivé' ; ?></span></td>
                <td>
                    <a href="coproprietaires.php?form=modifier&id=<?php echo  (int) $c['id'] ; ?>" class="btn btn-secondaire btn-petit">Fiche / Modifier</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    </div>
    <?php endif; ?>
</div>

<?php require dirname(__FILE__) . '/../includes/footer.php'; ?>
