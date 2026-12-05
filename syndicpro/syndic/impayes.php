<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('SYNDIC'));
$pdo = getPDO();
$syndicId = (int) $utilisateur['id'];
$residenceIds = residencesDuSyndic($pdo, $syndicId);
$in = clauseIn($residenceIds, 'r');

$filtreMois = (isset($_GET['mois']) ? $_GET['mois'] : '');
$filtreAnnee = (isset($_GET['annee']) ? $_GET['annee'] : '');
$filtreAppartement = (isset($_GET['appartement_id']) ? $_GET['appartement_id'] : '');

$sql = "SELECT c.id, c.mois, c.annee, c.montant_du, a.numero, a.id AS appartement_id,
               r.nom AS residence_nom, u.nom AS prop_nom, u.prenom AS prop_prenom, u.telephone AS prop_tel,
               COALESCE(SUM(p.montant_paye), 0) AS total_paye
        FROM cotisations c
        JOIN appartements a ON a.id = c.appartement_id
        JOIN residences r ON r.id = a.residence_id
        LEFT JOIN utilisateurs u ON u.id = a.proprietaire_id
        LEFT JOIN paiements p ON p.cotisation_id = c.id
        WHERE a.residence_id {$in['sql']}";
$params = $in['params'];

if ($filtreMois !== '') { $sql .= " AND c.mois = :mois"; $params['mois'] = (int) $filtreMois; }
if ($filtreAnnee !== '') { $sql .= " AND c.annee = :annee"; $params['annee'] = (int) $filtreAnnee; }
if ($filtreAppartement !== '') { $sql .= " AND a.id = :aid"; $params['aid'] = (int) $filtreAppartement; }

$sql .= " GROUP BY c.id HAVING (c.montant_du - COALESCE(SUM(p.montant_paye),0)) > 0
          ORDER BY c.annee DESC, c.mois DESC, r.nom, a.numero";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$impayes = $stmt->fetchAll();

$totalRestant = 0.0;
foreach ($impayes as $i) {
    $totalRestant += (float) $i['montant_du'] - (float) $i['total_paye'];
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $lignesCsv = array();
    foreach ($impayes as $i) {
        $lignesCsv[] = array(nomMois((int) $i['mois']) . ' ' . $i['annee'], $i['residence_nom'], $i['numero'],
            $i['prop_nom'] ? $i['prop_prenom'] . ' ' . $i['prop_nom'] : 'Vacant', $i['prop_tel'],
            number_format((float) $i['montant_du'], 2, ',', ''), number_format((float) $i['total_paye'], 2, ',', ''),
            number_format((float) $i['montant_du'] - (float) $i['total_paye'], 2, ',', ''));
    }
    journaliser('EXPORT_CSV', 'Impayés');
    telechargerCsv('impayes_' . date('Y-m-d') . '.csv',
        array('Période', 'Résidence', 'Appartement', 'Copropriétaire', 'Téléphone', 'Montant dû (DH)', 'Payé (DH)', 'Reste (DH)'), $lignesCsv);
}

$stmtApparts = $pdo->prepare(
    "SELECT a.id, a.numero, r.nom AS residence_nom FROM appartements a
     JOIN residences r ON r.id = a.residence_id WHERE a.residence_id {$in['sql']} ORDER BY r.nom, a.numero"
);
$stmtApparts->execute($in['params']);
$listeApparts = $stmtApparts->fetchAll();

$titrePage = 'Suivi des Impayés';
$filAriane = 'Espace Syndic / Suivi et Filtrage des Redevables';
$pageActive = 'impayes';
require dirname(__FILE__) . '/../includes/header.php';
?>

<div class="grille-indicateurs">
    <div class="carte-indicateur accent-rouge">
        <div class="valeur"><?php echo  count($impayes) ; ?></div>
        <div class="libelle">Cotisation(s) impayée(s) ou partielle(s)</div>
    </div>
    <div class="carte-indicateur accent-rouge">
        <div class="valeur"><?php echo  formaterMontant($totalRestant) ; ?></div>
        <div class="libelle">Total restant dû</div>
    </div>
