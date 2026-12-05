<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('ADMIN'));
$pdo = getPDO();

/* ---------------------------------------------------------------
 * Traitement POST : créer / modifier une résidence
 * --------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifierCSRF((isset($_POST['csrf']) ? $_POST['csrf'] : null))) {
        flash('danger', 'Jeton de sécurité invalide, veuillez réessayer.');
        rediriger('admin/syndics.php');
    }

    $id       = (int) ((isset($_POST['id']) ? $_POST['id'] : 0));
    $nom      = trim((isset($_POST['nom']) ? $_POST['nom'] : ''));
    $adresse  = trim((isset($_POST['adresse']) ? $_POST['adresse'] : ''));
    $ville    = trim((isset($_POST['ville']) ? $_POST['ville'] : ''));
    $syndicId = $_POST['syndic_id'] !== '' ? (int) $_POST['syndic_id'] : null;

    if ($nom === '' || $adresse === '') {
        flash('danger', 'Le nom et l\'adresse de la résidence sont obligatoires.');
        rediriger('admin/syndics.php?form=' . ($id ? 'modifier&id=' . $id : 'ajouter'));
    }

    if ($id > 0) {
        $stmt = $pdo->prepare(
            "UPDATE residences SET nom=:nom, adresse=:adresse, ville=:ville, syndic_id=:syndic_id WHERE id=:id"
        );
        $stmt->execute(array('nom' => $nom, 'adresse' => $adresse, 'ville' => $ville, 'syndic_id' => $syndicId, 'id' => $id));
        flash('success', "La résidence « {$nom} » a été mise à jour.");
    } else {
        $stmt = $pdo->prepare(
            "INSERT INTO residences (nom, adresse, ville, syndic_id) VALUES (:nom, :adresse, :ville, :syndic_id)"
        );
        $stmt->execute(array('nom' => $nom, 'adresse' => $adresse, 'ville' => $ville, 'syndic_id' => $syndicId));
        flash('success', "La résidence « {$nom} » a été créée.");
    }

    rediriger('admin/syndics.php');
}

/* ---------------------------------------------------------------
 * Listes pour l'affichage
 * --------------------------------------------------------------- */
$syndicsDisponibles = $pdo->query(
    "SELECT id, nom, prenom FROM utilisateurs WHERE role = 'SYNDIC' AND actif = 1 ORDER BY prenom"
)->fetchAll();

$residences = $pdo->query(
    "SELECT r.id, r.nom, r.adresse, r.ville, r.syndic_id,
            u.nom AS syndic_nom, u.prenom AS syndic_prenom, u.actif AS syndic_actif,
            (SELECT COUNT(*) FROM appartements a WHERE a.residence_id = r.id) AS nb_appartements
     FROM residences r
     LEFT JOIN utilisateurs u ON u.id = r.syndic_id
     ORDER BY r.date_creation DESC"
)->fetchAll();

$formulaireOuvert = (isset($_GET['form']) ? $_GET['form'] : null);
$residenceAEditer = null;
if ($formulaireOuvert === 'modifier' && !empty($_GET['id'])) {
    $stmt = $pdo->prepare("SELECT * FROM residences WHERE id = :id");
    $stmt->execute(array('id' => (int) $_GET['id']));
    $residenceAEditer = $stmt->fetch();
    if (!$residenceAEditer) $formulaireOuvert = null;
}

$jeton = jetonCSRF();
$titrePage = 'Gestion des Syndics';
$filAriane = 'Espace Administrateur / Gestion des Syndics et des Résidences';
$pageActive = 'syndics';
require dirname(__FILE__) . '/../includes/header.php';
?>

