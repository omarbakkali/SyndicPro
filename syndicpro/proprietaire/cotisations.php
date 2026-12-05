<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('PROPRIETAIRE'));
$pdo = getPDO();

$stmt = $pdo->prepare(
    "SELECT c.id, c.mois, c.annee, c.montant_du, a.numero, r.nom AS residence_nom,
            COALESCE(SUM(p.montant_paye), 0) AS total_paye,
            COUNT(p.id) AS nb_paiements
     FROM cotisations c
     JOIN appartements a ON a.id = c.appartement_id
     JOIN residences r ON r.id = a.residence_id
     LEFT JOIN paiements p ON p.cotisation_id = c.id
     WHERE a.proprietaire_id = :id
     GROUP BY c.id
     ORDER BY c.annee DESC, c.mois DESC"
);
$stmt->execute(array('id' => $utilisateur['id']));
$cotisations = $stmt->fetchAll();

$titrePage = 'Mes Cotisations & Reçus';
$filAriane = 'Espace Résidant / Historique des Paiements';
$pageActive = 'cotisations';
require dirname(__FILE__) . '/../includes/header.php';
?>

<div class="panneau">
    <h2>Historique de mes cotisations</h2>
    <?php if (!$cotisations): ?>
        <p class="vide">Aucune cotisation enregistrée pour le moment.</p>
    <?php else: ?>
    <div style="overflow-x:auto;">
    <div class="table-responsive"><table class="table-syndic">
        <thead><tr><th>Période</th><th>Appartement</th><th>Montant dû</th><th>Payé</th><th>Reste</th><th>Statut</th><th>Action / Reçu</th></tr></thead>
        <tbody>
        <?php foreach ($cotisations as $c):
            $statut = statutCotisation((float) $c['montant_du'], (float) $c['total_paye']);
        ?>
            <tr>
                <td><?php echo  nomMois((int) $c['mois']) ; ?> <?php echo  $c['annee'] ; ?></td>
                <td><?php echo  e($c['residence_nom']) ; ?> — Appt <?php echo  e($c['numero']) ; ?></td>
                <td><?php echo  formaterMontant($c['montant_du']) ; ?></td>
                <td><?php echo  formaterMontant($c['total_paye']) ; ?></td>
                <td><?php echo  formaterMontant($statut['reste']) ; ?></td>
                <td><span class="badge-statut <?php echo  $statut['classe'] ; ?>"><?php echo  $statut['libelle'] ; ?></span></td>
                <td>
                    <?php if ($statut['reste'] > 0): ?><a href="paiement.php?cotisation_id=<?php echo (int) $c['id']; ?>" class="btn btn-primaire btn-petit">Payer / Déclarer</a><?php endif; ?>
                    <?php if ((int) $c['nb_paiements'] > 0): ?>
                        <a href="recu.php?cotisation_id=<?php echo  (int) $c['id'] ; ?>" target="_blank" class="btn btn-secondaire btn-petit"><?php echo icone('file'); ?> Télécharger</a>
                    <?php else: ?>
                        <span style="color:#9ca3af; font-size:.8rem;">—</span>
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
