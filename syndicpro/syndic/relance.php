<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('SYNDIC'));
$pdo = getPDO();
$ids = residencesDuSyndic($pdo, (int) $utilisateur['id']);
$in = clauseIn($ids, 'r');
$appartementId = (int) (isset($_GET['appartement_id']) ? $_GET['appartement_id'] : 0);

$st = $pdo->prepare("SELECT a.id, a.numero, a.etage, r.nom AS residence_nom, r.adresse, r.ville,
                            u.nom AS prop_nom, u.prenom AS prop_prenom
                     FROM appartements a
                     JOIN residences r ON r.id = a.residence_id
                     LEFT JOIN utilisateurs u ON u.id = a.proprietaire_id
                     WHERE a.id = :id AND a.residence_id {$in['sql']}");
$st->execute(array_merge(array('id' => $appartementId), $in['params']));
$appart = $st->fetch();

if (!$appart || !$appart['prop_nom']) {
    header('HTTP/1.1 404 Not Found');
    die('Appartement introuvable, vacant, ou accès non autorisé.');
}

$st = $pdo->prepare("SELECT c.mois, c.annee, c.montant_du, COALESCE(SUM(p.montant_paye), 0) AS total_paye
                     FROM cotisations c LEFT JOIN paiements p ON p.cotisation_id = c.id
                     WHERE c.appartement_id = :id
                     GROUP BY c.id
                     HAVING (c.montant_du - COALESCE(SUM(p.montant_paye), 0)) > 0
                     ORDER BY c.annee, c.mois");
$st->execute(array('id' => $appartementId));
$lignes = $st->fetchAll();

if (!$lignes) {
    die('Aucun impayé pour cet appartement.');
}
$totalReste = 0.0;
foreach ($lignes as $l) {
    $totalReste += (float) $l['montant_du'] - (float) $l['total_paye'];
}
journaliser('RELANCE_EDITEE', 'Appt ' . $appart['numero'] . ' — ' . $appart['residence_nom'] . ' — ' . formaterMontant($totalReste));
$delai = date('d/m/Y', strtotime('+15 days'));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Relance — Appt <?php echo e($appart['numero']); ?></title>
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; color: #1f2937; max-width: 760px; margin: 40px auto; padding: 0 24px; line-height: 1.6; }
        .entete { border-bottom: 3px solid #1b2a4a; padding-bottom: 12px; margin-bottom: 28px; display:flex; justify-content:space-between; align-items:flex-end; }
        .entete h1 { font-size: 1.25rem; color:#1b2a4a; margin:0; }
        .destinataire { margin: 0 0 24px auto; width: 300px; }
        table { width: 100%; border-collapse: collapse; margin: 18px 0; }
        th, td { padding: 8px 10px; border-bottom: 1px solid #e5e9f2; text-align: left; font-size: .92rem; }
        th { background: #f3f6fa; }
        td.num, th.num { text-align: right; }
        .total td { font-weight: 700; border-top: 2px solid #1b2a4a; }
        .signature { margin-top: 48px; }
        .btn-imprimer { display:inline-block; margin-bottom:20px; padding:9px 18px; background:#3b82f6; color:#fff; border:none; border-radius:8px; cursor:pointer; font-size:.9rem; }
        @media print { .btn-imprimer { display:none; } body { margin: 0; } }
    </style>
</head>
<body>
<button class="btn-imprimer" onclick="window.print()"><?php echo icone('print'); ?> Imprimer / Enregistrer en PDF</button>
<div class="entete">
    <h1><?php echo e($appart['residence_nom']); ?><br><small style="font-weight:400;color:#6b7280;"><?php echo e($appart['adresse'] . ($appart['ville'] ? ', ' . $appart['ville'] : '')); ?></small></h1>
    <div><?php echo $appart['ville'] ? e($appart['ville']) . ', le ' : 'Le '; ?><?php echo date('d/m/Y'); ?></div>
</div>

<div class="destinataire">
    <strong><?php echo e($appart['prop_prenom'] . ' ' . $appart['prop_nom']); ?></strong><br>
    Appartement n° <?php echo e($appart['numero']); ?><?php echo $appart['etage'] ? ' — ' . e($appart['etage']) . ' étage' : ''; ?><br>
    <?php echo e($appart['residence_nom']); ?>
</div>

<p><strong>Objet : relance pour cotisations de copropriété impayées</strong></p>
<p>Madame, Monsieur,</p>
<p>Sauf erreur ou omission de notre part, les cotisations de charges communes ci-dessous restent à ce jour impayées pour l'appartement dont vous êtes propriétaire :</p>

<div class="table-responsive"><table>
    <thead><tr><th>Période</th><th class="num">Montant dû</th><th class="num">Déjà réglé</th><th class="num">Reste à payer</th></tr></thead>
    <tbody>
    <?php foreach ($lignes as $l): $reste = (float) $l['montant_du'] - (float) $l['total_paye']; ?>
        <tr>
            <td><?php echo e(nomMois((int) $l['mois']) . ' ' . $l['annee']); ?></td>
            <td class="num"><?php echo formaterMontant($l['montant_du']); ?></td>
            <td class="num"><?php echo formaterMontant($l['total_paye']); ?></td>
            <td class="num"><?php echo formaterMontant($reste); ?></td>
        </tr>
    <?php endforeach; ?>
        <tr class="total"><td colspan="3">Total à régler</td><td class="num"><?php echo formaterMontant($totalReste); ?></td></tr>
    </tbody>
</table></div>

<p>Nous vous remercions de bien vouloir régulariser cette situation <strong>avant le <?php echo e($delai); ?></strong>, par virement, chèque ou espèces auprès du syndic, ou en déclarant votre règlement depuis votre espace en ligne.</p>
<p>Si vous avez déjà effectué ce paiement, nous vous prions de ne pas tenir compte de ce courrier et de nous transmettre votre justificatif. À défaut de règlement dans ce délai, le syndic se verra dans l'obligation d'engager les démarches de recouvrement prévues par le règlement de copropriété.</p>
<p>Veuillez agréer, Madame, Monsieur, l'expression de nos salutations distinguées.</p>

<div class="signature">
    <strong><?php echo e($utilisateur['prenom'] . ' ' . $utilisateur['nom']); ?></strong><br>
    Syndic de la résidence <?php echo e($appart['residence_nom']); ?>
</div>
</body>
</html>
