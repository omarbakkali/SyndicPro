<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';
$utilisateur = exigerRole(array('PROPRIETAIRE'));
$pdo = getPDO();
$id = (int)(isset($_GET['cotisation_id']) ? $_GET['cotisation_id'] : (isset($_POST['cotisation_id']) ? $_POST['cotisation_id'] : 0));
$st = $pdo->prepare("SELECT c.id,c.mois,c.annee,c.montant_du,a.numero,r.nom AS residence,COALESCE((SELECT SUM(p.montant_paye) FROM paiements p WHERE p.cotisation_id=c.id),0) AS paye FROM cotisations c JOIN appartements a ON a.id=c.appartement_id JOIN residences r ON r.id=a.residence_id WHERE c.id=:cid AND a.proprietaire_id=:uid");
$st->execute(array('cid'=>$id,'uid'=>$utilisateur['id']));
$c = $st->fetch();
if (!$c) { flash('danger','Cotisation introuvable ou non autorisée.'); rediriger('proprietaire/cotisations.php'); }
$reste = round((float)$c['montant_du']-(float)$c['paye'],2);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 if (!verifierCSRF(isset($_POST['csrf'])?$_POST['csrf']:null)) { flash('danger','Session expirée.'); rediriger('proprietaire/cotisations.php'); }
 $montant = (float)(isset($_POST['montant'])?$_POST['montant']:0);
 $mode = isset($_POST['mode_paiement'])?$_POST['mode_paiement']:'VIREMENT';
 $reference = trim(isset($_POST['reference'])?$_POST['reference']:'');
 $commentaire = trim(isset($_POST['commentaire'])?$_POST['commentaire']:'');
 if ($montant<=0 || $montant>$reste+0.001) { flash('danger','Le montant doit être positif et ne pas dépasser le reste dû.'); rediriger('proprietaire/paiement.php?cotisation_id='.$id); }
 if (!in_array($mode,array('ESPECES','VIREMENT','CHEQUE'),true)) $mode='VIREMENT';
 $st=$pdo->prepare("SELECT COALESCE(SUM(montant),0) AS en_attente FROM demandes_paiement WHERE cotisation_id=:cid AND statut='EN_ATTENTE'");
 $st->execute(array('cid'=>$id)); $pending=(float)$st->fetchColumn();
 if ($montant>$reste-$pending+0.001) { flash('danger','Une demande est déjà en attente pour une partie de ce montant.'); rediriger('proprietaire/cotisations.php'); }
 $erreurFichier=''; $fichier=enregistrerJustificatif('justificatif','uploads/justificatifs',$erreurFichier);
 if ($erreurFichier!=='') { flash('danger',$erreurFichier); rediriger('proprietaire/paiement.php?cotisation_id='.$id); }
 $st=$pdo->prepare("INSERT INTO demandes_paiement (cotisation_id,proprietaire_id,montant,mode_paiement,reference,justificatif,commentaire) VALUES (:c,:u,:m,:mode,:ref,:file,:com)");
 $st->execute(array('c'=>$id,'u'=>$utilisateur['id'],'m'=>$montant,'mode'=>$mode,'ref'=>$reference!==''?$reference:null,'file'=>$fichier,'com'=>$commentaire!==''?$commentaire:null));
 flash('success','Votre demande de paiement a été transmise au syndic. Elle sera confirmée après vérification.'); rediriger('proprietaire/cotisations.php');
}
$st=$pdo->prepare("SELECT id,montant,mode_paiement,reference,statut,date_demande FROM demandes_paiement WHERE cotisation_id=:cid AND proprietaire_id=:uid ORDER BY date_demande DESC");$st->execute(array('cid'=>$id,'uid'=>$utilisateur['id']));$demandes=$st->fetchAll();
$jeton=jetonCSRF();$titrePage='Effectuer un paiement';$filAriane='Espace Résidant / Paiement sécurisé';$pageActive='cotisations';require dirname(__FILE__).'/../includes/header.php';
?>
<div class="payment-hero"><div><span class="eyebrow">ESPACE FINANCIER</span><h2>Régler ma cotisation</h2><p>Soumettez votre règlement au syndic pour validation et suivi.</p></div><div class="payment-amount"><small>Reste à payer</small><strong><?php echo formaterMontant($reste); ?></strong></div></div>
<div class="panneau"><h2>Détails de la cotisation</h2><div class="payment-summary"><div><small>Résidence</small><strong><?php echo e($c['residence']); ?></strong></div><div><small>Appartement</small><strong><?php echo e($c['numero']); ?></strong></div><div><small>Période</small><strong><?php echo e(nomMois($c['mois']).' '.$c['annee']); ?></strong></div><div><small>Montant initial</small><strong><?php echo formaterMontant($c['montant_du']); ?></strong></div></div></div>
<?php if($reste>0): ?><div class="panneau"><h2>Envoyer une demande de paiement</h2><p class="muted">Le paiement n'est pas débité en ligne. Le syndic vérifie votre règlement puis valide la demande dans l'application.</p><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?php echo e($jeton); ?>"><input type="hidden" name="cotisation_id" value="<?php echo (int)$id; ?>"><div class="form-row"><div class="form-groupe"><label>Montant réglé (DH)</label><input class="form-control" type="number" min="0.01" max="<?php echo e($reste); ?>" step="0.01" name="montant" value="<?php echo e($reste); ?>" required></div><div class="form-groupe"><label>Mode de paiement</label><select class="form-control" name="mode_paiement"><option value="VIREMENT">Virement bancaire</option><option value="ESPECES">Espèces (au syndic)</option><option value="CHEQUE">Chèque</option></select></div><div class="form-groupe"><label>Référence de transaction (facultatif)</label><input class="form-control" name="reference" maxlength="100" placeholder="N° de virement ou de chèque"></div></div><div class="form-groupe"><label>Justificatif (facultatif — JPG, PNG ou PDF, 5 Mo max.)</label><input class="form-control" type="file" name="justificatif" accept=".jpg,.jpeg,.png,.pdf"></div><div class="form-groupe"><label>Note au syndic (facultatif)</label><textarea class="form-control" name="commentaire" rows="3" maxlength="500" placeholder="Informations complémentaires..."></textarea></div><button class="btn btn-primaire" type="submit">Envoyer ma demande</button> <a class="btn btn-secondaire" href="cotisations.php">Retour</a></form></div><?php else: ?><div class="panneau"><p class="vide">Cette cotisation est déjà réglée.</p></div><?php endif; ?>
<?php if($demandes): ?><div class="panneau"><h2>Mes demandes précédentes</h2><div class="table-responsive"><table class="table-syndic"><thead><tr><th>Date</th><th>Montant</th><th>Mode</th><th>Référence</th><th>Statut</th></tr></thead><tbody><?php foreach($demandes as $d): ?><tr><td><?php echo e(date('d/m/Y',strtotime($d['date_demande']))); ?></td><td><?php echo formaterMontant($d['montant']); ?></td><td><?php echo e($d['mode_paiement']); ?></td><td><?php echo e($d['reference']); ?></td><td><span class="badge-statut <?php echo $d['statut']==='ACCEPTEE'?'success':($d['statut']==='REFUSEE'?'danger':'warning'); ?>"><?php echo e($d['statut']==='ACCEPTEE'?'Acceptée':($d['statut']==='REFUSEE'?'Refusée':'En attente')); ?></span></td></tr><?php endforeach; ?></tbody></table></div></div><?php endif; ?>
<?php require dirname(__FILE__).'/../includes/footer.php'; ?>
