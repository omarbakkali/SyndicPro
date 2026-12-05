<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('SYNDIC'));
$pdo = getPDO();
$syndicId = (int) $utilisateur['id'];
$residenceIds = residencesDuSyndic($pdo, $syndicId);
$in = clauseIn($residenceIds, 'r');

$modesPaiement = array('ESPECES' => 'Espèces', 'CHEQUE' => 'Chèque', 'VIREMENT' => 'Virement', 'CARTE' => 'Carte');

/* ---------------------------------------------------------------
 * Traitement POST
 * --------------------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifierCSRF((isset($_POST['csrf']) ? $_POST['csrf'] : null))) {
        flash('danger', 'Jeton de sécurité invalide, veuillez réessayer.');
        rediriger('syndic/cotisations.php');
    }

    $action = (isset($_POST['action']) ? $_POST['action'] : '');

    // ---- Génération des appels de cotisations mensuels ----
    if ($action === 'generer_appels') {
        $mois = (int) (isset($_POST['mois']) ? $_POST['mois'] : date('n'));
        $annee = (int) (isset($_POST['annee']) ? $_POST['annee'] : date('Y'));

        $stmtApparts = $pdo->prepare("SELECT id, cotisation_mensuelle FROM appartements WHERE residence_id {$in['sql']}");
        $stmtApparts->execute($in['params']);
        $apparts = $stmtApparts->fetchAll();

        $stmtExiste = $pdo->prepare("SELECT id FROM cotisations WHERE appartement_id = :aid AND mois = :m AND annee = :a");
        $stmtInsert = $pdo->prepare("INSERT INTO cotisations (appartement_id, mois, annee, montant_du) VALUES (:aid, :m, :a, :montant)");

        $nbCrees = 0;
        foreach ($apparts as $ap) {
            $stmtExiste->execute(array('aid' => $ap['id'], 'm' => $mois, 'a' => $annee));
            if (!$stmtExiste->fetch()) {
                $stmtInsert->execute(array('aid' => $ap['id'], 'm' => $mois, 'a' => $annee, 'montant' => $ap['cotisation_mensuelle']));
                $nbCrees++;
            }
        }

        flash($nbCrees > 0 ? 'success' : 'info',
            $nbCrees > 0
                ? "{$nbCrees} appel(s) de cotisation généré(s) pour " . nomMois($mois) . " {$annee}."
                : "Les appels de cotisation pour " . nomMois($mois) . " {$annee} existaient déjà.");

        journaliser('APPELS_GENERES', $nbCrees . ' appel(s) — ' . nomMois($mois) . ' ' . $annee);
        rediriger("syndic/cotisations.php?mois={$mois}&annee={$annee}");
    }

    // ---- Enregistrement d'un règlement (paiement, éventuellement partiel) ----
    if ($action === 'enregistrer_paiement') {
        $cotisationId = (int) ((isset($_POST['cotisation_id']) ? $_POST['cotisation_id'] : 0));
        $montant = (float) str_replace(',', '.', (isset($_POST['montant_paye']) ? $_POST['montant_paye'] : '0'));
        $datePaiement = isset($_POST['date_paiement']) ? $_POST['date_paiement'] : date('Y-m-d');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $datePaiement) || strtotime($datePaiement) === false) {
            $datePaiement = date('Y-m-d');
        }
        $mode = (isset($_POST['mode_paiement']) ? $_POST['mode_paiement'] : 'ESPECES');
        $reference = trim((isset($_POST['reference']) ? $_POST['reference'] : ''));

        // Vérifie que la cotisation appartient bien au périmètre du syndic
        $stmt = $pdo->prepare(
            "SELECT c.id, c.montant_du, c.mois, c.annee,
                    COALESCE((SELECT SUM(montant_paye) FROM paiements WHERE cotisation_id = c.id), 0) AS deja_paye
             FROM cotisations c
             JOIN appartements a ON a.id = c.appartement_id
             WHERE c.id = :id AND a.residence_id {$in['sql']}"
        );
        $stmt->execute(array('id' => $cotisationId) + $in['params']);
        $cotisation = $stmt->fetch();

        if (!$cotisation) {
            flash('danger', 'Cotisation introuvable.');
            rediriger('syndic/cotisations.php');
        }

        $reste = (float) $cotisation['montant_du'] - (float) $cotisation['deja_paye'];

        if ($montant <= 0) {
            flash('danger', 'Le montant du paiement doit être positif.');
            rediriger('syndic/cotisations.php?payer=' . $cotisationId);
        }
        if ($montant > $reste + 0.01) {
            flash('danger', 'Le montant saisi (' . formaterMontant($montant) . ') dépasse le reste à payer (' . formaterMontant($reste) . ').');
            rediriger('syndic/cotisations.php?payer=' . $cotisationId);
        }
        if (!in_array($mode, array_keys($modesPaiement), true)) {
            $mode = 'ESPECES';
        }
        if ($reference === '') {
            $reference = genererReference((int) $cotisation['mois'], (int) $cotisation['annee'], $cotisationId);
        }

        $stmt = $pdo->prepare(
            "INSERT INTO paiements (cotisation_id, montant_paye, date_paiement, mode_paiement, reference, enregistre_par)
             VALUES (:cid, :montant, :date, :mode, :ref, :syndic)"
        );
        $stmt->execute(array(
            'cid' => $cotisationId, 'montant' => $montant, 'date' => $datePaiement,
            'mode' => $mode, 'ref' => $reference, 'syndic' => $syndicId,
        ));

        journaliser('PAIEMENT_ENREGISTRE', formaterMontant($montant) . ' — réf. ' . $reference);
        flash('success', 'Paiement de ' . formaterMontant($montant) . ' enregistré (réf. ' . $reference . ').');
        rediriger("syndic/cotisations.php?mois={$cotisation['mois']}&annee={$cotisation['annee']}");
    }
}

/* ---------------------------------------------------------------
 * Affichage : liste des cotisations du mois/année sélectionné
 * --------------------------------------------------------------- */
