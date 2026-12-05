<?php
require_once dirname(__FILE__).'/../includes/auth.php';
require_once dirname(__FILE__).'/../includes/functions.php';

$utilisateur = exigerRole(array('SYNDIC'));
$pdo = getPDO();
$ids = residencesDuSyndic($pdo, (int) $utilisateur['id']);
$in = clauseIn($ids, 'r');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifierCSRF(isset($_POST['csrf']) ? $_POST['csrf'] : null)) {
        flash('danger', 'Session expirée. Veuillez réessayer.');
        rediriger('syndic/annonces.php');
    }

    $action = isset($_POST['action']) ? $_POST['action'] : 'publier';
    $id = (int) (isset($_POST['annonce_id']) ? $_POST['annonce_id'] : 0);

    if ($action === 'supprimer') {
        $st = $pdo->prepare("DELETE FROM annonces
                             WHERE id=:id
                             AND residence_id IN (SELECT id FROM residences WHERE syndic_id=:sid)");
        $st->execute(array('id' => $id, 'sid' => $utilisateur['id']));
        if ($st) {
            flash('success', 'L’annonce a été supprimée.');
        }
        rediriger('syndic/annonces.php');
    }

    $rid = (int) (isset($_POST['residence_id']) ? $_POST['residence_id'] : 0);
    $titre = trim(isset($_POST['titre']) ? $_POST['titre'] : '');
    $contenu = trim(isset($_POST['contenu']) ? $_POST['contenu'] : '');
    $important = !empty($_POST['important']) ? 1 : 0;

    $check = $pdo->prepare("SELECT id FROM residences WHERE id=:id AND syndic_id=:sid");
    $check->execute(array('id' => $rid, 'sid' => $utilisateur['id']));

    if (!$check->fetch() || $titre === '' || $contenu === '') {
        flash('danger', 'Veuillez sélectionner une résidence et renseigner le titre et le message.');
    } elseif ($action === 'modifier') {
        $st = $pdo->prepare("UPDATE annonces
                             SET residence_id=:r, titre=:t, contenu=:c, important=:i
                             WHERE id=:id
                             AND residence_id IN (SELECT id FROM residences WHERE syndic_id=:sid)");
        $st->execute(array('r' => $rid, 't' => $titre, 'c' => $contenu, 'i' => $important,
                           'id' => $id, 'sid' => $utilisateur['id']));
        flash('success', 'L’annonce a été mise à jour.');
    } else {
        $st = $pdo->prepare("INSERT INTO annonces
                             (residence_id, auteur_id, titre, contenu, important)
                             VALUES (:r, :u, :t, :c, :i)");
        $st->execute(array('r' => $rid, 'u' => $utilisateur['id'], 't' => $titre,
                           'c' => $contenu, 'i' => $important));
        flash('success', 'Votre annonce a été publiée pour les copropriétaires.');
    }
    rediriger('syndic/annonces.php');
}

$st = $pdo->prepare("SELECT id, nom FROM residences WHERE syndic_id=:sid ORDER BY nom");
$st->execute(array('sid' => $utilisateur['id']));
$residences = $st->fetchAll();

$edit = null;
if (!empty($_GET['modifier'])) {
    $st = $pdo->prepare("SELECT an.* FROM annonces an
                         JOIN residences r ON r.id=an.residence_id
                         WHERE an.id=:id AND r.syndic_id=:sid");
    $st->execute(array('id' => (int) $_GET['modifier'], 'sid' => $utilisateur['id']));
    $edit = $st->fetch();
}

$st = $pdo->prepare("SELECT an.*, res.nom AS residence
                     FROM annonces an
                     JOIN residences res ON res.id=an.residence_id
                     WHERE an.residence_id {$in['sql']}
                     ORDER BY an.date_publication DESC");
$st->execute($in['params']);
$annonces = $st->fetchAll();
$jeton = jetonCSRF();

$titrePage = 'Annonces résidence';
$filAriane = 'Espace Syndic / Communication';
$pageActive = 'annonces';
require dirname(__FILE__).'/../includes/header.php';
?>

<section class="communication-hero syndic-communication-hero">
    <div class="communication-hero-icon" aria-hidden="true"><?php echo icone('megaphone'); ?></div>
    <div class="communication-hero-copy">
        <span class="communication-kicker">ESPACE SYNDIC · COMMUNICATION</span>
        <h2>Informer avec clarté</h2>
        <p>Publiez et gérez les informations destinées aux copropriétaires de vos résidences.</p>
    </div>
    <div class="communication-counter">
        <strong><?php echo count($annonces); ?></strong>
        <span><?php echo count($annonces) > 1 ? 'annonces publiées' : 'annonce publiée'; ?></span>
    </div>
</section>

<section class="panneau announcement-form-panel">
    <div class="section-heading">
        <div>
            <span class="section-kicker"><?php echo $edit ? 'MISE À JOUR' : 'NOUVELLE PUBLICATION'; ?></span>
            <h2><?php echo $edit ? 'Modifier une annonce' : 'Créer une annonce'; ?></h2>
            <p class="muted">Travaux, réunions, maintenance, coupures d’eau ou informations importantes.</p>
        </div>
        <span class="form-heading-icon" aria-hidden="true"><?php echo icone('edit'); ?></span>
    </div>

    <?php if (!$residences): ?>
        <div class="communication-empty">
            <strong>Aucune résidence ne vous est assignée</strong>
            <p>Contactez l’administrateur pour gérer les communications d’une résidence.</p>
        </div>
    <?php else: ?>
        <form method="post" class="announcement-form">
            <input type="hidden" name="csrf" value="<?php echo e($jeton); ?>">
            <input type="hidden" name="action" value="<?php echo $edit ? 'modifier' : 'publier'; ?>">
            <?php if ($edit): ?>
                <input type="hidden" name="annonce_id" value="<?php echo (int) $edit['id']; ?>">
            <?php endif; ?>

            <div class="form-row">
                <div class="form-groupe">
                    <label for="residence_id">Résidence concernée</label>
                    <select class="form-control" id="residence_id" name="residence_id" required>
                        <?php foreach ($residences as $r): ?>
                            <option value="<?php echo (int) $r['id']; ?>" <?php echo $edit && (int) $edit['residence_id'] === (int) $r['id'] ? 'selected' : ''; ?>>
                                <?php echo e($r['nom']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-groupe">
                    <label for="titre">Titre de l’annonce</label>
                    <input class="form-control" id="titre" name="titre" maxlength="150" required
                           value="<?php echo $edit ? e($edit['titre']) : ''; ?>"
                           placeholder="Ex. Entretien de l’ascenseur">
                </div>
            </div>

            <div class="form-groupe">
                <label for="contenu">Votre message</label>
                <textarea class="form-control" id="contenu" name="contenu" rows="5" required
                          placeholder="Rédigez votre message aux copropriétaires..."><?php echo $edit ? e($edit['contenu']) : ''; ?></textarea>
            </div>

            <label class="checkline">
                <input type="checkbox" name="important" value="1" <?php echo $edit && !empty($edit['important']) ? 'checked' : ''; ?>>
                <span>Signaler cette publication comme importante</span>
            </label>

            <div class="form-actions">
                <button class="btn btn-primaire" type="submit"><?php echo $edit ? 'Enregistrer les modifications' : 'Publier l’annonce'; ?></button>
                <?php if ($edit): ?>
                    <a href="annonces.php" class="btn btn-secondaire">Annuler</a>
                <?php endif; ?>
            </div>
        </form>
    <?php endif; ?>
</section>

<section class="panneau communication-list">
    <div class="section-heading">
        <div>
            <span class="section-kicker">CENTRE DE COMMUNICATION</span>
            <h2>Vos annonces</h2>
        </div>
        <span class="section-count"><?php echo count($annonces); ?> publication(s)</span>
    </div>

    <?php if (!$annonces): ?>
        <div class="communication-empty">
            <span class="empty-icon" aria-hidden="true"><?php echo icone('megaphone'); ?></span>
            <strong>Vous n’avez pas encore publié d’annonce</strong>
            <p>Votre première publication apparaîtra ici et sera visible par les copropriétaires concernés.</p>
        </div>
    <?php else: ?>
        <div class="communication-items">
        <?php foreach ($annonces as $a): ?>
            <article class="communication-item syndic-announcement<?php echo !empty($a['important']) ? ' is-important' : ''; ?>">
                <div class="communication-item-mark" aria-hidden="true"></div>
                <div class="communication-item-content">
                    <div class="communication-item-heading">
                        <div>
                            <h3><?php echo e($a['titre']); ?></h3>
                            <div class="communication-meta">
                                <span>⌂ <?php echo e($a['residence']); ?></span>
                                <span>Publié le <?php echo e(date('d/m/Y à H:i', strtotime($a['date_publication']))); ?></span>
                            </div>
                        </div>
                        <?php if (!empty($a['important'])): ?>
                            <span class="badge-statut warning">Important</span>
                        <?php endif; ?>
                    </div>
                    <p class="communication-message"><?php echo nl2br(e($a['contenu'])); ?></p>
                    <div class="announcement-actions">
                        <a class="btn btn-secondaire btn-petit" href="annonces.php?modifier=<?php echo (int) $a['id']; ?>"><?php echo icone('edit'); ?> Modifier</a>
                        <form method="post" onsubmit="return confirm('Voulez-vous vraiment supprimer définitivement cette annonce ?');">
                            <input type="hidden" name="csrf" value="<?php echo e($jeton); ?>">
                            <input type="hidden" name="action" value="supprimer">
                            <input type="hidden" name="annonce_id" value="<?php echo (int) $a['id']; ?>">
                            <button class="btn btn-danger btn-petit" type="submit">⌫ Supprimer</button>
                        </form>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php require dirname(__FILE__).'/../includes/footer.php'; ?>
