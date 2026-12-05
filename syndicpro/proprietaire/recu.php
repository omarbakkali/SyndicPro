<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('PROPRIETAIRE'));
$pdo = getPDO();

$cotisationId = (int) ((isset($_GET['cotisation_id']) ? $_GET['cotisation_id'] : 0));

$stmt = $pdo->prepare(
    "SELECT c.*, a.numero, a.etage, r.nom AS residence_nom, r.adresse, r.ville,
            u.nom AS syndic_nom, u.prenom AS syndic_prenom
     FROM cotisations c
     JOIN appartements a ON a.id = c.appartement_id
     JOIN residences r ON r.id = a.residence_id
     LEFT JOIN utilisateurs u ON u.id = r.syndic_id
     WHERE c.id = :id AND a.proprietaire_id = :pid"
);
$stmt->execute(array('id' => $cotisationId, 'pid' => $utilisateur['id']));
$cotisation = $stmt->fetch();

if (!$cotisation) {
    header('HTTP/1.1 404 Not Found');
    die('Reçu introuvable ou accès non autorisé.');
}

$stmt = $pdo->prepare("SELECT * FROM paiements WHERE cotisation_id = :id ORDER BY date_paiement");
$stmt->execute(array('id' => $cotisationId));
$paiements = $stmt->fetchAll();

$totalPaye = 0;
foreach ($paiements as $p) {
    $totalPaye += (float) $p['montant_paye'];
}
$statut = statutCotisation((float) $cotisation['montant_du'], (float) $totalPaye);
$modesPaiement = array('ESPECES' => 'Espèces', 'CHEQUE' => 'Chèque', 'VIREMENT' => 'Virement', 'CARTE' => 'Carte');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Reçu — <?php echo  e(nomMois((int) $cotisation['mois']) . ' ' . $cotisation['annee']) ; ?></title>
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; color: #1f2937; max-width: 700px; margin: 40px auto; padding: 0 20px; }
        .entete { display:flex; justify-content:space-between; align-items:center; border-bottom: 3px solid #1b2a4a; padding-bottom: 16px; margin-bottom: 24px; }
        .entete h1 { font-size: 1.3rem; color:#1b2a4a; margin:0; }
        .entete .ref { text-align:right; font-size:.85rem; color:#6b7280; }
        table { width:100%; border-collapse: collapse; margin: 18px 0; }
        td, th { padding: 8px 6px; border-bottom: 1px solid #e5e9f2; font-size:.92rem; text-align:left; }
        .total-row td { font-weight:700; border-top: 2px solid #1b2a4a; font-size:1rem; }
        .statut { display:inline-block; padding:4px 12px; border-radius:20px; font-weight:700; font-size:.85rem; }
        .statut.success { background:#dcfce7; color:#15803d; }
        .statut.warning { background:#fef3c7; color:#b45309; }
        .statut.danger  { background:#fee2e2; color:#b91c1c; }
        .pied { margin-top: 40px; font-size:.78rem; color:#9ca3af; text-align:center; }
        .btn-imprimer { display:inline-block; margin-bottom:20px; padding:9px 18px; background:#3b82f6; color:#fff;
                        border:none; border-radius:8px; cursor:pointer; font-size:.9rem; }
        @media print { .btn-imprimer { display:none; } body { margin: 0; } }
    </style>
</head>
<body>
    <button class="btn-imprimer" onclick="window.print()"><?php echo icone('print'); ?> Imprimer / Enregistrer en PDF</button>

    <div class="entete">
        <div>
            <h1><?php echo e(APP_NAME); ?></h1>
            <div style="font-size:.85rem; color:#6b7280;"><?php echo  e($cotisation['residence_nom']) ; ?><br><?php echo  e($cotisation['adresse']) ; ?><?php echo  $cotisation['ville'] ? ', ' . e($cotisation['ville']) : '' ; ?></div>
        </div>
        <div class="ref">
            Reçu N° <?php echo  e(genererReference((int) $cotisation['mois'], (int) $cotisation['annee'], (int) $cotisation['id'])) ; ?><br>
            Édité le <?php echo  fmtDate('now', 'd/m/Y') ; ?>
        </div>
    </div>

    <p>
        <strong>Copropriétaire :</strong> <?php echo  e($utilisateur['prenom'] . ' ' . $utilisateur['nom']) ; ?><br>
        <strong>Appartement :</strong> N° <?php echo  e($cotisation['numero']) ; ?> <?php echo  $cotisation['etage'] ? '(' . e($cotisation['etage']) . ')' : '' ; ?><br>
        <strong>Période de cotisation :</strong> <?php echo  nomMois((int) $cotisation['mois']) ; ?> <?php echo  $cotisation['annee'] ; ?><br>
        <?php if ($cotisation['syndic_nom']): ?>
        <strong>Syndic :</strong> <?php echo  e($cotisation['syndic_prenom'] . ' ' . $cotisation['syndic_nom']) ; ?><br>
        <?php endif; ?>
        <strong>Statut :</strong> <span class="statut <?php echo  $statut['classe'] ; ?>"><?php echo  $statut['libelle'] ; ?></span>
    </p>

    <div class="table-responsive"><table>
        <thead><tr><th>Date</th><th>Mode de paiement</th><th>Référence</th><th style="text-align:right;">Montant</th></tr></thead>
        <tbody>
        <?php foreach ($paiements as $p): ?>
            <tr>
                <td><?php echo  fmtDate($p['date_paiement'], 'd/m/Y') ; ?></td>
                <td><?php echo  e((isset($modesPaiement[$p['mode_paiement']]) ? $modesPaiement[$p['mode_paiement']] : $p['mode_paiement'])) ; ?></td>
                <td><?php echo  e(($p['reference'] ? $p['reference'] : '—')) ; ?></td>
                <td style="text-align:right;"><?php echo  formaterMontant($p['montant_paye']) ; ?></td>
            </tr>
        <?php endforeach; ?>
        <tr class="total-row">
            <td colspan="3">Montant dû</td>
            <td style="text-align:right;"><?php echo  formaterMontant($cotisation['montant_du']) ; ?></td>
        </tr>
        <tr class="total-row">
            <td colspan="3">Total réglé</td>
            <td style="text-align:right; color:#16a34a;"><?php echo  formaterMontant($totalPaye) ; ?></td>
        </tr>
        <tr class="total-row">
            <td colspan="3">Reste à payer</td>
            <td style="text-align:right; color:#dc2626;"><?php echo  formaterMontant($statut['reste']) ; ?></td>
        </tr>
        </tbody>
    </table></div>

    <div class="pied">Document établi par le syndic de la résidence.</div>
</body>
</html>
