<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('SYNDIC'));
$pdo = getPDO();
$syndicId = (int) $utilisateur['id'];
$residenceIds = residencesDuSyndic($pdo, $syndicId);
$in = clauseIn($residenceIds, 'r');

$residences = $pdo->prepare("SELECT id, nom FROM residences WHERE id {$in['sql']} ORDER BY nom");
$residences->execute($in['params']);
$residences = $residences->fetchAll();

/* ---------------------------------------------------------------
 * Traitement POST : créer / modifier un appartement
 * --------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifierCSRF((isset($_POST['csrf']) ? $_POST['csrf'] : null))) {
        flash('danger', 'Jeton de sécurité invalide, veuillez réessayer.');
        rediriger('syndic/appartements.php');
    }

    $id            = (int) ((isset($_POST['id']) ? $_POST['id'] : 0));
    $residenceId   = (int) ((isset($_POST['residence_id']) ? $_POST['residence_id'] : 0));
    $numero        = trim((isset($_POST['numero']) ? $_POST['numero'] : ''));
    $etage         = trim((isset($_POST['etage']) ? $_POST['etage'] : ''));
    $superficie    = $_POST['superficie'] !== '' ? (float) $_POST['superficie'] : null;
    $pieces        = $_POST['nombre_pieces'] !== '' ? (int) $_POST['nombre_pieces'] : null;
    $cotisation    = (float) str_replace(',', '.', (isset($_POST['cotisation_mensuelle']) ? $_POST['cotisation_mensuelle'] : '0'));
    $proprietaireId = $_POST['proprietaire_id'] !== '' ? (int) $_POST['proprietaire_id'] : null;

    $erreurs = array();
    if (!in_array($residenceId, $residenceIds, true)) $erreurs[] = "Résidence invalide.";
    if ($numero === '') $erreurs[] = "Le numéro d'appartement est obligatoire.";
    if ($cotisation < 0) $erreurs[] = "La cotisation mensuelle doit être positive.";
    if ($proprietaireId !== null) {
        $idsAutorises = array();
        foreach (proprietairesDuPerimetre($pdo, $syndicId, $residenceIds) as $pp) { $idsAutorises[] = (int) $pp['id']; }
        if ($id > 0) {   // le propriétaire déjà affecté reste toujours autorisé (modification d'autres champs)
            $stCur = $pdo->prepare("SELECT proprietaire_id FROM appartements WHERE id = :id AND residence_id {$in['sql']}");
            $stCur->execute(array('id' => $id) + $in['params']);
            $cur = $stCur->fetchColumn();
            if ($cur) { $idsAutorises[] = (int) $cur; }
        }
        if (!in_array($proprietaireId, $idsAutorises, true)) $erreurs[] = "Propriétaire invalide.";
    }

    if ($erreurs) {
        flash('danger', implode(' ', $erreurs));
        rediriger('syndic/appartements.php?form=' . ($id ? 'modifier&id=' . $id : 'ajouter'));
    }

    if ($id > 0) {
        $stmt = $pdo->prepare(
            "UPDATE appartements SET residence_id=:rid, numero=:num, etage=:etage, superficie=:sup,
             nombre_pieces=:pieces, cotisation_mensuelle=:cot, proprietaire_id=:pid
             WHERE id=:id AND residence_id {$in['sql']}"
        );
        $stmt->execute(array(
            'rid' => $residenceId, 'num' => $numero, 'etage' => $etage, 'sup' => $superficie,
            'pieces' => $pieces, 'cot' => $cotisation, 'pid' => $proprietaireId, 'id' => $id,
        ) + $in['params']);
        flash('success', "L'appartement {$numero} a été mis à jour.");
    } else {
        $stmt = $pdo->prepare(
            "INSERT INTO appartements (residence_id, numero, etage, superficie, nombre_pieces, cotisation_mensuelle, proprietaire_id)
             VALUES (:rid, :num, :etage, :sup, :pieces, :cot, :pid)"
        );
        $stmt->execute(array(
            'rid' => $residenceId, 'num' => $numero, 'etage' => $etage, 'sup' => $superficie,
            'pieces' => $pieces, 'cot' => $cotisation, 'pid' => $proprietaireId,
        ));
        flash('success', "L'appartement {$numero} a été créé.");
    }

    rediriger('syndic/appartements.php');
}

/* ---------------------------------------------------------------
 * Recherche multicritère + liste
 * --------------------------------------------------------------- */
