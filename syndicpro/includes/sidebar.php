<?php
/**
 * Attend les variables suivantes définies par la page appelante :
 *   $utilisateur  -> tableau de l'utilisateur connecté (issu de exigerRole)
 *   $pageActive   -> identifiant de la page courante (pour le surlignage)
 *   $racine       -> "" ou "../" selon la profondeur du dossier courant
 */
$racine = cheminRelatifVersRacine();

$menusParRole = array(
    'ADMIN' => array(
        array('id' => 'dashboard',    'icone' => 'home', 'libelle' => 'Tableau de Bord',    'href' => 'admin/dashboard.php'),
        array('id' => 'utilisateurs', 'icone' => 'users', 'libelle' => 'Gestion Utilisateurs','href' => 'admin/utilisateurs.php'),
        array('id' => 'syndics',      'icone' => 'building', 'libelle' => 'Gestion Syndics',     'href' => 'admin/syndics.php'),
        array('id' => 'journal',      'icone' => 'shield', 'libelle' => "Journal d'activité",  'href' => 'admin/journal.php'),
        array('id' => 'sauvegarde',   'icone' => 'database', 'libelle' => 'Sauvegarde',          'href' => 'admin/sauvegarde.php'),
        array('id' => 'parametres',   'icone' => 'settings', 'libelle' => 'Paramètres Système',  'href' => 'admin/parametres.php'),
    ),
    'SYNDIC' => array(
        array('id' => 'dashboard',       'icone' => 'home', 'libelle' => "Vue d'ensemble",         'href' => 'syndic/dashboard.php'),
        array('id' => 'coproprietaires', 'icone' => 'user', 'libelle' => 'Copropriétaires',        'href' => 'syndic/coproprietaires.php'),
        array('id' => 'appartements',    'icone' => 'door', 'libelle' => 'Appartements',           'href' => 'syndic/appartements.php'),
        array('id' => 'cotisations',     'icone' => 'card', 'libelle' => 'Cotisations & Paiements','href' => 'syndic/cotisations.php'),
        array('id' => 'demandes_paiement','icone' => 'receipt', 'libelle' => 'Demandes de paiement', 'href' => 'syndic/demandes_paiement.php'),
        array('id' => 'impayes',         'icone' => 'alert', 'libelle' => 'Suivi des Impayés',      'href' => 'syndic/impayes.php', 'alerte' => true),
        array('id' => 'depenses',        'icone' => 'calculator', 'libelle' => 'Dépenses & Charges',     'href' => 'syndic/depenses.php'),
        array('id' => 'bilan',           'icone' => 'trend', 'libelle' => 'Bilan financier',        'href' => 'syndic/bilan.php'),
        array('id' => 'assemblees',      'icone' => 'calendar', 'libelle' => 'Assemblées générales',   'href' => 'syndic/assemblees.php'),
        array('id' => 'reclamations',    'icone' => 'tool', 'libelle' => 'Réclamations',            'href' => 'syndic/reclamations.php'),
        array('id' => 'annonces',        'icone' => 'megaphone', 'libelle' => 'Annonces',                 'href' => 'syndic/annonces.php'),
    ),
    'PROPRIETAIRE' => array(
        array('id' => 'appartement', 'icone' => 'home', 'libelle' => 'Mon Appartement',        'href' => 'proprietaire/dashboard.php'),
        array('id' => 'cotisations', 'icone' => 'card', 'libelle' => 'Mes Cotisations & Reçus','href' => 'proprietaire/cotisations.php'),
        array('id' => 'situation',   'icone' => 'chart', 'libelle' => 'Situation Financière',   'href' => 'proprietaire/situation.php'),
        array('id' => 'reclamations','icone' => 'tool', 'libelle' => 'Mes Réclamations',       'href' => 'proprietaire/reclamations.php'),
        array('id' => 'annonces',    'icone' => 'megaphone', 'libelle' => 'Annonces résidence',      'href' => 'proprietaire/annonces.php'),
        array('id' => 'assemblees',  'icone' => 'calendar', 'libelle' => 'Assemblées générales',    'href' => 'proprietaire/assemblees.php'),
        array('id' => 'profil',      'icone' => 'user', 'libelle' => 'Mon Profil',             'href' => 'proprietaire/profil.php'),
    ),
);