$mois = (int) (isset($_GET['mois']) ? $_GET['mois'] : date('n'));
$annee = (int) (isset($_GET['annee']) ? $_GET['annee'] : date('Y'));

$stmt = $pdo->prepare(
    "SELECT c.id, c.montant_du, c.mois, c.annee, a.numero, a.id AS appartement_id,
            r.nom AS residence_nom, u.nom AS prop_nom, u.prenom AS prop_prenom,
            COALESCE(SUM(p.montant_paye), 0) AS total_paye
     FROM cotisations c
     JOIN appartements a ON a.id = c.appartement_id
     JOIN residences r ON r.id = a.residence_id
     LEFT JOIN utilisateurs u ON u.id = a.proprietaire_id
     LEFT JOIN paiements p ON p.cotisation_id = c.id
     WHERE a.residence_id {$in['sql']} AND c.mois = :mois AND c.annee = :annee
     GROUP BY c.id
     ORDER BY r.nom, a.numero"
);
$stmt->execute($in['params'] + array('mois' => $mois, 'annee' => $annee));
$cotisations = $stmt->fetchAll();

// Formulaire de paiement ouvert ?
$cotisationAPayer = null;
if (!empty($_GET['payer'])) {
    foreach ($cotisations as $c) {
        if ((int) $c['id'] === (int) $_GET['payer']) { $cotisationAPayer = $c; break; }
    }
}

$jeton = jetonCSRF();
$titrePage = 'Cotisations & Paiements';
$filAriane = 'Espace Syndic / Module Comptabilité - Recouvrement';
$pageActive = 'cotisations';
require dirname(__FILE__) . '/../includes/header.php';
?>

<div class="panneau">
    <h2>Générer les appels de cotisations mensuels</h2>
    <form method="post" action="cotisations.php" style="display:flex; gap:10px; align-items:end; flex-wrap:wrap;">
        <input type="hidden" name="csrf" value="<?php echo  e($jeton) ; ?>">
        <input type="hidden" name="action" value="generer_appels">
        <div class="form-groupe" style="margin-bottom:0;">
            <label>Mois</label>
            <select name="mois" class="form-control">
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?php echo  $m ; ?>" <?php echo  $m === $mois ? 'selected' : '' ; ?>><?php echo  nomMois($m) ; ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div class="form-groupe" style="margin-bottom:0;">
            <label>Année</label>
            <input type="number" name="annee" class="form-control" style="width:110px;" value="<?php echo  $annee ; ?>">
        </div>
        <button type="submit" class="btn btn-primaire"><?php echo icone('receipt'); ?> Générer les appels</button>
    </form>
</div>

