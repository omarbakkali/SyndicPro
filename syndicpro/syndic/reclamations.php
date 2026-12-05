<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';
$utilisateur = exigerRole(array('SYNDIC'));
$pdo = getPDO();
$ids = residencesDuSyndic($pdo, (int)$utilisateur['id']);
$in = clauseIn($ids, 'res');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifierCSRF(isset($_POST['csrf']) ? $_POST['csrf'] : null)) { flash('danger', 'Session expirée. Réessayez.'); rediriger('syndic/reclamations.php'); }
    $id = (int)(isset($_POST['id']) ? $_POST['id'] : 0);
    $statut = isset($_POST['statut']) ? $_POST['statut'] : '';
    $reponse = trim(isset($_POST['reponse']) ? $_POST['reponse'] : '');
    if (in_array($statut, array('NOUVELLE','EN_COURS','RESOLUE','REJETEE'), true)) {
        $st = $pdo->prepare("UPDATE reclamations r JOIN appartements a ON a.id=r.appartement_id SET r.statut=:statut,r.reponse_syndic=:rep,r.date_maj=NOW() WHERE r.id=:id AND a.residence_id {$in['sql']}");
        $st->execute(array_merge(array('statut'=>$statut,'rep'=>$reponse !== '' ? $reponse : null,'id'=>$id), $in['params']));
        flash('success', 'Le suivi de la réclamation a été mis à jour.');
    }
    rediriger('syndic/reclamations.php');
}
$st = $pdo->prepare("SELECT r.*, a.numero, res.nom AS residence, u.prenom, u.nom AS nom_proprio FROM reclamations r JOIN appartements a ON a.id=r.appartement_id JOIN residences res ON res.id=a.residence_id JOIN utilisateurs u ON u.id=r.auteur_id WHERE a.residence_id {$in['sql']} ORDER BY FIELD(r.statut,'NOUVELLE','EN_COURS','RESOLUE','REJETEE'), r.date_creation DESC");
$st->execute($in['params']); $reclamations = $st->fetchAll();
$jeton = jetonCSRF();
$titrePage='Réclamations & maintenance'; $filAriane='Espace Syndic / Suivi des demandes'; $pageActive='reclamations';
require dirname(__FILE__) . '/../includes/header.php';
?>
<div class="panneau"><h2>Suivi des demandes des copropriétaires</h2><p style="color:#64748b;margin-top:-8px">Consultez les incidents signalés, priorisez les interventions et informez les résidents de leur avancement.</p>
<?php if (!$reclamations): ?><p class="vide">Aucune réclamation pour vos résidences pour le moment.</p><?php else: ?>
<div style="overflow-x:auto"><div class="table-responsive"><table class="table-syndic"><thead><tr><th>Demande</th><th>Résidence / logement</th><th>Priorité</th><th>Statut</th><th>Déposée le</th><th>Mettre à jour</th></tr></thead><tbody>
<?php foreach($reclamations as $r): ?><tr><td><strong><?php echo e($r['titre']); ?></strong><br><small><?php echo e($r['categorie']); ?> · <?php echo nl2br(e($r['description'])); ?></small><br><small>Par <?php echo e($r['prenom'].' '.$r['nom_proprio']); ?></small></td><td><?php echo e($r['residence']); ?><br>Appartement <?php echo e($r['numero']); ?></td><td><?php echo e($r['priorite']); ?></td><td><span class="badge-statut <?php echo $r['statut']==='RESOLUE'?'success':($r['statut']==='REJETEE'?'secondary':($r['statut']==='EN_COURS'?'warning':'danger')); ?>"><?php echo e(str_replace('_',' ',$r['statut'])); ?></span></td><td><?php echo e(date('d/m/Y',strtotime($r['date_creation']))); ?></td><td><form method="post" style="min-width:190px"><input type="hidden" name="csrf" value="<?php echo e($jeton); ?>"><input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>"><select class="form-control" name="statut"><option value="NOUVELLE" <?php echo $r['statut']==='NOUVELLE'?'selected':''; ?>>Nouvelle</option><option value="EN_COURS" <?php echo $r['statut']==='EN_COURS'?'selected':''; ?>>En cours</option><option value="RESOLUE" <?php echo $r['statut']==='RESOLUE'?'selected':''; ?>>Résolue</option><option value="REJETEE" <?php echo $r['statut']==='REJETEE'?'selected':''; ?>>Rejetée</option></select><textarea class="form-control" name="reponse" rows="2" placeholder="Réponse au résident..." style="margin:6px 0"><?php echo e($r['reponse_syndic']); ?></textarea><button class="btn btn-primaire btn-petit" type="submit">Enregistrer</button></form></td></tr><?php endforeach; ?>
</tbody></table></div></div><?php endif; ?></div>
<?php require dirname(__FILE__) . '/../includes/footer.php'; ?>