<?php if ($formulaireOuvert === 'ajouter' || $formulaireOuvert === 'modifier'): ?>
<div class="panneau">
    <h2><?php echo  $formulaireOuvert === 'ajouter' ? 'Ajouter une résidence' : 'Modifier la résidence « ' . e($residenceAEditer['nom']) . ' »' ; ?></h2>
    <p style="color:#6b7280; font-size:.85rem; margin-top:-8px;">
        Pour créer un nouveau compte syndic, rendez-vous d'abord dans
        <a href="utilisateurs.php?form=ajouter">Gestion Utilisateurs</a>, puis assignez-le ici à une résidence.
    </p>
    <form method="post" action="syndics.php">
        <input type="hidden" name="csrf" value="<?php echo  e($jeton) ; ?>">
        <input type="hidden" name="id" value="<?php echo  e((string) ((isset($residenceAEditer['id']) ? $residenceAEditer['id'] : 0))) ; ?>">

        <div class="form-row">
            <div class="form-groupe">
                <label>Nom de la résidence</label>
                <input type="text" name="nom" class="form-control" required
                       value="<?php echo  e((isset($residenceAEditer['nom']) ? $residenceAEditer['nom'] : '')) ; ?>">
            </div>
            <div class="form-groupe">
                <label>Ville</label>
                <input type="text" name="ville" class="form-control"
                       value="<?php echo  e((isset($residenceAEditer['ville']) ? $residenceAEditer['ville'] : '')) ; ?>">
            </div>
        </div>

        <div class="form-groupe">
            <label>Adresse</label>
            <input type="text" name="adresse" class="form-control" required
                   value="<?php echo  e((isset($residenceAEditer['adresse']) ? $residenceAEditer['adresse'] : '')) ; ?>">
        </div>

        <div class="form-groupe">
            <label>Syndic gérant cette résidence</label>
            <select name="syndic_id" class="form-control">
                <option value="">— Aucun syndic assigné —</option>
                <?php foreach ($syndicsDisponibles as $s): ?>
                    <option value="<?php echo  (int) $s['id'] ; ?>"
                        <?php echo  ((int) ((isset($residenceAEditer['syndic_id']) ? $residenceAEditer['syndic_id'] : 0)) === (int) $s['id']) ? 'selected' : '' ; ?>>
                        <?php echo  e($s['prenom'] . ' ' . $s['nom']) ; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <button type="submit" class="btn btn-primaire"><?php echo icone('save'); ?> Enregistrer</button>
        <a href="syndics.php" class="btn btn-secondaire">Annuler</a>
    </form>
</div>
<?php endif; ?>

<div class="panneau">
    <div class="filtres-barre" style="justify-content:flex-end;">
        <a href="syndics.php?form=ajouter" class="btn btn-primaire"><?php echo icone('plus'); ?> Ajouter une résidence</a>
    </div>

    <?php if (!$residences): ?>
        <p class="vide">Aucune résidence enregistrée pour le moment.</p>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <div class="table-responsive"><table class="table-syndic">
        <thead>
        <tr><th>Résidence</th><th>Adresse</th><th>Ville</th><th>Syndic assigné</th><th>Appartements</th><th>Actions</th></tr>
        </thead>
        <tbody>
        <?php foreach ($residences as $r): ?>
            <tr>
                <td><strong><?php echo  e($r['nom']) ; ?></strong></td>
                <td><?php echo  e($r['adresse']) ; ?></td>
                <td><?php echo  e(($r['ville'] ? $r['ville'] : '—')) ; ?></td>
                <td>
                    <?php if ($r['syndic_id']): ?>
                        <?php echo  e($r['syndic_prenom'] . ' ' . $r['syndic_nom']) ; ?>
                        <?php if (!$r['syndic_actif']): ?>
                            <span class="badge-statut secondary">inactif</span>
                        <?php endif; ?>
                    <?php else: ?>
                        <span style="color:#9ca3af;">Non assigné</span>
                    <?php endif; ?>
                </td>
                <td><?php echo  (int) $r['nb_appartements'] ; ?></td>
                <td><a href="syndics.php?form=modifier&id=<?php echo  (int) $r['id'] ; ?>" class="btn btn-secondaire btn-petit">Modifier</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    </div>
    <?php endif; ?>
</div>

<?php require dirname(__FILE__) . '/../includes/footer.php'; ?>
