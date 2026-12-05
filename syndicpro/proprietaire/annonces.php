<?php
require_once dirname(__FILE__).'/../includes/auth.php';
require_once dirname(__FILE__).'/../includes/functions.php';

$utilisateur = exigerRole(array('PROPRIETAIRE'));
$pdo = getPDO();

$st = $pdo->prepare("SELECT DISTINCT r.id FROM appartements a
                     JOIN residences r ON r.id=a.residence_id
                     WHERE a.proprietaire_id=:uid");
$st->execute(array('uid' => $utilisateur['id']));
$ids = array();
foreach ($st->fetchAll() as $x) {
    $ids[] = (int) $x['id'];
}
$in = clauseIn($ids, 'r');

$st = $pdo->prepare("SELECT an.*, res.nom AS residence, u.prenom, u.nom AS nom_auteur
                     FROM annonces an
                     JOIN residences res ON res.id=an.residence_id
                     JOIN utilisateurs u ON u.id=an.auteur_id
                     WHERE an.residence_id {$in['sql']}
                     ORDER BY an.important DESC, an.date_publication DESC");
$st->execute($in['params']);
$annonces = $st->fetchAll();

$titrePage = 'Annonces de ma résidence';
$filAriane = 'Espace Résidant / Informations et communications';
$pageActive = 'annonces';
require dirname(__FILE__).'/../includes/header.php';
?>

<section class="communication-hero">
    <div class="communication-hero-icon" aria-hidden="true"><?php echo icone('megaphone'); ?></div>
    <div class="communication-hero-copy">
        <span class="communication-kicker">VOTRE RÉSIDENCE · ACTUALITÉS</span>
        <h2>Informations et communications</h2>
        <p>Retrouvez ici les informations publiées par votre syndic.</p>
    </div>
    <div class="communication-counter">
        <strong><?php echo count($annonces); ?></strong>
        <span><?php echo count($annonces) > 1 ? 'annonces' : 'annonce'; ?></span>
    </div>
</section>

<section class="panneau communication-list">
    <div class="section-heading">
        <div>
            <span class="section-kicker">RESTEZ INFORMÉ</span>
            <h2>Les dernières annonces</h2>
        </div>
        <span class="section-count"><?php echo count($annonces); ?> publication(s)</span>
    </div>

    <?php if (!$annonces): ?>
        <div class="communication-empty">
            <span class="empty-icon" aria-hidden="true"><?php echo icone('megaphone'); ?></span>
            <strong>Aucune annonce pour le moment</strong>
            <p>Les nouvelles communications de votre syndic apparaîtront ici.</p>
        </div>
    <?php else: ?>
        <div class="communication-items">
        <?php foreach ($annonces as $a): ?>
            <article class="communication-item<?php echo !empty($a['important']) ? ' is-important' : ''; ?>">
                <div class="communication-item-mark" aria-hidden="true"></div>
                <div class="communication-item-content">
                    <div class="communication-item-heading">
                        <h3><?php echo e($a['titre']); ?></h3>
                        <?php if (!empty($a['important'])): ?>
                            <span class="badge-statut warning">Important</span>
                        <?php endif; ?>
                    </div>
                    <p class="communication-message"><?php echo nl2br(e($a['contenu'])); ?></p>
                    <div class="communication-meta">
                        <span>⌂ <?php echo e($a['residence']); ?></span>
                        <span>Publié le <?php echo e(date('d/m/Y à H:i', strtotime($a['date_publication']))); ?></span>
                        <span>Par <?php echo e($a['prenom'].' '.$a['nom_auteur']); ?></span>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require dirname(__FILE__).'/../includes/footer.php'; ?>
