<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('PROPRIETAIRE'));
$pdo = getPDO();

$stmt = $pdo->prepare(
    "SELECT c.id, c.mois, c.annee, c.montant_du,
            COALESCE(SUM(p.montant_paye), 0) AS total_paye
     FROM cotisations c
     JOIN appartements a ON a.id = c.appartement_id
     LEFT JOIN paiements p ON p.cotisation_id = c.id
     WHERE a.proprietaire_id = :id
     GROUP BY c.id
     ORDER BY c.annee DESC, c.mois DESC"
);
$stmt->execute(array('id' => $utilisateur['id']));
$cotisations = $stmt->fetchAll();

$totalDu = 0.0;
$totalPaye = 0.0;
foreach ($cotisations as $c) {
    $totalDu += (float) $c['montant_du'];
    $totalPaye += (float) $c['total_paye'];
}
$totalReste = $totalDu - $totalPaye;

$dernierRecu = $pdo->prepare(
    "SELECT p.reference, p.date_paiement, c.id AS cotisation_id, c.mois, c.annee
     FROM paiements p
     JOIN cotisations c ON c.id = p.cotisation_id
     JOIN appartements a ON a.id = c.appartement_id
     WHERE a.proprietaire_id = :id
     ORDER BY p.date_paiement DESC, p.id DESC LIMIT 1"
);
$dernierRecu->execute(array('id' => $utilisateur['id']));
$dernierRecu = $dernierRecu->fetch();

$titrePage = 'Situation Financière';
$filAriane = 'Espace Résidant / Mon Solde';
$pageActive = 'situation';
require dirname(__FILE__) . '/../includes/header.php';
?>

<div class="grille-indicateurs">
    <div class="carte-indicateur">
        <div class="valeur"><?php echo  formaterMontant($totalDu) ; ?></div>
        <div class="libelle">Total Dû (cumul)</div>
    </div>
    <div class="carte-indicateur accent-vert">
        <div class="valeur"><?php echo  formaterMontant($totalPaye) ; ?></div>
        <div class="libelle">Total Payé</div>
    </div>
    <div class="carte-indicateur <?php echo  $totalReste > 0 ? 'accent-rouge' : 'accent-vert' ; ?>">
        <div class="valeur"><?php echo  formaterMontant($totalReste) ; ?></div>
        <div class="libelle">Reste</div>
    </div>
</div>

<div class="panneau">
    <h2>Dernier reçu</h2>
    <?php if ($dernierRecu): ?>
        <p style="color:#4b5563;">
            Réf #<?php echo  e($dernierRecu['reference']) ; ?> — <?php echo  nomMois((int) $dernierRecu['mois']) ; ?> <?php echo  $dernierRecu['annee'] ; ?>
            — réglé le <?php echo  fmtDate($dernierRecu['date_paiement'], 'd/m/Y') ; ?>
            &nbsp;
            <a href="recu.php?cotisation_id=<?php echo  (int) $dernierRecu['cotisation_id'] ; ?>" target="_blank" class="btn btn-secondaire btn-petit"><?php echo icone('file'); ?> Télécharger PDF</a>
        </p>
    <?php else: ?>
        <p class="vide">Aucun paiement enregistré pour le moment.</p>
    <?php endif; ?>
</div>

<div class="panneau">
    <h2>Détail par période</h2>
    <?php if (!$cotisations): ?>
        <p class="vide">Aucune cotisation enregistrée.</p>
    <?php else: ?>
    <div class="table-responsive"><table class="table-syndic">
        <thead><tr><th>Période</th><th>Dû</th><th>Payé</th><th>Reste</th><th>Statut</th></tr></thead>
        <tbody>
        <?php foreach ($cotisations as $c): $s = statutCotisation((float) $c['montant_du'], (float) $c['total_paye']); ?>
            <tr>
                <td><?php echo  nomMois((int) $c['mois']) ; ?> <?php echo  $c['annee'] ; ?></td>
                <td><?php echo  formaterMontant($c['montant_du']) ; ?></td>
                <td><?php echo  formaterMontant($c['total_paye']) ; ?></td>
                <td><?php echo  formaterMontant($s['reste']) ; ?></td>
                <td><span class="badge-statut <?php echo  $s['classe'] ; ?>"><?php echo  $s['libelle'] ; ?></span></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</div>

<?php require dirname(__FILE__) . '/../includes/footer.php'; ?>
