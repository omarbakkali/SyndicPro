<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('SYNDIC'));
$pdo = getPDO();

if (!tableExiste($pdo, 'depenses') && !(migrerBaseSiPossible($pdo) && tableExiste($pdo, 'depenses'))) {
    $titrePage = 'Dépenses & Charges';
    $filAriane = 'Espace Syndic / Comptabilité / Dépenses';
    $pageActive = 'depenses';
    require dirname(__FILE__) . '/../includes/header.php';
    echo messageModuleNonActive('Dépenses & Charges');
    require dirname(__FILE__) . '/../includes/footer.php';
    exit;
}
$syndicId = (int) $utilisateur['id'];
$residenceIds = residencesDuSyndic($pdo, $syndicId);
$in = clauseIn($residenceIds, 'r');
$categories = categoriesDepenses();
$modes = modesPaiementLibelles();

/* ---------------- Traitement POST ---------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifierCSRF(isset($_POST['csrf']) ? $_POST['csrf'] : null)) {
        flash('danger', 'Session expirée. Veuillez réessayer.');
        rediriger('syndic/depenses.php');
    }
    $action = isset($_POST['action']) ? $_POST['action'] : 'ajouter';
    $id = (int) (isset($_POST['depense_id']) ? $_POST['depense_id'] : 0);

    if ($action === 'supprimer') {
        $st = $pdo->prepare("SELECT libelle, montant, justificatif FROM depenses
                             WHERE id = :id AND residence_id {$in['sql']}");
        $st->execute(array_merge(array('id' => $id), $in['params']));
        $d = $st->fetch();
        if ($d) {
            $st = $pdo->prepare("DELETE FROM depenses WHERE id = :id AND residence_id {$in['sql']}");
            $st->execute(array_merge(array('id' => $id), $in['params']));
            if ($d['justificatif']) {
                @unlink(dirname(__FILE__) . '/../uploads/depenses/' . basename($d['justificatif']));
            }
            journaliser('DEPENSE_SUPPRIMEE', $d['libelle'] . ' — ' . formaterMontant($d['montant']));
            flash('success', 'La dépense a été supprimée.');
        }
        rediriger('syndic/depenses.php');
    }

    $rid = (int) (isset($_POST['residence_id']) ? $_POST['residence_id'] : 0);
    $categorie = isset($_POST['categorie']) ? $_POST['categorie'] : 'AUTRE';
    $libelle = trim(isset($_POST['libelle']) ? $_POST['libelle'] : '');
    $fournisseur = trim(isset($_POST['fournisseur']) ? $_POST['fournisseur'] : '');
    $montantBrut = str_replace(array(' ', "\xC2\xA0"), '', isset($_POST['montant']) ? $_POST['montant'] : '0');
    $montant = is_numeric(str_replace(',', '.', $montantBrut)) ? round((float) str_replace(',', '.', $montantBrut), 2) : 0;
    $dateDepense = isset($_POST['date_depense']) ? $_POST['date_depense'] : '';
    $mode = isset($_POST['mode_paiement']) ? $_POST['mode_paiement'] : 'VIREMENT';
    $reference = trim(isset($_POST['reference']) ? $_POST['reference'] : '');

    $dateOk = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateDepense) && strtotime($dateDepense) !== false;
    if (!isset($categories[$categorie])) { $categorie = 'AUTRE'; }
    if (!isset($modes[$mode])) { $mode = 'VIREMENT'; }

    if (!in_array($rid, $residenceIds) || $libelle === '' || $montant <= 0 || !$dateOk) {
        flash('danger', 'Veuillez choisir une résidence et renseigner un libellé, un montant positif et une date valide.');
        rediriger('syndic/depenses.php' . ($action === 'modifier' ? '?modifier=' . $id : ''));
    }

    $erreurFichier = '';
    $fichier = enregistrerJustificatif('justificatif', 'uploads/depenses', $erreurFichier);
    if ($erreurFichier !== '') {
        flash('danger', $erreurFichier);
        rediriger('syndic/depenses.php' . ($action === 'modifier' ? '?modifier=' . $id : ''));
    }

    if ($action === 'modifier') {
        $st = $pdo->prepare("SELECT justificatif FROM depenses WHERE id = :id AND residence_id {$in['sql']}");
        $st->execute(array_merge(array('id' => $id), $in['params']));
        $ancien = $st->fetch();
        if ($ancien) {
            $nomFichier = $fichier !== null ? $fichier : $ancien['justificatif'];
            $st = $pdo->prepare("UPDATE depenses SET residence_id=:r, categorie=:c, libelle=:l, fournisseur=:f,
                                 montant=:m, date_depense=:d, mode_paiement=:mode, reference=:ref, justificatif=:j
                                 WHERE id=:id");
            $st->execute(array('r' => $rid, 'c' => $categorie, 'l' => $libelle,
                'f' => $fournisseur !== '' ? $fournisseur : null, 'm' => $montant, 'd' => $dateDepense,
                'mode' => $mode, 'ref' => $reference !== '' ? $reference : null, 'j' => $nomFichier, 'id' => $id));
            if ($fichier !== null && $ancien['justificatif']) {
                @unlink(dirname(__FILE__) . '/../uploads/depenses/' . basename($ancien['justificatif']));
            }
            journaliser('DEPENSE_MODIFIEE', $libelle . ' — ' . formaterMontant($montant));
            flash('success', 'La dépense a été mise à jour.');
        }
    } else {
        $st = $pdo->prepare("INSERT INTO depenses (residence_id, categorie, libelle, fournisseur, montant, date_depense,
                             mode_paiement, reference, justificatif, enregistre_par)
                             VALUES (:r, :c, :l, :f, :m, :d, :mode, :ref, :j, :u)");
        $st->execute(array('r' => $rid, 'c' => $categorie, 'l' => $libelle,
            'f' => $fournisseur !== '' ? $fournisseur : null, 'm' => $montant, 'd' => $dateDepense,
            'mode' => $mode, 'ref' => $reference !== '' ? $reference : null, 'j' => $fichier, 'u' => $syndicId));
        journaliser('DEPENSE_AJOUTEE', $libelle . ' — ' . formaterMontant($montant));
        flash('success', 'Dépense enregistrée : ' . formaterMontant($montant) . '.');
    }
    rediriger('syndic/depenses.php');
}

/* ---------------- Filtres ---------------- */
$annee = (int) (isset($_GET['annee']) && $_GET['annee'] !== '' ? $_GET['annee'] : date('Y'));
$filtreRes = isset($_GET['residence_id']) ? (int) $_GET['residence_id'] : 0;
$filtreCat = isset($_GET['categorie']) && isset($categories[$_GET['categorie']]) ? $_GET['categorie'] : '';
$recherche = trim(isset($_GET['q']) ? $_GET['q'] : '');

