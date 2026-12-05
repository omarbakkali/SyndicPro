<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('SYNDIC'));
$pdo = getPDO();
$syndicId = (int) $utilisateur['id'];
$residenceIds = residencesDuSyndic($pdo, $syndicId);

$annee = (int) (isset($_GET['annee']) && $_GET['annee'] !== '' ? $_GET['annee'] : date('Y'));
$filtreRes = isset($_GET['residence_id']) ? (int) $_GET['residence_id'] : 0;
if ($filtreRes > 0 && in_array($filtreRes, $residenceIds)) {
    $perimetre = array($filtreRes);
} else {
    $filtreRes = 0;
    $perimetre = $residenceIds;
}
$in = clauseIn($perimetre, 'r');
$categories = categoriesDepenses();

/* Appels de cotisation par mois */
$st = $pdo->prepare("SELECT c.mois, SUM(c.montant_du) AS total
                     FROM cotisations c JOIN appartements a ON a.id = c.appartement_id
                     WHERE a.residence_id {$in['sql']} AND c.annee = :annee GROUP BY c.mois");
$st->execute(array_merge($in['params'], array('annee' => $annee)));
$appels = array_fill(1, 12, 0.0);
foreach ($st->fetchAll() as $l) { $appels[(int) $l['mois']] = (float) $l['total']; }

/* Encaissements par mois (date réelle du paiement) */
$st = $pdo->prepare("SELECT MONTH(p.date_paiement) AS mois, SUM(p.montant_paye) AS total
                     FROM paiements p JOIN cotisations c ON c.id = p.cotisation_id
                     JOIN appartements a ON a.id = c.appartement_id
                     WHERE a.residence_id {$in['sql']} AND YEAR(p.date_paiement) = :annee
                     GROUP BY MONTH(p.date_paiement)");
$st->execute(array_merge($in['params'], array('annee' => $annee)));
$recettes = array_fill(1, 12, 0.0);
foreach ($st->fetchAll() as $l) { $recettes[(int) $l['mois']] = (float) $l['total']; }

/* Dépenses par mois et par catégorie */
$depensesMois = array_fill(1, 12, 0.0);
$depensesCat = array();
try {
    $st = $pdo->prepare("SELECT MONTH(date_depense) AS mois, categorie, SUM(montant) AS total FROM depenses
                         WHERE residence_id {$in['sql']} AND YEAR(date_depense) = :annee
                         GROUP BY MONTH(date_depense), categorie");
    $st->execute(array_merge($in['params'], array('annee' => $annee)));
    foreach ($st->fetchAll() as $l) {
        $depensesMois[(int) $l['mois']] += (float) $l['total'];
        $depensesCat[$l['categorie']] = (isset($depensesCat[$l['categorie']]) ? $depensesCat[$l['categorie']] : 0) + (float) $l['total'];
    }
} catch (Exception $ex) {
    $depensesCat = array();
}
arsort($depensesCat);

$totalAppels = array_sum($appels);
$totalRecettes = array_sum($recettes);
$totalDepenses = array_sum($depensesMois);
$solde = $totalRecettes - $totalDepenses;
$tauxRecouvrement = pourcentage($totalRecettes, $totalAppels);

/* Détail par résidence */
$stRes = $pdo->prepare("SELECT id, nom FROM residences WHERE syndic_id = :sid ORDER BY nom");
$stRes->execute(array('sid' => $syndicId));
$residences = $stRes->fetchAll();

$parResidence = array();
foreach ($residences as $r) {
    if ($filtreRes && (int) $r['id'] !== $filtreRes) { continue; }
    $rid = (int) $r['id'];
    $s = $pdo->prepare("SELECT COALESCE(SUM(c.montant_du),0) FROM cotisations c JOIN appartements a ON a.id=c.appartement_id
                        WHERE a.residence_id = :rid AND c.annee = :an");
    $s->execute(array('rid' => $rid, 'an' => $annee));
    $a = (float) $s->fetchColumn();
    $s = $pdo->prepare("SELECT COALESCE(SUM(p.montant_paye),0) FROM paiements p JOIN cotisations c ON c.id=p.cotisation_id
                        JOIN appartements a ON a.id=c.appartement_id
                        WHERE a.residence_id = :rid AND YEAR(p.date_paiement) = :an");
    $s->execute(array('rid' => $rid, 'an' => $annee));
    $rec = (float) $s->fetchColumn();
    $dep = 0.0;
    try {
        $s = $pdo->prepare("SELECT COALESCE(SUM(montant),0) FROM depenses WHERE residence_id = :rid AND YEAR(date_depense) = :an");
        $s->execute(array('rid' => $rid, 'an' => $annee));
        $dep = (float) $s->fetchColumn();
    } catch (Exception $ex) {
    }
    $parResidence[] = array('nom' => $r['nom'], 'appels' => $a, 'recettes' => $rec, 'depenses' => $dep);
}

/* Export CSV mensuel */
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $lignes = array();
    for ($m = 1; $m <= 12; $m++) {
        $lignes[] = array(nomMois($m), number_format($appels[$m], 2, ',', ''), number_format($recettes[$m], 2, ',', ''),
            number_format($depensesMois[$m], 2, ',', ''), number_format($recettes[$m] - $depensesMois[$m], 2, ',', ''));
    }
    $lignes[] = array('TOTAL', number_format($totalAppels, 2, ',', ''), number_format($totalRecettes, 2, ',', ''),
        number_format($totalDepenses, 2, ',', ''), number_format($solde, 2, ',', ''));
    journaliser('EXPORT_CSV', 'Bilan ' . $annee);
    telechargerCsv('bilan_' . $annee . '.csv', array('Mois', 'Appels (DH)', 'Encaissements (DH)', 'Dépenses (DH)', 'Solde (DH)'), $lignes);
}

$etiquettes = array();
$s1 = array();
$s2 = array();
for ($m = 1; $m <= 12; $m++) {
    $etiquettes[] = moisCourt($m);
    $s1[] = $recettes[$m];
    $s2[] = $depensesMois[$m];
}

$titrePage = 'Bilan financier';
$filAriane = 'Espace Syndic / Comptabilité / Bilan ' . $annee;
$pageActive = 'bilan';
require dirname(__FILE__) . '/../includes/header.php';
?>

<div class="panneau no-print">
    <form method="get" class="filtres-barre">
        <div class="form-groupe" style="margin-bottom:0;">
            <label>Exercice</label>
            <input type="number" name="annee" class="form-control" style="width:110px;" value="<?php echo (int) $annee; ?>">
        </div>
        <div class="form-groupe" style="margin-bottom:0;">
            <label>Résidence</label>
            <select name="residence_id" class="form-control">
                <option value="">Toutes mes résidences</option>
                <?php foreach ($residences as $r): ?>
                    <option value="<?php echo (int) $r['id']; ?>" <?php echo $filtreRes === (int) $r['id'] ? 'selected' : ''; ?>><?php echo e($r['nom']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button type="submit" class="btn btn-secondaire">Afficher</button>
        <a class="btn btn-primaire" href="bilan.php?annee=<?php echo (int) $annee; ?>&amp;residence_id=<?php echo (int) $filtreRes; ?>&amp;export=csv"><?php echo icone('download'); ?> Export CSV</a>
        <button type="button" class="btn btn-secondaire" onclick="window.print()"><?php echo icone('print'); ?> Imprimer / PDF</button>
    </form>
</div>

<div class="print-titre">
    <h2>Bilan financier <?php echo (int) $annee; ?></h2>
    <p><?php echo $filtreRes ? e($parResidence ? $parResidence[0]['nom'] : '') : 'Ensemble des résidences gérées'; ?> — édité le <?php echo date('d/m/Y'); ?> par <?php echo e($utilisateur['prenom'] . ' ' . $utilisateur['nom']); ?></p>
</div>

<div class="grille-indicateurs">
    <div class="carte-indicateur">
        <div class="valeur"><?php echo formaterMontant($totalAppels); ?></div>
        <div class="libelle">Cotisations appelées</div>
    </div>
    <div class="carte-indicateur accent-vert">
        <div class="valeur"><?php echo formaterMontant($totalRecettes); ?></div>
        <div class="libelle">Encaissements</div>
    </div>
    <div class="carte-indicateur accent-rouge">
        <div class="valeur"><?php echo formaterMontant($totalDepenses); ?></div>
        <div class="libelle">Dépenses</div>
    </div>
    <div class="carte-indicateur <?php echo $solde >= 0 ? 'accent-vert' : 'accent-rouge'; ?>">
        <div class="valeur"><?php echo ($solde >= 0 ? '+' : '−') . formaterMontant(abs($solde)); ?></div>
        <div class="libelle">Solde de trésorerie</div>
    </div>
    <div class="carte-indicateur accent-orange">
        <div class="valeur"><?php echo $tauxRecouvrement; ?> %</div>
        <div class="libelle">Taux de recouvrement</div>
    </div>
</div>

<div class="panneau">
    <h2>Encaissements et dépenses par mois</h2>
    <?php echo graphiqueBarres($etiquettes, $s1, $s2, 'Encaissements', 'Dépenses'); ?>
</div>

<div class="panneau">
    <h2>Détail mensuel</h2>
    <div class="table-responsive">
    <table class="table-syndic">
        <thead><tr><th>Mois</th><th>Appelé</th><th>Encaissé</th><th>Dépenses</th><th>Solde du mois</th></tr></thead>
        <tbody>
        <?php for ($m = 1; $m <= 12; $m++): $sm = $recettes[$m] - $depensesMois[$m]; ?>
            <tr>
                <td><?php echo e(nomMois($m)); ?></td>
                <td><?php echo formaterMontant($appels[$m]); ?></td>
                <td style="color:#15803d;"><?php echo formaterMontant($recettes[$m]); ?></td>
                <td style="color:#b91c1c;"><?php echo formaterMontant($depensesMois[$m]); ?></td>
                <td><strong style="color:<?php echo $sm >= 0 ? '#15803d' : '#b91c1c'; ?>;"><?php echo formaterMontant($sm); ?></strong></td>
            </tr>
        <?php endfor; ?>
            <tr class="ligne-total">
                <td>Total <?php echo (int) $annee; ?></td>
                <td><?php echo formaterMontant($totalAppels); ?></td>
                <td><?php echo formaterMontant($totalRecettes); ?></td>
                <td><?php echo formaterMontant($totalDepenses); ?></td>
                <td><?php echo formaterMontant($solde); ?></td>
            </tr>
        </tbody>
    </table>
    </div>
</div>

<?php if (count($parResidence) > 1): ?>
<div class="panneau">
    <h2>Comparaison par résidence</h2>
    <div class="table-responsive">
    <table class="table-syndic">
        <thead><tr><th>Résidence</th><th>Appelé</th><th>Encaissé</th><th>Recouvrement</th><th>Dépenses</th><th>Solde</th></tr></thead>
        <tbody>
        <?php foreach ($parResidence as $pr): $sr = $pr['recettes'] - $pr['depenses']; $tx = pourcentage($pr['recettes'], $pr['appels']); ?>
            <tr>
                <td><strong><?php echo e($pr['nom']); ?></strong></td>
                <td><?php echo formaterMontant($pr['appels']); ?></td>
                <td><?php echo formaterMontant($pr['recettes']); ?></td>
                <td style="min-width:140px;"><?php echo barreProgression($tx, $tx >= 80 ? '' : 'alerte'); ?><small><?php echo $tx; ?> %</small></td>
                <td><?php echo formaterMontant($pr['depenses']); ?></td>
                <td><strong style="color:<?php echo $sr >= 0 ? '#15803d' : '#b91c1c'; ?>;"><?php echo formaterMontant($sr); ?></strong></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

<?php if ($depensesCat): ?>
<div class="panneau">
    <h2>Dépenses par poste</h2>
    <?php foreach ($depensesCat as $cat => $val): $pct = pourcentage($val, $totalDepenses); ?>
        <div class="ligne-repartition">
            <span class="rep-nom"><?php echo e($categories[$cat]); ?></span>
            <?php echo barreProgression($pct); ?>
            <span class="rep-val"><?php echo formaterMontant($val); ?> <small>(<?php echo $pct; ?> %)</small></span>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php require dirname(__FILE__) . '/../includes/footer.php'; ?>