$recherche = trim((isset($_GET['q']) ? $_GET['q'] : ''));

$sql = "SELECT a.*, r.nom AS residence_nom, u.nom AS prop_nom, u.prenom AS prop_prenom
        FROM appartements a
        JOIN residences r ON r.id = a.residence_id
        LEFT JOIN utilisateurs u ON u.id = a.proprietaire_id
        WHERE a.residence_id {$in['sql']}";
$params = $in['params'];
if ($recherche !== '') {
    $sql .= " AND (a.numero LIKE :q OR r.nom LIKE :q OR u.nom LIKE :q OR u.prenom LIKE :q)";
    $params['q'] = '%' . $recherche . '%';
}
$sql .= " ORDER BY r.nom, a.numero";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$appartements = $stmt->fetchAll();

// Propriétaires disponibles pour affectation (rôle PROPRIETAIRE actifs)
$proprietaires = proprietairesDuPerimetre($pdo, $syndicId, $residenceIds);

$formulaireOuvert = (isset($_GET['form']) ? $_GET['form'] : null);
$appartementAEditer = null;
if ($formulaireOuvert === 'modifier' && !empty($_GET['id'])) {
    $stmt = $pdo->prepare("SELECT * FROM appartements WHERE id = :id AND residence_id {$in['sql']}");
    $stmt->execute(array('id' => (int) $_GET['id']) + $in['params']);
    $appartementAEditer = $stmt->fetch();
    if (!$appartementAEditer) $formulaireOuvert = null;
}

$jeton = jetonCSRF();
$titrePage = 'Appartements';
$filAriane = 'Espace Syndic / Gestion des Appartements';
$pageActive = 'appartements';
require dirname(__FILE__) . '/../includes/header.php';
?>

<?php if (!$residences): ?>
    <div class="panneau"><p class="vide">Aucune résidence ne vous est assignée. Contactez l'administrateur.</p></div>
<?php else: ?>