$sql = "SELECT d.*, r.nom AS residence_nom FROM depenses d JOIN residences r ON r.id = d.residence_id
        WHERE d.residence_id {$in['sql']} AND YEAR(d.date_depense) = :annee";
$params = array_merge($in['params'], array('annee' => $annee));
if ($filtreRes > 0) { $sql .= " AND d.residence_id = :res"; $params['res'] = $filtreRes; }
if ($filtreCat !== '') { $sql .= " AND d.categorie = :cat"; $params['cat'] = $filtreCat; }
if ($recherche !== '') {
    $sql .= " AND (d.libelle LIKE :q1 OR d.fournisseur LIKE :q2 OR d.reference LIKE :q3)";
    $params['q1'] = $params['q2'] = $params['q3'] = '%' . $recherche . '%';
}
$sql .= " ORDER BY d.date_depense DESC, d.id DESC";
$st = $pdo->prepare($sql);
$st->execute($params);
$depenses = $st->fetchAll();

/* ---------------- Export CSV ---------------- */
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $lignes = array();
    foreach ($depenses as $d) {
        $lignes[] = array(fmtDate($d['date_depense'], 'd/m/Y'), $d['residence_nom'], $categories[$d['categorie']],
            $d['libelle'], $d['fournisseur'], number_format((float) $d['montant'], 2, ',', ''),
            $modes[$d['mode_paiement']], $d['reference']);
    }
    journaliser('EXPORT_CSV', 'Dépenses ' . $annee);
    telechargerCsv('depenses_' . $annee . '.csv',
        array('Date', 'Résidence', 'Catégorie', 'Libellé', 'Fournisseur', 'Montant (DH)', 'Mode', 'Référence'), $lignes);
}

$total = 0.0;
$parCategorie = array();
foreach ($depenses as $d) {
    $total += (float) $d['montant'];
    $k = $d['categorie'];
    $parCategorie[$k] = (isset($parCategorie[$k]) ? $parCategorie[$k] : 0) + (float) $d['montant'];
}
arsort($parCategorie);

$edit = null;
if (!empty($_GET['modifier'])) {
    $st = $pdo->prepare("SELECT * FROM depenses WHERE id = :id AND residence_id {$in['sql']}");
    $st->execute(array_merge(array('id' => (int) $_GET['modifier']), $in['params']));
    $edit = $st->fetch();
}
$stRes = $pdo->prepare("SELECT id, nom FROM residences WHERE syndic_id = :sid ORDER BY nom");
$stRes->execute(array('sid' => $syndicId));
$residences = $stRes->fetchAll();