<?php if ($cotisationAPayer): ?>
<div class="panneau">
    <?php
        $reste = (float) $cotisationAPayer['montant_du'] - (float) $cotisationAPayer['total_paye'];
    ?>
    <h2>Enregistrer un règlement — Appt <?php echo  e($cotisationAPayer['numero']) ; ?>
        (<?php echo  e($cotisationAPayer['prop_prenom'] . ' ' . $cotisationAPayer['prop_nom']) ; ?>)</h2>
    <p style="color:#4b5563;">
        Montant dû : <strong><?php echo  formaterMontant($cotisationAPayer['montant_du']) ; ?></strong> —
        Déjà payé : <strong><?php echo  formaterMontant($cotisationAPayer['total_paye']) ; ?></strong> —
        Reste à payer : <strong style="color:#dc2626;"><?php echo  formaterMontant($reste) ; ?></strong>
    </p>
    <form method="post" action="cotisations.php">
        <input type="hidden" name="csrf" value="<?php echo  e($jeton) ; ?>">
        <input type="hidden" name="action" value="enregistrer_paiement">
        <input type="hidden" name="cotisation_id" value="<?php echo  (int) $cotisationAPayer['id'] ; ?>">
        <div class="form-row">
            <div class="form-groupe">
                <label>Montant réglé (DH)</label>
                <input type="number" step="0.01" max="<?php echo  $reste ; ?>" name="montant_paye" class="form-control" required value="<?php echo  $reste ; ?>">
            </div>
            <div class="form-groupe">
                <label>Date du paiement</label>
                <input type="date" name="date_paiement" class="form-control" required value="<?php echo  date('Y-m-d') ; ?>">
            </div>
            <div class="form-groupe">
                <label>Mode de paiement</label>
                <select name="mode_paiement" class="form-control">
                    <?php foreach ($modesPaiement as $k => $v): ?>
                        <option value="<?php echo  $k ; ?>"><?php echo  $v ; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-groupe">
                <label>Référence (optionnel)</label>
                <input type="text" name="reference" class="form-control" placeholder="Générée automatiquement si vide">
            </div>
        </div>
        <button type="submit" class="btn btn-succes"><?php echo icone('check'); ?> Valider le règlement</button>
        <a href="cotisations.php?mois=<?php echo  $mois ; ?>&annee=<?php echo  $annee ; ?>" class="btn btn-secondaire">Annuler</a>
    </form>
</div>
<?php endif; ?>

<div class="panneau">
    <div class="filtres-barre">
        <form method="get" style="display:flex; gap:10px; align-items:end;">
            <div class="form-groupe" style="margin-bottom:0;">
                <label>Mois</label>
                <select name="mois" class="form-control" onchange="this.form.submit()">
                    <?php for ($m = 1; $m <= 12; $m++): ?>
                        <option value="<?php echo  $m ; ?>" <?php echo  $m === $mois ? 'selected' : '' ; ?>><?php echo  nomMois($m) ; ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="form-groupe" style="margin-bottom:0;">
                <label>Année</label>
                <input type="number" name="annee" class="form-control" style="width:110px;" value="<?php echo  $annee ; ?>" onchange="this.form.submit()">
            </div>
        </form>
    </div>

    <h2>Cotisations — <?php echo  nomMois($mois) ; ?> <?php echo  $annee ; ?></h2>

    <?php if (!$cotisations): ?>
        <p class="vide">Aucun appel de cotisation généré pour cette période. Utilisez le bouton « Générer les appels » ci-dessus.</p>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <div class="table-responsive"><table class="table-syndic">
        <thead><tr><th>Résidence</th><th>Appt</th><th>Copropriétaire</th><th>Montant dû</th><th>Payé</th><th>Reste</th><th>Statut</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($cotisations as $c):
            $statut = statutCotisation((float) $c['montant_du'], (float) $c['total_paye']);
        ?>
            <tr>
                <td><?php echo  e($c['residence_nom']) ; ?></td>
                <td>Appt <?php echo  e($c['numero']) ; ?></td>
                <td><?php echo  $c['prop_nom'] ? e($c['prop_prenom'] . ' ' . $c['prop_nom']) : '<span style="color:#9ca3af;">Vacant</span>' ; ?></td>
                <td><?php echo  formaterMontant($c['montant_du']) ; ?></td>
                <td><?php echo  formaterMontant($c['total_paye']) ; ?></td>
                <td><?php echo  formaterMontant($statut['reste']) ; ?></td>
                <td><span class="badge-statut <?php echo  $statut['classe'] ; ?>"><?php echo  $statut['libelle'] ; ?></span></td>
                <td>
                    <?php if ($statut['reste'] > 0): ?>
                        <a href="cotisations.php?mois=<?php echo  $mois ; ?>&annee=<?php echo  $annee ; ?>&payer=<?php echo  (int) $c['id'] ; ?>" class="btn btn-succes btn-petit">Encaisser</a>
                    <?php else: ?>
                        <span style="color:#9ca3af; font-size:.8rem;">Soldé</span>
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
