<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('PROPRIETAIRE'));
$pdo = getPDO();

$stmt = $pdo->prepare(
    "SELECT a.*, r.nom AS residence_nom, r.adresse, r.ville,
            u.nom AS syndic_nom, u.prenom AS syndic_prenom, u.telephone AS syndic_tel, u.email AS syndic_email
     FROM appartements a
     JOIN residences r ON r.id = a.residence_id
     LEFT JOIN utilisateurs u ON u.id = r.syndic_id
     WHERE a.proprietaire_id = :id
     ORDER BY r.nom, a.numero"
);
$stmt->execute(array('id' => $utilisateur['id']));
$appartements = $stmt->fetchAll();

/* ---- Résumé personnel ---- */
$st = $pdo->prepare("SELECT COALESCE(SUM(c.montant_du),0) AS du,
                            COALESCE(SUM((SELECT COALESCE(SUM(p.montant_paye),0) FROM paiements p WHERE p.cotisation_id = c.id)),0) AS paye
                     FROM cotisations c JOIN appartements a ON a.id = c.appartement_id WHERE a.proprietaire_id = :id");
$st->execute(array('id' => $utilisateur['id']));
$fin = $st->fetch();
$resteTotal = max(0, (float) $fin['du'] - (float) $fin['paye']);
$tauxPaye = pourcentage($fin['paye'], $fin['du']);

$derniereAnnonce = null; $prochaineAg = null;
try {
    $st = $pdo->prepare("SELECT an.titre, an.important, an.date_publication FROM annonces an
                         WHERE an.residence_id IN (SELECT DISTINCT residence_id FROM appartements WHERE proprietaire_id = :id)
                         ORDER BY an.date_publication DESC LIMIT 1");
    $st->execute(array('id' => $utilisateur['id']));
    $derniereAnnonce = $st->fetch();
} catch (Exception $ex) {
}
try {
    $st = $pdo->prepare("SELECT titre, date_ag, lieu FROM assemblees
                         WHERE statut = 'PLANIFIEE' AND date_ag >= NOW()
                         AND residence_id IN (SELECT DISTINCT residence_id FROM appartements WHERE proprietaire_id = :id)
                         ORDER BY date_ag ASC LIMIT 1");
    $st->execute(array('id' => $utilisateur['id']));
    $prochaineAg = $st->fetch();
} catch (Exception $ex) {
}

$titrePage = 'Mon Appartement';
$filAriane = 'Espace Résidant / Mon Appartement';
$pageActive = 'appartement';
require dirname(__FILE__) . '/../includes/header.php';
?>

<?php if ($appartements): ?>
<div class="grille-alertes">
    <a class="alerte-carte <?php echo $resteTotal > 0 ? 'danger' : 'ok'; ?>" href="cotisations.php">
        <strong><?php echo $resteTotal > 0 ? formaterMontant($resteTotal) : icone('check'); ?></strong>
        <span><?php echo $resteTotal > 0 ? 'reste à payer — régler maintenant' : 'Vous êtes à jour de vos cotisations'; ?></span>
    </a>
    <div class="alerte-carte info"><strong><?php echo (int) $tauxPaye; ?>%</strong><span>de vos appels de cotisation déjà réglés</span></div>
    <?php if ($prochaineAg): ?>
        <a class="alerte-carte warn" href="assemblees.php"><strong><?php echo e(fmtDate($prochaineAg['date_ag'], 'd/m')); ?></strong><span>Assemblée générale : <?php echo e($prochaineAg['titre']); ?></span></a>
    <?php endif; ?>
    <?php if ($derniereAnnonce): ?>
        <a class="alerte-carte <?php echo $derniereAnnonce['important'] ? 'danger' : 'info'; ?>" href="annonces.php"><strong><?php echo icone('megaphone'); ?></strong><span>Dernière annonce : <?php echo e($derniereAnnonce['titre']); ?></span></a>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if (!$appartements): ?>
    <div class="panneau">
        <p class="vide">Aucun appartement ne vous est encore rattaché. Contactez le syndic de votre résidence.</p>
    </div>
<?php else: ?>
    <?php foreach ($appartements as $a): ?>
    <div class="panneau">
        <h2><?php echo icone('home'); ?> <?php echo  e($a['residence_nom']) ; ?> — Appartement <?php echo  e($a['numero']) ; ?></h2>
        <div class="table-responsive"><table class="table-syndic">
            <tbody>
                <tr><td style="width:220px;">Résidence</td><td><?php echo  e($a['residence_nom']) ; ?></td></tr>
                <tr><td>Adresse</td><td><?php echo  e($a['adresse']) ; ?><?php echo  $a['ville'] ? ', ' . e($a['ville']) : '' ; ?></td></tr>
                <tr><td>Numéro d'appartement</td><td><?php echo  e($a['numero']) ; ?></td></tr>
                <tr><td>Étage</td><td><?php echo  e(($a['etage'] ? $a['etage'] : '—')) ; ?></td></tr>
                <tr><td>Superficie</td><td><?php echo  $a['superficie'] ? e($a['superficie']) . ' m²' : '—' ; ?></td></tr>
                <tr><td>Nombre de pièces</td><td><?php echo  e((string) (($a['nombre_pieces'] ? $a['nombre_pieces'] : '—'))) ; ?></td></tr>
                <tr><td>Cotisation mensuelle</td><td><strong><?php echo  formaterMontant($a['cotisation_mensuelle']) ; ?></strong></td></tr>
                <tr>
                    <td>Syndic gérant</td>
                    <td>
                        <?php if ($a['syndic_nom']): ?>
                            <?php echo  e($a['syndic_prenom'] . ' ' . $a['syndic_nom']) ; ?>
                            <?php if ($a['syndic_tel']): ?> — <?php echo icone('phone'); ?> <?php echo  e($a['syndic_tel']) ; ?><?php endif; ?>
                            <?php if ($a['syndic_email']): ?> — <?php echo icone('mail'); ?> <?php echo  e($a['syndic_email']) ; ?><?php endif; ?>
                        <?php else: ?>
                            <span style="color:#9ca3af;">Non assigné</span>
                        <?php endif; ?>
                    </td>
                </tr>
            </tbody>
        </table></div>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php require dirname(__FILE__) . '/../includes/footer.php'; ?>
