<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('SYNDIC'));
$pdo = getPDO();

$residenceIds = residencesDuSyndic($pdo, (int) $utilisateur['id']);
$in = clauseIn($residenceIds, 'r');

$nbResidences = count($residenceIds);

$stmtNbAppart = $pdo->prepare("SELECT COUNT(*) FROM appartements WHERE residence_id {$in['sql']}");
$stmtNbAppart->execute($in['params']);
$nbAppartements = (int) $stmtNbAppart->fetchColumn();

$stmtNbCopro = $pdo->prepare("SELECT COUNT(DISTINCT proprietaire_id) FROM appartements
                              WHERE residence_id {$in['sql']} AND proprietaire_id IS NOT NULL");
$stmtNbCopro->execute($in['params']);
$nbCoproprietaires = (int) $stmtNbCopro->fetchColumn();

$moisCourant = (int) date('n');
$anneeCourante = (int) date('Y');

$stmtMoisCourant = $pdo->prepare(
    "SELECT c.montant_du, COALESCE(SUM(p.montant_paye),0) AS paye
     FROM cotisations c
     JOIN appartements a ON a.id = c.appartement_id
     LEFT JOIN paiements p ON p.cotisation_id = c.id
     WHERE a.residence_id {$in['sql']} AND c.mois = :mois AND c.annee = :annee
     GROUP BY c.id"
);
$stmtMoisCourant->execute($in['params'] + array('mois' => $moisCourant, 'annee' => $anneeCourante));
$lignesMoisCourant = $stmtMoisCourant->fetchAll();

$totalAttendu = 0.0;
$totalEncaisse = 0.0;
$nbImpayesMoisCourant = 0;
foreach ($lignesMoisCourant as $l) {
    $totalAttendu += (float) $l['montant_du'];
    $totalEncaisse += (float) $l['paye'];
    if ((float) $l['paye'] < (float) $l['montant_du']) {
        $nbImpayesMoisCourant++;
    }
}

$stmtTotalImpayes = $pdo->prepare(
    "SELECT COUNT(*) FROM cotisations c
     JOIN appartements a ON a.id = c.appartement_id
     LEFT JOIN (SELECT cotisation_id, SUM(montant_paye) AS total FROM paiements GROUP BY cotisation_id) p
            ON p.cotisation_id = c.id
     WHERE a.residence_id {$in['sql']} AND COALESCE(p.total,0) < c.montant_du"
);
$stmtTotalImpayes->execute($in['params']);
$totalImpayesGlobal = (int) $stmtTotalImpayes->fetchColumn();

/* ---- Indicateurs avancés ---- */
$tauxRecouvrement = pourcentage($totalEncaisse, $totalAttendu);

// Évolution sur 6 mois : encaissements vs dépenses
$etiquettes = array(); $serieRec = array(); $serieDep = array();
for ($k = 5; $k >= 0; $k--) {
    $ts = mktime(0, 0, 0, (int) date('n') - $k, 1, (int) date('Y'));
    $m = (int) date('n', $ts); $a = (int) date('Y', $ts);
    $etiquettes[] = moisCourt($m);
    $st = $pdo->prepare("SELECT COALESCE(SUM(p.montant_paye),0) FROM paiements p
                         JOIN cotisations c ON c.id = p.cotisation_id JOIN appartements ap ON ap.id = c.appartement_id
                         WHERE ap.residence_id {$in['sql']} AND MONTH(p.date_paiement) = :m AND YEAR(p.date_paiement) = :a");
    $st->execute($in['params'] + array('m' => $m, 'a' => $a));
    $serieRec[] = (float) $st->fetchColumn();
    $dep = 0.0;
    try {
        $st = $pdo->prepare("SELECT COALESCE(SUM(montant),0) FROM depenses
                             WHERE residence_id {$in['sql']} AND MONTH(date_depense) = :m AND YEAR(date_depense) = :a");
        $st->execute($in['params'] + array('m' => $m, 'a' => $a));
        $dep = (float) $st->fetchColumn();
    } catch (Exception $ex) {
    }
    $serieDep[] = $dep;
}

// Points d'attention
$nbDemandesAttente = 0; $nbReclamationsOuvertes = 0; $nbReclamationsUrgentes = 0; $prochaineAg = null;
try {
    $st = $pdo->prepare("SELECT COUNT(*) FROM demandes_paiement dp JOIN cotisations c ON c.id = dp.cotisation_id
                         JOIN appartements a ON a.id = c.appartement_id
                         WHERE a.residence_id {$in['sql']} AND dp.statut = 'EN_ATTENTE'");
    $st->execute($in['params']);
    $nbDemandesAttente = (int) $st->fetchColumn();
} catch (Exception $ex) {
}
try {
    $st = $pdo->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(r.priorite = 'URGENTE'),0) AS urgentes
                         FROM reclamations r JOIN appartements a ON a.id = r.appartement_id
                         WHERE a.residence_id {$in['sql']} AND r.statut IN ('NOUVELLE','EN_COURS')");
    $st->execute($in['params']);
    $l = $st->fetch();
    $nbReclamationsOuvertes = (int) $l['n'];
    $nbReclamationsUrgentes = (int) $l['urgentes'];
} catch (Exception $ex) {
}
try {
    $st = $pdo->prepare("SELECT ag.titre, ag.date_ag, r.nom AS residence FROM assemblees ag JOIN residences r ON r.id = ag.residence_id
                         WHERE ag.residence_id {$in['sql']} AND ag.statut = 'PLANIFIEE' AND ag.date_ag >= NOW()
                         ORDER BY ag.date_ag ASC LIMIT 1");
    $st->execute($in['params']);
    $prochaineAg = $st->fetch();
} catch (Exception $ex) {
}

// Derniers paiements
$stDerniers = $pdo->prepare("SELECT p.montant_paye, p.date_paiement, p.mode_paiement, a.numero, r.nom AS residence, u.prenom, u.nom
                             FROM paiements p JOIN cotisations c ON c.id = p.cotisation_id
                             JOIN appartements a ON a.id = c.appartement_id JOIN residences r ON r.id = a.residence_id
                             LEFT JOIN utilisateurs u ON u.id = a.proprietaire_id
                             WHERE a.residence_id {$in['sql']} ORDER BY p.date_paiement DESC, p.id DESC LIMIT 5");
$stDerniers->execute($in['params']);
$derniersPaiements = $stDerniers->fetchAll();
$modesLib = modesPaiementLibelles();

$titrePage = "Vue d'ensemble";
$filAriane = 'Espace Syndic / Vue d\'ensemble';
$pageActive = 'dashboard';
require dirname(__FILE__) . '/../includes/header.php';
?>

<div class="grille-indicateurs">
    <div class="carte-indicateur">
        <div class="valeur"><?php echo  $nbResidences ; ?></div>
        <div class="libelle">Résidences gérées</div>
    </div>
    <div class="carte-indicateur">
        <div class="valeur"><?php echo  $nbAppartements ; ?></div>
        <div class="libelle">Appartements</div>
    </div>
    <div class="carte-indicateur">
        <div class="valeur"><?php echo  $nbCoproprietaires ; ?></div>
        <div class="libelle">Copropriétaires</div>
    </div>
    <div class="carte-indicateur accent-vert">
        <div class="valeur"><?php echo  formaterMontant($totalEncaisse) ; ?></div>
        <div class="libelle">Encaissé — <?php echo  nomMois($moisCourant) ; ?> <?php echo  $anneeCourante ; ?></div>
    </div>
    <div class="carte-indicateur accent-rouge">
        <div class="valeur"><?php echo  $totalImpayesGlobal ; ?></div>
        <div class="libelle">Cotisations impayées (total)</div>
    </div>
</div>

<?php if ($nbDemandesAttente || $nbReclamationsOuvertes || $prochaineAg): ?>
<div class="grille-alertes">
    <?php if ($nbDemandesAttente): ?>
        <a class="alerte-carte warn" href="demandes_paiement.php"><strong><?php echo $nbDemandesAttente; ?></strong><span>demande(s) de paiement à valider</span></a>
    <?php endif; ?>
    <?php if ($nbReclamationsOuvertes): ?>
        <a class="alerte-carte <?php echo $nbReclamationsUrgentes ? 'danger' : 'info'; ?>" href="reclamations.php"><strong><?php echo $nbReclamationsOuvertes; ?></strong><span>réclamation(s) ouverte(s)<?php echo $nbReclamationsUrgentes ? ' dont ' . $nbReclamationsUrgentes . ' urgente(s)' : ''; ?></span></a>
    <?php endif; ?>
    <?php if ($prochaineAg): ?>
        <a class="alerte-carte info" href="assemblees.php"><strong><?php echo e(fmtDate($prochaineAg['date_ag'], 'd/m')); ?></strong><span>Prochaine AG : <?php echo e($prochaineAg['titre']); ?> (<?php echo e($prochaineAg['residence']); ?>)</span></a>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="grille-2col">
    <div class="panneau">
        <h2>Trésorerie des 6 derniers mois</h2>
        <?php echo graphiqueBarres($etiquettes, $serieRec, $serieDep, 'Encaissements', 'Dépenses'); ?>
    </div>
    <div class="panneau">
        <h2>Recouvrement de <?php echo e(nomMois($moisCourant)); ?></h2>
        <div class="anneau-taux">
            <div class="anneau" style="--p:<?php echo (int) $tauxRecouvrement; ?>;"><span><?php echo (int) $tauxRecouvrement; ?>%</span></div>
            <p class="muted"><?php echo formaterMontant($totalEncaisse); ?> encaissés sur <?php echo formaterMontant($totalAttendu); ?> appelés.</p>
        </div>
        <h2 style="margin-top:22px;">Derniers paiements</h2>
        <?php if (!$derniersPaiements): ?>
            <p class="vide">Aucun paiement enregistré.</p>
        <?php else: foreach ($derniersPaiements as $dp): ?>
            <div class="ligne-activite">
                <div><strong><?php echo e(trim($dp['prenom'] . ' ' . $dp['nom']) !== '' ? $dp['prenom'] . ' ' . $dp['nom'] : 'Appt ' . $dp['numero']); ?></strong><br><small class="muted"><?php echo e($dp['residence']); ?> · Appt <?php echo e($dp['numero']); ?> · <?php echo e(fmtDate($dp['date_paiement'], 'd/m/Y')); ?> · <?php echo e($modesLib[$dp['mode_paiement']]); ?></small></div>
                <strong style="color:#15803d;">+<?php echo formaterMontant($dp['montant_paye']); ?></strong>
            </div>
        <?php endforeach; endif; ?>
    </div>
</div>

<div class="panneau">
    <h2>Recouvrement du mois en cours</h2>
    <?php if (!$residenceIds): ?>
        <p class="vide">Aucune résidence ne vous est encore assignée. Contactez l'administrateur.</p>
    <?php elseif (!$lignesMoisCourant): ?>
        <p class="vide">Aucun appel de cotisation généré pour <?php echo  nomMois($moisCourant) ; ?> <?php echo  $anneeCourante ; ?>.
           <a href="cotisations.php">Générer les appels de cotisations</a>.</p>
    <?php else: ?>
        <p style="color:#4b5563;">
            Montant total attendu : <strong><?php echo  formaterMontant($totalAttendu) ; ?></strong> —
            Encaissé : <strong style="color:#16a34a;"><?php echo  formaterMontant($totalEncaisse) ; ?></strong> —
            Restant dû : <strong style="color:#dc2626;"><?php echo  formaterMontant($totalAttendu - $totalEncaisse) ; ?></strong>
            (<?php echo  $nbImpayesMoisCourant ; ?> appartement(s) non soldé(s))
        </p>
        <a href="cotisations.php" class="btn btn-primaire"><?php echo icone('card'); ?> Voir le détail des cotisations & paiements</a>
        <a href="impayes.php" class="btn btn-secondaire"><?php echo icone('alert'); ?> Voir les impayés</a>
        <a href="bilan.php" class="btn btn-secondaire"><?php echo icone('trend'); ?> Bilan financier</a>
        <a href="depenses.php" class="btn btn-secondaire"><?php echo icone('calculator'); ?> Dépenses</a>
    <?php endif; ?>
</div>

<?php require dirname(__FILE__) . '/../includes/footer.php'; ?>