$libellesRole = array(
    'ADMIN' => 'Administrateur',
    'SYNDIC' => 'Syndic',
    'PROPRIETAIRE' => 'Propriétaire',
);

$menu = (isset($menusParRole[$utilisateur['role']]) ? $menusParRole[$utilisateur['role']] : array());

/* Pastilles de comptage (syndic) : impayés, demandes de paiement, réclamations */
$pastilles = array();
if ($utilisateur['role'] === 'SYNDIC') {
    try {
        $pdoMenu = getPDO();
        $idsMenu = residencesDuSyndic($pdoMenu, (int) $utilisateur['id']);
        $inMenu = clauseIn($idsMenu, 'pm');
        $st = $pdoMenu->prepare("SELECT COUNT(*) FROM cotisations c JOIN appartements a ON a.id = c.appartement_id
                                 LEFT JOIN (SELECT cotisation_id, SUM(montant_paye) AS t FROM paiements GROUP BY cotisation_id) p ON p.cotisation_id = c.id
                                 WHERE a.residence_id {$inMenu['sql']} AND COALESCE(p.t,0) < c.montant_du
                                   AND (c.annee < :an OR (c.annee = :an2 AND c.mois < :mo))");
        $st->execute($inMenu['params'] + array('an' => (int) date('Y'), 'an2' => (int) date('Y'), 'mo' => (int) date('n')));
        $pastilles['impayes'] = array((int) $st->fetchColumn(), '');
        $st = $pdoMenu->prepare("SELECT COUNT(*) FROM demandes_paiement dp JOIN cotisations c ON c.id = dp.cotisation_id
                                 JOIN appartements a ON a.id = c.appartement_id
                                 WHERE a.residence_id {$inMenu['sql']} AND dp.statut = 'EN_ATTENTE'");
        $st->execute($inMenu['params']);
        $pastilles['demandes_paiement'] = array((int) $st->fetchColumn(), 'douce');
        $st = $pdoMenu->prepare("SELECT COUNT(*) FROM reclamations r JOIN appartements a ON a.id = r.appartement_id
                                 WHERE a.residence_id {$inMenu['sql']} AND r.statut = 'NOUVELLE'");
        $st->execute($inMenu['params']);
        $pastilles['reclamations'] = array((int) $st->fetchColumn(), 'douce');
    } catch (Exception $ex) {
        $pastilles = array();
    }
}
?>
<aside class="sidebar" id="menu-principal">
    <div class="marque">
        <span class="marque-nom"><span class="marque-logo" aria-hidden="true"><?php echo icone('home'); ?></span><?php echo e(APP_NAME); ?></span>
        <span class="badge-role"><?php echo  e((isset($libellesRole[$utilisateur['role']]) ? $libellesRole[$utilisateur['role']] : '')) ; ?></span>
    </div>
    <nav>
        <?php foreach ($menu as $item): ?>
            <a href="<?php echo  $racine . e($item['href']) ; ?>"
               class="<?php echo  (isset($pageActive) ? $pageActive : '') === $item['id'] ? 'actif' : '' ; ?> <?php echo  !empty($item['alerte']) ? 'lien-alerte' : '' ; ?>">
                <span class="ico-menu"><?php echo icone($item['icone']); ?></span> <?php echo  e($item['libelle']) ; ?>
                <?php if (!empty($pastilles[$item['id']][0])): ?><span class="pastille <?php echo e($pastilles[$item['id']][1]); ?>" title="À traiter"><?php echo (int) $pastilles[$item['id']][0]; ?></span><?php endif; ?>
            </a>
        <?php endforeach; ?>
    </nav>
    <div class="pied">
        <a href="<?php echo  $racine ; ?>logout.php" onclick="return confirm('Se déconnecter ?');">
            <?php echo icone('logout'); ?> Déconnexion
        </a>
    </div>
</aside>