<?php if ($formulaireOuvert === 'ajouter' || $formulaireOuvert === 'modifier'): ?>
<div class="panneau">
    <h2><?php echo  $formulaireOuvert === 'ajouter' ? 'Ajouter un appartement' : 'Modifier l\'appartement ' . e($appartementAEditer['numero']) ; ?></h2>
    <form method="post" action="appartements.php">
        <input type="hidden" name="csrf" value="<?php echo  e($jeton) ; ?>">
        <input type="hidden" name="id" value="<?php echo  e((string) ((isset($appartementAEditer['id']) ? $appartementAEditer['id'] : 0))) ; ?>">

        <div class="form-row">
            <div class="form-groupe">
                <label>Résidence</label>
                <select name="residence_id" class="form-control" required>
                    <?php foreach ($residences as $r): ?>
                        <option value="<?php echo  (int) $r['id'] ; ?>" <?php echo  ((int) ((isset($appartementAEditer['residence_id']) ? $appartementAEditer['residence_id'] : 0)) === (int) $r['id']) ? 'selected' : '' ; ?>>
                            <?php echo  e($r['nom']) ; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-groupe">
                <label>Numéro</label>
                <input type="text" name="numero" class="form-control" required value="<?php echo  e((isset($appartementAEditer['numero']) ? $appartementAEditer['numero'] : '')) ; ?>">
            </div>
            <div class="form-groupe">
                <label>Étage</label>
                <input type="text" name="etage" class="form-control" value="<?php echo  e((isset($appartementAEditer['etage']) ? $appartementAEditer['etage'] : '')) ; ?>">
            </div>
        </div>

        <div class="form-row">
            <div class="form-groupe">
                <label>Superficie (m²)</label>
                <input type="number" step="0.01" name="superficie" class="form-control" value="<?php echo  e((string) ((isset($appartementAEditer['superficie']) ? $appartementAEditer['superficie'] : ''))) ; ?>">
            </div>
            <div class="form-groupe">
                <label>Nombre de pièces</label>
                <input type="number" name="nombre_pieces" class="form-control" value="<?php echo  e((string) ((isset($appartementAEditer['nombre_pieces']) ? $appartementAEditer['nombre_pieces'] : ''))) ; ?>">
            </div>
            <div class="form-groupe">
                <label>Cotisation mensuelle (DH)</label>
                <input type="number" step="0.01" name="cotisation_mensuelle" class="form-control" required
                       value="<?php echo  e((string) ((isset($appartementAEditer['cotisation_mensuelle']) ? $appartementAEditer['cotisation_mensuelle'] : '0'))) ; ?>">
            </div>
        </div>

        <div class="form-groupe">
            <label>Propriétaire affecté</label>
            <select name="proprietaire_id" class="form-control">
                <option value="">— Aucun —</option>
                <?php foreach ($proprietaires as $p): ?>
                    <option value="<?php echo  (int) $p['id'] ; ?>" <?php echo  ((int) ((isset($appartementAEditer['proprietaire_id']) ? $appartementAEditer['proprietaire_id'] : 0)) === (int) $p['id']) ? 'selected' : '' ; ?>>
                        <?php echo  e($p['prenom'] . ' ' . $p['nom']) ; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <button type="submit" class="btn btn-primaire"><?php echo icone('save'); ?> Enregistrer</button>
        <a href="appartements.php" class="btn btn-secondaire">Annuler</a>
    </form>
</div>
<?php endif; ?>

<div class="panneau">
    <div class="filtres-barre" style="justify-content:space-between;">
        <form method="get" class="form-recherche">
            <input type="text" name="q" class="form-control" placeholder="Rechercher (n°, résidence, propriétaire)…"
                   value="<?php echo  e($recherche) ; ?>" >
            <button type="submit" class="btn btn-secondaire"><?php echo icone('search'); ?> Rechercher</button>
        </form>
        <a href="appartements.php?form=ajouter" class="btn btn-primaire"><?php echo icone('plus'); ?> Ajouter un appartement</a>
    </div>

    <?php if (!$appartements): ?>
        <p class="vide">Aucun appartement trouvé.</p>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <div class="table-responsive"><table class="table-syndic">
        <thead><tr><th>Résidence</th><th>N°</th><th>Étage</th><th>Superficie</th><th>Cotisation/mois</th><th>Propriétaire</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($appartements as $a): ?>
            <tr>
                <td><?php echo  e($a['residence_nom']) ; ?></td>
                <td><strong><?php echo  e($a['numero']) ; ?></strong></td>
                <td><?php echo  e(($a['etage'] ? $a['etage'] : '—')) ; ?></td>
                <td><?php echo  $a['superficie'] ? e($a['superficie']) . ' m²' : '—' ; ?></td>
                <td><?php echo  formaterMontant($a['cotisation_mensuelle']) ; ?></td>
                <td><?php echo  $a['prop_nom'] ? e($a['prop_prenom'] . ' ' . $a['prop_nom']) : '<span style="color:#9ca3af;">Vacant</span>' ; ?></td>
                <td><a href="appartements.php?form=modifier&id=<?php echo  (int) $a['id'] ; ?>" class="btn btn-secondaire btn-petit">Modifier</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php require dirname(__FILE__) . '/../includes/footer.php'; ?>
