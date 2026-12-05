<?php
require_once dirname(__FILE__) . '/../includes/auth.php';
require_once dirname(__FILE__) . '/../includes/functions.php';

$utilisateur = exigerRole(array('ADMIN'));
$pdo = getPDO();

// Tables dont on exporte la structure mais pas le contenu (jetons et tentatives : données sensibles et temporaires)
$sansDonnees = array('tentatives_connexion', 'reinitialisations_mdp');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifierCSRF(isset($_POST['csrf']) ? $_POST['csrf'] : null)) {
        flash('danger', 'Jeton de sécurité invalide, veuillez réessayer.');
        rediriger('admin/sauvegarde.php');
    }
    @set_time_limit(300);
    journaliser('SAUVEGARDE', 'Export SQL complet de la base');
    $nomFichier = 'sauvegarde_' . preg_replace('/[^A-Za-z0-9_]/', '', DB_NAME) . '_' . date('Ymd_His') . '.sql';
    header('Content-Type: application/sql; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $nomFichier . '"');
    header('Cache-Control: no-store');

    echo "-- Sauvegarde " . APP_NAME . " v" . APP_VERSION . " — " . date('d/m/Y H:i:s') . "\n";
    echo "-- Pour restaurer : phpMyAdmin > base de données > Importer.\n";
    echo "-- Les pièces jointes (dossier uploads/) ne sont PAS incluses : copiez-les par FTP.\n\n";
    echo "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n";

    $tables = array();
    foreach ($pdo->query('SHOW TABLES')->fetchAll() as $ligne) {
        $v = array_values($ligne);
        $tables[] = $v[0];
    }
    foreach ($tables as $t) {
        $cree = $pdo->query('SHOW CREATE TABLE `' . str_replace('`', '', $t) . '`')->fetch();
        $cree = array_values($cree);
        echo "-- ----------------------------\n-- Table : {$t}\n-- ----------------------------\n";
        echo "DROP TABLE IF EXISTS `{$t}`;\n" . $cree[1] . ";\n\n";
        if (in_array($t, $sansDonnees)) {
            continue;
        }
        $offset = 0;
        $pas = 500;
        while (true) {
            $lignes = $pdo->query('SELECT * FROM `' . str_replace('`', '', $t) . '` LIMIT ' . $pas . ' OFFSET ' . $offset)->fetchAll();
            if (!$lignes) {
                break;
            }
            $colonnes = '`' . implode('`, `', array_keys($lignes[0])) . '`';
            echo "INSERT INTO `{$t}` ({$colonnes}) VALUES\n";
            $blocs = array();
            foreach ($lignes as $l) {
                $vals = array();
                foreach ($l as $v) {
                    $vals[] = ($v === null) ? 'NULL' : $pdo->quote((string) $v);
                }
                $blocs[] = '(' . implode(', ', $vals) . ')';
            }
            echo implode(",\n", $blocs) . ";\n";
            $offset += $pas;
            if (count($lignes) < $pas) {
                break;
            }
        }
        echo "\n";
    }
    echo "SET FOREIGN_KEY_CHECKS=1;\n-- Fin de la sauvegarde\n";
    exit;
}

// Informations d'affichage
$infos = array();
foreach ($pdo->query('SHOW TABLES')->fetchAll() as $ligne) {
    $v = array_values($ligne);
    $n = (int) $pdo->query('SELECT COUNT(*) FROM `' . str_replace('`', '', $v[0]) . '`')->fetchColumn();
    $infos[] = array($v[0], $n);
}
$taillesUploads = 0;
$nbFichiers = 0;
foreach (array('justificatifs', 'depenses') as $d) {
    $dir = dirname(__FILE__) . '/../uploads/' . $d;
    if (is_dir($dir)) {
        foreach (scandir($dir) as $f) {
            if ($f[0] !== '.' && is_file($dir . '/' . $f)) { $taillesUploads += filesize($dir . '/' . $f); $nbFichiers++; }
        }
    }
}
$jeton = jetonCSRF();
$titrePage = 'Sauvegarde';
$filAriane = 'Espace Administrateur / Sauvegarde & maintenance';
$pageActive = 'sauvegarde';
require dirname(__FILE__) . '/../includes/header.php';
?>

<div class="panneau">
    <h2><?php echo icone('save'); ?> Sauvegarder la base de données</h2>
    <p class="muted">Téléchargez une copie complète (utilisateurs, résidences, cotisations, paiements, dépenses…) au format SQL. Faites-le régulièrement, et avant toute mise à jour de l'application.</p>
    <form method="post">
        <input type="hidden" name="csrf" value="<?php echo e($jeton); ?>">
        <button type="submit" class="btn btn-primaire"><?php echo icone('download'); ?> Télécharger la sauvegarde (.sql)</button>
    </form>
    <div class="bandeau-securite" style="margin-top:18px;"><span aria-hidden="true"><?php echo icone('lock'); ?></span><div>Ce fichier contient les empreintes des mots de passe et des données personnelles : conservez-le dans un endroit sûr et ne l'envoyez jamais par e-mail non chiffré. Les <strong><?php echo (int) $nbFichiers; ?> pièce(s) jointe(s)</strong> (<?php echo e(number_format($taillesUploads / 1048576, 2, ',', ' ')); ?> Mo, dossier <code>uploads/</code>) ne sont pas incluses : copiez-les aussi par FTP.</div></div>
</div>

<div class="panneau">
    <h2><?php echo icone('clipboard'); ?> Contenu de la base</h2>
    <div class="table-responsive">
    <table class="table-syndic">
        <thead><tr><th>Table</th><th>Enregistrements</th></tr></thead>
        <tbody>
        <?php foreach ($infos as $i): ?>
            <tr><td><code><?php echo e($i[0]); ?></code></td><td><?php echo (int) $i[1]; ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<div class="panneau">
    <h2><?php echo icone('info'); ?> Informations techniques</h2>
    <p class="muted">PHP <?php echo e(PHP_VERSION); ?> · Environnement : <strong><?php echo e(APP_ENV); ?></strong> · Déconnexion automatique après <?php echo (int) SESSION_DUREE_MIN; ?> min d'inactivité.</p>
</div>

<?php require dirname(__FILE__) . '/../includes/footer.php'; ?>
