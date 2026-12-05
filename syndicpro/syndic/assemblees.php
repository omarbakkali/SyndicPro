<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('SYNDIC'));
$pdo = getPDO();

if (!tableExiste($pdo, 'assemblees') && !(migrerBaseSiPossible($pdo) && tableExiste($pdo, 'assemblees'))) {
    $titrePage = 'Assemblées générales';
    $filAriane = 'Espace Syndic / Gouvernance / Assemblées';
    $pageActive = 'assemblees';
    require dirname(__FILE__) . '/../includes/header.php';
    echo messageModuleNonActive('Assemblées générales');
    require dirname(__FILE__) . '/../includes/footer.php';
    exit;
}
$syndicId = (int) $utilisateur['id'];
$residenceIds = residencesDuSyndic($pdo, $syndicId);
$in = clauseIn($residenceIds, 'r');

$types = array('ORDINAIRE' => 'Ordinaire', 'EXTRAORDINAIRE' => 'Extraordinaire');
$statuts = array('PLANIFIEE' => 'Planifiée', 'TENUE' => 'Tenue', 'ANNULEE' => 'Annulée');
$classesStatut = array('PLANIFIEE' => 'warning', 'TENUE' => 'success', 'ANNULEE' => 'secondary');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifierCSRF(isset($_POST['csrf']) ? $_POST['csrf'] : null)) {
        flash('danger', 'Session expirée. Veuillez réessayer.');
        rediriger('syndic/assemblees.php');
    }
    $action = isset($_POST['action']) ? $_POST['action'] : 'creer';
    $id = (int) (isset($_POST['ag_id']) ? $_POST['ag_id'] : 0);

    if ($action === 'supprimer') {
        $st = $pdo->prepare("DELETE FROM assemblees WHERE id = :id AND residence_id {$in['sql']}");
        $st->execute(array_merge(array('id' => $id), $in['params']));
        journaliser('AG_SUPPRIMEE', 'AG n°' . $id);
        flash('success', "L'assemblée a été supprimée.");
        rediriger('syndic/assemblees.php');
    }

    $rid = (int) (isset($_POST['residence_id']) ? $_POST['residence_id'] : 0);
    $titre = trim(isset($_POST['titre']) ? $_POST['titre'] : '');
    $type = isset($_POST['type_ag']) && isset($types[$_POST['type_ag']]) ? $_POST['type_ag'] : 'ORDINAIRE';
    $statut = isset($_POST['statut']) && isset($statuts[$_POST['statut']]) ? $_POST['statut'] : 'PLANIFIEE';
    $date = isset($_POST['date_ag']) ? $_POST['date_ag'] : '';
    $heure = isset($_POST['heure_ag']) ? $_POST['heure_ag'] : '18:00';
    $lieu = trim(isset($_POST['lieu']) ? $_POST['lieu'] : '');
    $odj = trim(isset($_POST['ordre_du_jour']) ? $_POST['ordre_du_jour'] : '');
    $pv = trim(isset($_POST['proces_verbal']) ? $_POST['proces_verbal'] : '');

    $dateOk = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && preg_match('/^\d{2}:\d{2}$/', $heure);
    if (!in_array($rid, $residenceIds) || $titre === '' || $odj === '' || !$dateOk) {
        flash('danger', "Veuillez choisir une résidence et renseigner le titre, la date, l'heure et l'ordre du jour.");
        rediriger('syndic/assemblees.php' . ($action === 'modifier' ? '?modifier=' . $id : ''));
    }
    $dateHeure = $date . ' ' . $heure . ':00';

    if ($action === 'modifier') {
        $st = $pdo->prepare("UPDATE assemblees SET residence_id=:r, titre=:t, type_ag=:ty, date_ag=:d, lieu=:l,
                             ordre_du_jour=:o, statut=:s, proces_verbal=:pv
                             WHERE id=:id AND residence_id {$in['sql']}");
        $st->execute(array_merge(array('r' => $rid, 't' => $titre, 'ty' => $type, 'd' => $dateHeure,
            'l' => $lieu !== '' ? $lieu : null, 'o' => $odj, 's' => $statut, 'pv' => $pv !== '' ? $pv : null, 'id' => $id), $in['params']));
        journaliser('AG_MODIFIEE', $titre);
        flash('success', "L'assemblée a été mise à jour.");
    } else {
        $st = $pdo->prepare("INSERT INTO assemblees (residence_id, titre, type_ag, date_ag, lieu, ordre_du_jour, statut, proces_verbal, auteur_id)
                             VALUES (:r, :t, :ty, :d, :l, :o, :s, :pv, :u)");
        $st->execute(array('r' => $rid, 't' => $titre, 'ty' => $type, 'd' => $dateHeure,
            'l' => $lieu !== '' ? $lieu : null, 'o' => $odj, 's' => $statut, 'pv' => $pv !== '' ? $pv : null, 'u' => $syndicId));
        journaliser('AG_CREEE', $titre . ' — ' . $dateHeure);
        if (!empty($_POST['annoncer'])) {
            $st = $pdo->prepare("INSERT INTO annonces (residence_id, auteur_id, titre, contenu, important) VALUES (:r, :u, :t, :c, 1)");
            $st->execute(array('r' => $rid, 'u' => $syndicId, 't' => 'Convocation : ' . $titre,
                'c' => 'Une assemblée générale (' . strtolower($types[$type]) . ') est convoquée le ' . fmtDate($dateHeure, 'd/m/Y à H:i')
                     . ($lieu !== '' ? ' — ' . $lieu : '') . ".\n\nOrdre du jour :\n" . $odj));
        }
        flash('success', "L'assemblée a été planifiée" . (!empty($_POST['annoncer']) ? ' et la convocation publiée dans les annonces.' : '.'));
    }
    rediriger('syndic/assemblees.php');
}

$st = $pdo->prepare("SELECT ag.*, r.nom AS residence_nom FROM assemblees ag JOIN residences r ON r.id = ag.residence_id
                     WHERE ag.residence_id {$in['sql']} ORDER BY ag.date_ag DESC");
$st->execute($in['params']);
$assemblees = $st->fetchAll();

$edit = null;
if (!empty($_GET['modifier'])) {
    $st = $pdo->prepare("SELECT * FROM assemblees WHERE id = :id AND residence_id {$in['sql']}");
    $st->execute(array_merge(array('id' => (int) $_GET['modifier']), $in['params']));
    $edit = $st->fetch();
}
$stRes = $pdo->prepare("SELECT id, nom FROM residences WHERE syndic_id = :sid ORDER BY nom");
$stRes->execute(array('sid' => $syndicId));
$residences = $stRes->fetchAll();

$jeton = jetonCSRF();
$titrePage = 'Assemblées générales';
$filAriane = 'Espace Syndic / Gouvernance / Assemblées';
$pageActive = 'assemblees';
require dirname(__FILE__) . '/../includes/header.php';
?>

<div class="panneau">
    <h2><?php echo $edit ? icone('edit') . ' Modifier une assemblée' : icone('calendar') . ' Planifier une assemblée générale'; ?></h2>
    <?php if (!$residences): ?>
        <p class="vide">Aucune résidence ne vous est assignée.</p>
    <?php else: ?>
    <form method="post">
        <input type="hidden" name="csrf" value="<?php echo e($jeton); ?>">
        <input type="hidden" name="action" value="<?php echo $edit ? 'modifier' : 'creer'; ?>">
        <?php if ($edit): ?><input type="hidden" name="ag_id" value="<?php echo (int) $edit['id']; ?>"><?php endif; ?>
        <div class="form-row">
            <div class="form-groupe">
                <label>Résidence</label>
                <select name="residence_id" class="form-control" required>
                    <?php foreach ($residences as $r): ?>
                        <option value="<?php echo (int) $r['id']; ?>" <?php echo ($edit && (int) $edit['residence_id'] === (int) $r['id']) ? 'selected' : ''; ?>><?php echo e($r['nom']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-groupe">
                <label>Type</label>
                <select name="type_ag" class="form-control">
                    <?php foreach ($types as $k => $v): ?>
                        <option value="<?php echo e($k); ?>" <?php echo ($edit && $edit['type_ag'] === $k) ? 'selected' : ''; ?>><?php echo e($v); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-groupe">
                <label>Statut</label>
                <select name="statut" class="form-control">
                    <?php foreach ($statuts as $k => $v): ?>
                        <option value="<?php echo e($k); ?>" <?php echo ($edit && $edit['statut'] === $k) ? 'selected' : ''; ?>><?php echo e($v); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="form-groupe">
            <label>Titre</label>
            <input name="titre" class="form-control" maxlength="160" required value="<?php echo e($edit ? $edit['titre'] : ''); ?>" placeholder="Ex. Assemblée générale annuelle 2026">
        </div>
        <div class="form-row">
            <div class="form-groupe">
                <label>Date</label>
                <input type="date" name="date_ag" class="form-control" required value="<?php echo e($edit ? substr($edit['date_ag'], 0, 10) : ''); ?>">
            </div>
            <div class="form-groupe">
                <label>Heure</label>
                <input type="time" name="heure_ag" class="form-control" required value="<?php echo e($edit ? substr($edit['date_ag'], 11, 5) : '18:30'); ?>">
            </div>
            <div class="form-groupe">
                <label>Lieu</label>
                <input name="lieu" class="form-control" maxlength="180" value="<?php echo e($edit ? $edit['lieu'] : ''); ?>" placeholder="Hall de la résidence">
            </div>
        </div>
        <div class="form-groupe">
            <label>Ordre du jour (un point par ligne)</label>
            <textarea name="ordre_du_jour" class="form-control" rows="5" required><?php echo e($edit ? $edit['ordre_du_jour'] : "1. Approbation des comptes\n2. Budget prévisionnel\n3. Questions diverses"); ?></textarea>
        </div>
        <?php if ($edit): ?>
        <div class="form-groupe">
            <label>Procès-verbal / décisions prises (visible des copropriétaires une fois l'assemblée tenue)</label>
            <textarea name="proces_verbal" class="form-control" rows="6"><?php echo e($edit['proces_verbal']); ?></textarea>
        </div>
        <?php else: ?>
        <label class="checkline"><input type="checkbox" name="annoncer" value="1" checked> Publier automatiquement la convocation dans les annonces de la résidence</label>
        <?php endif; ?>
        <button type="submit" class="btn btn-primaire"><?php echo $edit ? 'Enregistrer' : 'Planifier l’assemblée'; ?></button>
        <?php if ($edit): ?><a href="assemblees.php" class="btn btn-secondaire">Annuler</a><?php endif; ?>
    </form>
    <?php endif; ?>
</div>

<div class="panneau">
    <h2>Historique et calendrier</h2>
    <?php if (!$assemblees): ?>
        <p class="vide">Aucune assemblée enregistrée.</p>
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
                <?php if ($ag['proces_verbal']): ?>
                    <details class="pv"><summary>Procès-verbal</summary><p style="white-space:pre-line;"><?php echo e($ag['proces_verbal']); ?></p></details>
                <?php endif; ?>
                <div class="announcement-actions" style="margin-top:12px;">
                    <a href="assemblees.php?modifier=<?php echo (int) $ag['id']; ?>" class="btn btn-secondaire btn-petit">Modifier / PV</a>
                    <form method="post" onsubmit="return confirm('Supprimer cette assemblée ?');">
                        <input type="hidden" name="csrf" value="<?php echo e($jeton); ?>">
                        <input type="hidden" name="action" value="supprimer">
                        <input type="hidden" name="ag_id" value="<?php echo (int) $ag['id']; ?>">
                        <button class="btn btn-danger btn-petit" type="submit">Supprimer</button>
                    </form>
                </div>
            </div>
        </div>
    <?php endforeach; endif; ?>
</div>

<?php require dirname(__FILE__) . '/../includes/footer.php'; ?>