</div>

<div class="panneau">
    <form method="get" class="filtres-barre">
        <div class="form-groupe" style="margin-bottom:0;">
            <label>Mois</label>
            <select name="mois" class="form-control">
                <option value="">Tous les mois</option>
                <?php for ($m = 1; $m <= 12; $m++): ?>
                    <option value="<?php echo  $m ; ?>" <?php echo  (string) $filtreMois === (string) $m ? 'selected' : '' ; ?>><?php echo  nomMois($m) ; ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div class="form-groupe" style="margin-bottom:0;">
            <label>Année</label>
            <input type="number" name="annee" class="form-control" style="width:110px;" value="<?php echo  e($filtreAnnee) ; ?>" placeholder="Toutes">
        </div>
        <div class="form-groupe" style="margin-bottom:0;">
            <label>Appartement</label>
            <select name="appartement_id" class="form-control">
                <option value="">Tous les appartements</option>
                <?php foreach ($listeApparts as $a): ?>
                    <option value="<?php echo  (int) $a['id'] ; ?>" <?php echo  (string) $filtreAppartement === (string) $a['id'] ? 'selected' : '' ; ?>>
                        <?php echo  e($a['residence_nom'] . ' — Appt ' . $a['numero']) ; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-secondaire"><?php echo icone('search'); ?> Filtrer</button>
        <a href="impayes.php" class="btn btn-secondaire">Réinitialiser</a>
        <a href="impayes.php?<?php echo e(http_build_query(array('mois' => $filtreMois, 'annee' => $filtreAnnee, 'appartement_id' => $filtreAppartement, 'export' => 'csv'))); ?>" class="btn btn-primaire"><?php echo icone('download'); ?> Export CSV</a>
    </form>
</div>

<div class="panneau">
    <h2>Liste des redevables</h2>
    <?php if (!$impayes): ?>
        <p class="vide"><?php echo icone('check'); ?> Aucun impayé pour les critères sélectionnés.</p>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <div class="table-responsive"><table class="table-syndic">
        <thead><tr><th>Période</th><th>Résidence</th><th>Appt</th><th>Copropriétaire</th><th>Téléphone</th><th>Montant dû</th><th>Payé</th><th>Reste</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach ($impayes as $i):
            $reste = (float) $i['montant_du'] - (float) $i['total_paye'];
        ?>
            <tr>
                <td><?php echo  nomMois((int) $i['mois']) ; ?> <?php echo  $i['annee'] ; ?></td>
                <td><?php echo  e($i['residence_nom']) ; ?></td>
                <td>Appt <?php echo  e($i['numero']) ; ?></td>
                <td><?php echo  $i['prop_nom'] ? e($i['prop_prenom'] . ' ' . $i['prop_nom']) : '<span style="color:#9ca3af;">Vacant</span>' ; ?></td>
                <td><?php echo  e(($i['prop_tel'] ? $i['prop_tel'] : '—')) ; ?></td>
                <td><?php echo  formaterMontant($i['montant_du']) ; ?></td>
                <td><?php echo  formaterMontant($i['total_paye']) ; ?></td>
                <td><strong style="color:#dc2626;"><?php echo  formaterMontant($reste) ; ?></strong></td>
                <td><a href="cotisations.php?mois=<?php echo  (int) $i['mois'] ; ?>&annee=<?php echo  (int) $i['annee'] ; ?>&payer=<?php echo  (int) $i['id'] ; ?>" class="btn btn-succes btn-petit">Encaisser</a>
                    <?php if ($i['prop_nom']): ?> <a href="relance.php?appartement_id=<?php echo (int) $i['appartement_id']; ?>" target="_blank" class="btn btn-secondaire btn-petit"><?php echo icone('mail'); ?> Relance</a><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    </div>
    <?php endif; ?>
</div>

<?php require dirname(__FILE__) . '/../includes/footer.php'; ?>
