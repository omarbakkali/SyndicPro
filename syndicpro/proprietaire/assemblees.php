<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('PROPRIETAIRE'));
$pdo = getPDO();

if (!tableExiste($pdo, 'assemblees') && !(migrerBaseSiPossible($pdo) && tableExiste($pdo, 'assemblees'))) {
    $titrePage = 'Assemblées générales';
    $filAriane = 'Espace Résidant / Assemblées générales';
    $pageActive = 'assemblees';
    require dirname(__FILE__) . '/../includes/header.php';
    echo messageModuleNonActive('Assemblées générales');
    require dirname(__FILE__) . '/../includes/footer.php';
    exit;
}

$types = array('ORDINAIRE' => 'Ordinaire', 'EXTRAORDINAIRE' => 'Extraordinaire');
$statuts = array('PLANIFIEE' => 'Planifiée', 'TENUE' => 'Tenue', 'ANNULEE' => 'Annulée');
$classesStatut = array('PLANIFIEE' => 'warning', 'TENUE' => 'success', 'ANNULEE' => 'secondary');

$st = $pdo->prepare("SELECT ag.*, r.nom AS residence_nom FROM assemblees ag
                     JOIN residences r ON r.id = ag.residence_id
                     WHERE ag.residence_id IN (SELECT DISTINCT residence_id FROM appartements WHERE proprietaire_id = :uid)
                     ORDER BY ag.date_ag DESC");
$st->execute(array('uid' => (int) $utilisateur['id']));
$assemblees = $st->fetchAll();

$titrePage = 'Assemblées générales';
$filAriane = 'Espace Résidant / Assemblées générales';
$pageActive = 'assemblees';
require dirname(__FILE__) . '/../includes/header.php';
?>

<div class="panneau">
    <h2>Convocations et procès-verbaux</h2>
    <?php if (!$assemblees): ?>
        <p class="vide">Aucune assemblée générale n'est programmée pour votre résidence.</p>
    <?php else: foreach ($assemblees as $ag): $futur = strtotime($ag['date_ag']) > time(); ?>
        <div class="carte-ag">
            <div class="ag-date"><strong><?php echo e(fmtDate($ag['date_ag'], 'd')); ?></strong><span><?php echo e(moisCourt((int) fmtDate($ag['date_ag'], 'n'))); ?> <?php echo e(fmtDate($ag['date_ag'], 'Y')); ?></span></div>
            <div class="ag-corps">
                <div class="announcement-top">
                    <div>
                        <strong><?php echo e($ag['titre']); ?></strong><br>
                        <small class="muted"><?php echo e($ag['residence_nom']); ?> · <?php echo e($types[$ag['type_ag']]); ?> · <?php echo e(fmtDate($ag['date_ag'], 'H\hi')); ?><?php echo $ag['lieu'] ? ' · ' . e($ag['lieu']) : ''; ?></small>
                    </div>
                    <span class="badge-statut <?php echo e($classesStatut[$ag['statut']]); ?>"><?php echo e($statuts[$ag['statut']]); ?><?php echo ($ag['statut'] === 'PLANIFIEE' && $futur) ? ' · à venir' : ''; ?></span>
                </div>
                <p style="white-space:pre-line;"><?php echo e($ag['ordre_du_jour']); ?></p>
                <?php if ($ag['proces_verbal'] && $ag['statut'] === 'TENUE'): ?>
                    <details class="pv" open><summary>Procès-verbal</summary><p style="white-space:pre-line;"><?php echo e($ag['proces_verbal']); ?></p></details>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; endif; ?>
</div>

<?php require dirname(__FILE__) . '/../includes/footer.php'; ?>
