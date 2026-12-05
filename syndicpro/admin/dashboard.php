<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('ADMIN'));
$pdo = getPDO();

$totalUtilisateurs = (int) $pdo->query("SELECT COUNT(*) FROM utilisateurs")->fetchColumn();
$totalSyndicsActifs = (int) $pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE role='SYNDIC' AND actif=1")->fetchColumn();
$totalProprietaires = (int) $pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE role='PROPRIETAIRE'")->fetchColumn();
$totalAppartements  = (int) $pdo->query("SELECT COUNT(*) FROM appartements")->fetchColumn();
$totalResidences    = (int) $pdo->query("SELECT COUNT(*) FROM residences")->fetchColumn();

$dernierUtilisateur = $pdo->query(
    "SELECT nom, prenom, role, date_creation FROM utilisateurs ORDER BY date_creation DESC, id DESC LIMIT 1"
)->fetch();

/* ---- Indicateurs de la plateforme ---- */
$annee = (int) date('Y');
$st = $pdo->prepare("SELECT COALESCE(SUM(montant_paye),0) FROM paiements WHERE YEAR(date_paiement) = :a");
$st->execute(array('a' => $annee));
$encaisseAnnee = (float) $st->fetchColumn();
$st = $pdo->prepare("SELECT COALESCE(SUM(montant_du),0) FROM cotisations WHERE annee = :a");
$st->execute(array('a' => $annee));
$appeleAnnee = (float) $st->fetchColumn();
$nbAppartsVacants = (int) $pdo->query("SELECT COUNT(*) FROM appartements WHERE proprietaire_id IS NULL")->fetchColumn();
$nbResidencesSansSyndic = (int) $pdo->query("SELECT COUNT(*) FROM residences WHERE syndic_id IS NULL")->fetchColumn();
$nbComptesInactifs = (int) $pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE actif = 0")->fetchColumn();

