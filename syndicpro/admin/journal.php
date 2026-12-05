<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('ADMIN'));
$pdo = getPDO();

$libellesAction = libellesActionsJournal();

$fAction = isset($_GET['action']) && isset($libellesAction[$_GET['action']]) ? $_GET['action'] : '';
$fRecherche = trim(isset($_GET['q']) ? $_GET['q'] : '');
$page = max(1, (int) (isset($_GET['page']) ? $_GET['page'] : 1));
$parPage = 25;

$where = ' WHERE 1=1';
$params = array();
if ($fAction !== '') { $where .= ' AND action = :action'; $params['action'] = $fAction; }
if ($fRecherche !== '') {
    $where .= ' AND (utilisateur_nom LIKE :q1 OR details LIKE :q2 OR adresse_ip LIKE :q3)';
    $params['q1'] = $params['q2'] = $params['q3'] = '%' . $fRecherche . '%';
}

$lignes = array();
$total = 0;
$tableAbsente = false;
try {
    $st = $pdo->prepare('SELECT COUNT(*) FROM journal_activite' . $where);
    $st->execute($params);
    $total = (int) $st->fetchColumn();
    $pages = max(1, (int) ceil($total / $parPage));
    $page = min($page, $pages);
    $offset = ($page - 1) * $parPage;
    $st = $pdo->prepare('SELECT * FROM journal_activite' . $where . ' ORDER BY id DESC LIMIT ' . (int) $parPage . ' OFFSET ' . (int) $offset);
    $st->execute($params);
    $lignes = $st->fetchAll();
} catch (Exception $ex) {
    $tableAbsente = true;
    $pages = 1;
}

if (!$tableAbsente && isset($_GET['export']) && $_GET['export'] === 'csv') {
    $st = $pdo->prepare('SELECT * FROM journal_activite' . $where . ' ORDER BY id DESC LIMIT 5000');
    $st->execute($params);
    $out = array();
    foreach ($st->fetchAll() as $l) {
        $out[] = array($l['date_action'], $l['utilisateur_nom'], $l['role'], $l['action'], $l['details'], $l['adresse_ip']);
    }
    telechargerCsv('journal_activite_' . date('Y-m-d') . '.csv', array('Date', 'Utilisateur', 'Rôle', 'Action', 'Détails', 'IP'), $out);
}

$titrePage = "Journal d'activité";
$filAriane = 'Espace Administrateur / Sécurité et traçabilité';
$pageActive = 'journal';
require dirname(__FILE__) . '/../includes/header.php';
$base = array('action' => $fAction, 'q' => $fRecherche);
?>

<?php if ($tableAbsente): ?>
    <div class="alerte alerte-warning">Le journal d'activité est momentanément indisponible. Rechargez la page ; si le message persiste, consultez <code>logs/erreurs.log</code>.</div>
<?php else: ?>
<div class="panneau">
    <form method="get" class="filtres-barre">
        <div class="form-groupe" style="margin-bottom:0;">
            <label>Action</label>
            <select name="action" class="form-control">
                <option value="">Toutes</option>
                <?php foreach ($libellesAction as $k => $v): ?>
                    <option value="<?php echo e($k); ?>" <?php echo $fAction === $k ? 'selected' : ''; ?>><?php echo e($v[0]); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-groupe" style="margin-bottom:0;">
            <label>Recherche</label>
            <input name="q" class="form-control" placeholder="Nom, détail, IP…" value="<?php echo e($fRecherche); ?>">
        </div>
        <button type="submit" class="btn btn-secondaire"><?php echo icone('search'); ?> Filtrer</button>
        <a href="journal.php" class="btn btn-secondaire">Réinitialiser</a>
        <a href="journal.php?<?php echo e(http_build_query($base + array('export' => 'csv'))); ?>" class="btn btn-primaire"><?php echo icone('download'); ?> Export CSV</a>
    </form>
</div>

<div class="panneau">
    <h2><?php echo (int) $total; ?> événement(s)</h2>
    <?php if (!$lignes): ?>
        <p class="vide">Aucun événement enregistré pour ces critères.</p>
    <?php else: ?>
    <div class="table-responsive">
    <table class="table-syndic">
        <thead><tr><th>Date</th><th>Utilisateur</th><th>Action</th><th>Détails</th><th>Adresse IP</th></tr></thead>
        <tbody>
        <?php foreach ($lignes as $l):
            $a = isset($libellesAction[$l['action']]) ? $libellesAction[$l['action']] : array($l['action'], 'secondary'); ?>
            <tr>
                <td style="white-space:nowrap;"><?php echo e(fmtDate($l['date_action'], 'd/m/Y H:i:s')); ?></td>
                <td><?php echo $l['utilisateur_nom'] ? '<strong>' . e($l['utilisateur_nom']) . '</strong><br><small>' . e($l['role']) . '</small>' : '<span style="color:#9ca3af;">—</span>'; ?></td>
                <td><span class="badge-statut <?php echo e($a[1]); ?>"><?php echo e($a[0]); ?></span></td>
                <td><?php echo e($l['details']); ?></td>
                <td><code><?php echo e($l['adresse_ip']); ?></code></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php if ($pages > 1): ?>
    <div class="pagination">
        <?php if ($page > 1): ?><a class="btn btn-secondaire btn-petit" href="journal.php?<?php echo e(http_build_query($base + array('page' => $page - 1))); ?>">← Précédent</a><?php endif; ?>
        <span>Page <?php echo (int) $page; ?> / <?php echo (int) $pages; ?></span>
        <?php if ($page < $pages): ?><a class="btn btn-secondaire btn-petit" href="journal.php?<?php echo e(http_build_query($base + array('page' => $page + 1))); ?>">Suivant →</a><?php endif; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php require dirname(__FILE__) . '/../includes/footer.php'; ?>