$jeton = jetonCSRF();
$titrePage = 'Dépenses & Charges';
$filAriane = 'Espace Syndic / Comptabilité / Dépenses';
$pageActive = 'depenses';
require dirname(__FILE__) . '/../includes/header.php';
$qs = http_build_query(array('annee' => $annee, 'residence_id' => $filtreRes ? $filtreRes : '', 'categorie' => $filtreCat, 'q' => $recherche));
?>

<div class="grille-indicateurs">
    <div class="carte-indicateur accent-rouge">
        <div class="valeur"><?php echo formaterMontant($total); ?></div>
        <div class="libelle">Total des dépenses <?php echo (int) $annee; ?></div>
    </div>
    <div class="carte-indicateur">
        <div class="valeur"><?php echo count($depenses); ?></div>
        <div class="libelle">Opération(s) enregistrée(s)</div>
    </div>
    <div class="carte-indicateur accent-orange">
        <div class="valeur"><?php echo $parCategorie ? e($categories[key($parCategorie)]) : '—'; ?></div>
        <div class="libelle">Premier poste de dépense</div>
    </div>
</div>

<?php if ($parCategorie): ?>
<div class="panneau">
    <h2>Répartition par catégorie</h2>
    <?php foreach ($parCategorie as $cat => $val): $pct = pourcentage($val, $total); ?>
        <div class="ligne-repartition">
            <span class="rep-nom"><?php echo e($categories[$cat]); ?></span>
            <?php echo barreProgression($pct); ?>
            <span class="rep-val"><?php echo formaterMontant($val); ?> <small>(<?php echo $pct; ?> %)</small></span>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="panneau">
    <h2><?php echo $edit ? icone('edit') . ' Modifier une dépense' : icone('plus') . ' Enregistrer une dépense'; ?></h2>
    <?php if (!$residences): ?>
        <p class="vide">Aucune résidence ne vous est assignée.</p>
    <?php else: ?>
    <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?php echo e($jeton); ?>">
        <input type="hidden" name="action" value="<?php echo $edit ? 'modifier' : 'ajouter'; ?>">
        <?php if ($edit): ?><input type="hidden" name="depense_id" value="<?php echo (int) $edit['id']; ?>"><?php endif; ?>
        <div class="form-row">
            <div class="form-groupe">
                <label>Résidence</label>
                <select name="residence_id" class="form-control" required>
                    <?php foreach ($residences as $r): ?>
                        <option value="<?php echo (int) $r['id']; ?>" <?php echo ($edit && (int) $edit['residence_id'] === (int) $r['id']) ? 'selected' : ''; ?>><?php echo e($r['nom']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-groupe">
                <label>Catégorie</label>
                <select name="categorie" class="form-control">
                    <?php foreach ($categories as $k => $v): ?>
                        <option value="<?php echo e($k); ?>" <?php echo ($edit && $edit['categorie'] === $k) ? 'selected' : ''; ?>><?php echo e($v); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-groupe">
                <label>Date</label>
                <input type="date" name="date_depense" class="form-control" required value="<?php echo e($edit ? $edit['date_depense'] : date('Y-m-d')); ?>">
            </div>
        </div>
        <div class="form-row">
            <div class="form-groupe">
                <label>Libellé</label>
                <input name="libelle" class="form-control" maxlength="180" required placeholder="Ex. Entretien des parties communes" value="<?php echo e($edit ? $edit['libelle'] : ''); ?>">
            </div>
            <div class="form-groupe">
                <label>Fournisseur / prestataire</label>
                <input name="fournisseur" class="form-control" maxlength="150" value="<?php echo e($edit ? $edit['fournisseur'] : ''); ?>">
            </div>
        </div>
        <div class="form-row">
            <div class="form-groupe">
                <label>Montant (DH)</label>
                <input type="number" step="0.01" min="0.01" name="montant" class="form-control" required value="<?php echo e($edit ? $edit['montant'] : ''); ?>">
            </div>
            <div class="form-groupe">
                <label>Mode de règlement</label>
                <select name="mode_paiement" class="form-control">
                    <?php foreach ($modes as $k => $v): ?>
                        <option value="<?php echo e($k); ?>" <?php echo ($edit && $edit['mode_paiement'] === $k) ? 'selected' : ''; ?>><?php echo e($v); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-groupe">
                <label>N° de facture / chèque</label>
                <input name="reference" class="form-control" maxlength="80" value="<?php echo e($edit ? $edit['reference'] : ''); ?>">
            </div>
        </div>
        <div class="form-groupe">
            <label>Justificatif (facture — JPG, PNG ou PDF, 5 Mo max.)<?php echo ($edit && $edit['justificatif']) ? ' · un fichier est déjà joint, en choisir un autre le remplace' : ''; ?></label>
            <input type="file" name="justificatif" class="form-control" accept=".jpg,.jpeg,.png,.pdf">
        </div>
        <button type="submit" class="btn btn-primaire"><?php echo $edit ? 'Enregistrer les modifications' : 'Enregistrer la dépense'; ?></button>
        <?php if ($edit): ?><a href="depenses.php" class="btn btn-secondaire">Annuler</a><?php endif; ?>
    </form>
    <?php endif; ?>
</div>

<div class="panneau">
    <form method="get" class="filtres-barre">
        <div class="form-groupe" style="margin-bottom:0;">
            <label>Année</label>
            <input type="number" name="annee" class="form-control" style="width:100px;" value="<?php echo (int) $annee; ?>">
        </div>
        <div class="form-groupe" style="margin-bottom:0;">
            <label>Résidence</label>
            <select name="residence_id" class="form-control">
                <option value="">Toutes</option>
                <?php foreach ($residences as $r): ?>
                    <option value="<?php echo (int) $r['id']; ?>" <?php echo $filtreRes === (int) $r['id'] ? 'selected' : ''; ?>><?php echo e($r['nom']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-groupe" style="margin-bottom:0;">
            <label>Catégorie</label>
            <select name="categorie" class="form-control">
                <option value="">Toutes</option>
                <?php foreach ($categories as $k => $v): ?>
                    <option value="<?php echo e($k); ?>" <?php echo $filtreCat === $k ? 'selected' : ''; ?>><?php echo e($v); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-groupe" style="margin-bottom:0;">
            <label>Recherche</label>
            <input name="q" class="form-control" placeholder="Libellé, fournisseur, réf." value="<?php echo e($recherche); ?>">
        </div>
        <button type="submit" class="btn btn-secondaire"><?php echo icone('search'); ?> Filtrer</button>
        <a href="depenses.php" class="btn btn-secondaire">Réinitialiser</a>
        <a href="depenses.php?<?php echo e($qs); ?>&amp;export=csv" class="btn btn-primaire"><?php echo icone('download'); ?> Export CSV</a>
    </form>
</div>

<div class="panneau">
    <h2>Journal des dépenses</h2>
    <?php if (!$depenses): ?>
        <p class="vide">Aucune dépense pour ces critères.</p>
    <?php else: ?>
    <div class="table-responsive">
    <table class="table-syndic">
        <thead><tr><th>Date</th><th>Résidence</th><th>Catégorie</th><th>Libellé / fournisseur</th><th>Montant</th><th>Règlement</th><th>Pièce</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($depenses as $d): ?>
            <tr>
                <td><?php echo e(fmtDate($d['date_depense'], 'd/m/Y')); ?></td>
                <td><?php echo e($d['residence_nom']); ?></td>
                <td><span class="badge-statut secondary"><?php echo e($categories[$d['categorie']]); ?></span></td>
                <td><strong><?php echo e($d['libelle']); ?></strong><?php echo $d['fournisseur'] ? '<br><small>' . e($d['fournisseur']) . '</small>' : ''; ?></td>
                <td><strong style="color:#b91c1c;"><?php echo formaterMontant($d['montant']); ?></strong></td>
                <td><?php echo e($modes[$d['mode_paiement']]); ?><?php echo $d['reference'] ? '<br><small>' . e($d['reference']) . '</small>' : ''; ?></td>
                <td><?php if ($d['justificatif']): ?><a target="_blank" rel="noopener" href="../telecharger.php?type=depense&amp;id=<?php echo (int) $d['id']; ?>">Voir</a><?php else: ?>—<?php endif; ?></td>
                <td>
                    <div class="announcement-actions">
                        <a href="depenses.php?modifier=<?php echo (int) $d['id']; ?>" class="btn btn-secondaire btn-petit">Modifier</a>
                        <form method="post" onsubmit="return confirm('Supprimer cette dépense ?');">
                            <input type="hidden" name="csrf" value="<?php echo e($jeton); ?>">
                            <input type="hidden" name="action" value="supprimer">
                            <input type="hidden" name="depense_id" value="<?php echo (int) $d['id']; ?>">
                            <button class="btn btn-danger btn-petit" type="submit">Supprimer</button>
                        </form>
                    </div>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<?php require dirname(__FILE__) . '/../includes/footer.php'; ?>