$activite = array();
$nbEchecs24h = 0;
try {
    $activite = $pdo->query("SELECT utilisateur_nom, role, action, details, date_action FROM journal_activite
                             WHERE action NOT IN ('DECONNEXION') ORDER BY id DESC LIMIT 8")->fetchAll();
    $nbEchecs24h = (int) $pdo->query("SELECT COUNT(*) FROM tentatives_connexion WHERE date_tentative >= DATE_SUB(NOW(), INTERVAL 1 DAY)")->fetchColumn();
} catch (Exception $ex) {
}

$parRole = array('Administrateurs' => $totalUtilisateurs - $totalSyndicsActifs - $totalProprietaires, 'Syndics' => $totalSyndicsActifs, 'Propriétaires' => $totalProprietaires);

require_once dirname(__FILE__) . '/../includes/migrations.php';
if (!baseAJour($pdo)) { migrerBase($pdo); }
$alertesSecurite = diagnosticSecurite($pdo);

$libellesRole = array('ADMIN' => 'administrateur', 'SYNDIC' => 'syndic', 'PROPRIETAIRE' => 'propriétaire');

$titrePage = 'Tableau de Bord';
$filAriane = 'Espace Administrateur / Plateforme Centrale - Statistiques Globales';
$pageActive = 'dashboard';
require dirname(__FILE__) . '/../includes/header.php';
?>

<div class="grille-indicateurs">
    <div class="carte-indicateur">
        <div class="valeur"><?php echo  $totalUtilisateurs ; ?></div>
        <div class="libelle">Total Utilisateurs</div>
    </div>
    <div class="carte-indicateur accent-vert">
        <div class="valeur"><?php echo  $totalSyndicsActifs ; ?></div>
        <div class="libelle">Syndics Actifs</div>
    </div>
    <div class="carte-indicateur">
        <div class="valeur"><?php echo  $totalProprietaires ; ?></div>
        <div class="libelle">Propriétaires</div>
    </div>
    <div class="carte-indicateur">
        <div class="valeur"><?php echo  $totalAppartements ; ?></div>
        <div class="libelle">Appartements</div>
    </div>
    <div class="carte-indicateur accent-orange">
        <div class="valeur"><?php echo  $totalResidences ; ?></div>
        <div class="libelle">Résidences</div>
    </div>
</div>

<?php foreach ($alertesSecurite as $al): ?>
    <div class="bandeau-securite" role="alert"><span aria-hidden="true"><?php echo icone('shield'); ?></span><div><strong>Sécurité :</strong> <?php echo e($al['texte']); ?></div></div>
<?php endforeach; ?>

<div class="grille-alertes">
    <div class="alerte-carte info"><strong><?php echo pourcentage($encaisseAnnee, $appeleAnnee); ?>%</strong><span>Recouvrement global <?php echo $annee; ?> (<?php echo formaterMontant($encaisseAnnee); ?> / <?php echo formaterMontant($appeleAnnee); ?>)</span></div>
    <?php if ($nbAppartsVacants): ?><div class="alerte-carte warn"><strong><?php echo $nbAppartsVacants; ?></strong><span>appartement(s) sans propriétaire</span></div><?php endif; ?>
    <?php if ($nbResidencesSansSyndic): ?><a class="alerte-carte danger" href="syndics.php"><strong><?php echo $nbResidencesSansSyndic; ?></strong><span>résidence(s) sans syndic</span></a><?php endif; ?>
    <?php if ($nbEchecs24h): ?><a class="alerte-carte <?php echo $nbEchecs24h >= 5 ? 'danger' : 'warn'; ?>" href="journal.php?action=CONNEXION_BLOQUEE"><strong><?php echo $nbEchecs24h; ?></strong><span>connexion(s) échouée(s) sur 24 h</span></a><?php endif; ?>
    <?php if ($nbComptesInactifs): ?><a class="alerte-carte info" href="utilisateurs.php"><strong><?php echo $nbComptesInactifs; ?></strong><span>compte(s) désactivé(s)</span></a><?php endif; ?>
</div>

<div class="grille-2col">
    <div class="panneau">
        <h2>Répartition des comptes</h2>
        <?php foreach ($parRole as $nom => $n): $pct = pourcentage($n, $totalUtilisateurs); ?>
            <div class="ligne-repartition">
                <span class="rep-nom"><?php echo e($nom); ?></span>
                <?php echo barreProgression($pct); ?>
                <span class="rep-val"><?php echo (int) $n; ?> <small>(<?php echo $pct; ?> %)</small></span>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="panneau">
        <h2>Activité récente</h2>
        <?php if (!$activite): ?>
            <p class="vide">Aucune activité enregistrée pour le moment.</p>
        <?php else: foreach ($activite as $a): ?>
            <div class="ligne-activite">
                <div><strong><?php echo e($a['utilisateur_nom'] ? $a['utilisateur_nom'] : 'Visiteur'); ?></strong> <small class="muted">· <?php $lib = libellesActionsJournal(); echo e(isset($lib[$a['action']]) ? (function_exists('mb_strtolower') ? mb_strtolower($lib[$a['action']][0], 'UTF-8') : $lib[$a['action']][0]) : $a['action']); ?></small><br><small class="muted"><?php echo e($a['details']); ?></small></div>
                <small class="muted" style="white-space:nowrap;"><?php echo e(fmtDate($a['date_action'], 'd/m H:i')); ?></small>
            </div>
        <?php endforeach; ?>
            <p style="margin:12px 0 0;"><a class="lien-discret" href="journal.php">Voir tout le journal &rarr;</a></p>
        <?php endif; ?>
    </div>
</div>

<div class="panneau">
    <h2>Dernière action</h2>
    <?php if ($dernierUtilisateur): ?>
        <p style="margin:0; color:#4b5563;">
            Création du compte <?php echo  e((isset($libellesRole[$dernierUtilisateur['role']]) ? $libellesRole[$dernierUtilisateur['role']] : '')) ; ?>
            « <strong><?php echo  e($dernierUtilisateur['prenom'] . ' ' . $dernierUtilisateur['nom']) ; ?></strong> »
            — <?php echo  fmtDate($dernierUtilisateur['date_creation'], 'd/m/Y à H:i') ; ?>
        </p>
    <?php else: ?>
        <p class="vide">Aucune activité récente.</p>
    <?php endif; ?>
</div>

<div class="panneau">
    <h2>Accès rapide</h2>
    <div style="display:flex; gap:12px; flex-wrap:wrap;">
        <a href="utilisateurs.php" class="btn btn-primaire"><?php echo icone('users'); ?> Gérer les utilisateurs</a>
        <a href="syndics.php" class="btn btn-secondaire"><?php echo icone('building'); ?> Gérer les syndics / résidences</a>
        <a href="parametres.php" class="btn btn-secondaire"><?php echo icone('settings'); ?> Paramètres système</a>
        <a href="journal.php" class="btn btn-secondaire"><?php echo icone('shield'); ?> Journal d'activité</a>
    </div>
</div>

<?php require dirname(__FILE__) . '/../includes/footer.php'; ?>
