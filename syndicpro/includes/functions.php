<?php
/**
 * Fonctions utilitaires — compatible PHP 5.x
 */

/** Échappe une valeur pour un affichage HTML sûr. */
function e($valeur)
{
    if ($valeur === null) {
        $valeur = '';
    }
    return htmlspecialchars((string) $valeur, ENT_QUOTES, 'UTF-8');
}

/** Formate une date (chaîne SQL ou 'now') selon un format DateTime. */
function fmtDate($date, $format)
{
    $d = new DateTime($date);
    return $d->format($format);
}

function formaterMontant($montant)
{
    return number_format((float) $montant, 2, ',', ' ') . ' DH';
}

function nomMois($mois)
{
    $noms = array(
        1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril',
        5 => 'Mai', 6 => 'Juin', 7 => 'Juillet', 8 => 'Août',
        9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre',
    );
    $mois = (int) $mois;
    return isset($noms[$mois]) ? $noms[$mois] : (string) $mois;
}

/* ---------------------------------------------------------------
 * Messages flash
 * --------------------------------------------------------------- */
function flash($type, $message)
{
    $_SESSION['flash'][] = array('type' => $type, 'message' => $message);
}

function recupererFlashs()
{
    $flashs = isset($_SESSION['flash']) ? $_SESSION['flash'] : array();
    unset($_SESSION['flash']);
    return $flashs;
}

function rediriger($urlRelative)
{
    header('Location: ' . cheminRelatifVersRacine() . ltrim($urlRelative, '/'));
    exit;
}

/* ---------------------------------------------------------------
 * Règles métier
 * --------------------------------------------------------------- */
function statutCotisation($montantDu, $totalPaye)
{
    $reste = round($montantDu - $totalPaye, 2);

    if ($reste <= 0) {
        return array('libelle' => 'Payé', 'classe' => 'success', 'reste' => 0.0);
    }
    if ($totalPaye > 0) {
        return array('libelle' => 'Partiel', 'classe' => 'warning', 'reste' => $reste);
    }
    return array('libelle' => 'Impayé', 'classe' => 'danger', 'reste' => $reste);
}

function emailValide($email)
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function genererReference($mois, $annee, $id)
{
    return sprintf('REC-%04d-%02d-%03d', $annee, $mois, $id);
}

/** Identifiants des résidences gérées par un syndic (périmètre de ses données). */
function residencesDuSyndic($pdo, $syndicId)
{
    $stmt = $pdo->prepare("SELECT id FROM residences WHERE syndic_id = :sid");
    $stmt->execute(array('sid' => (int) $syndicId));
    $ids = array();
    foreach ($stmt->fetchAll() as $ligne) {
        $ids[] = (int) $ligne['id'];
    }
    return $ids;
}

/** Construit une clause IN (...) sûre. Aucun id => clause toujours fausse. */
function clauseIn($entiers, $prefixe = 'p')
{
    if (!$entiers) {
        return array('sql' => 'IN (NULL)', 'params' => array());
    }
    $placeholders = array();
    $params = array();
    foreach (array_values($entiers) as $i => $val) {
        $placeholders[] = ':' . $prefixe . $i;
        $params[$prefixe . $i] = (int) $val;
    }
    return array('sql' => 'IN (' . implode(',', $placeholders) . ')', 'params' => $params);
}

/* ---------------------------------------------------------------
 * Sécurité : mots de passe et jetons (sans password_hash, absent de PHP < 5.5)
 * --------------------------------------------------------------- */
function jetonAleatoire($octets = 16)
{
    if (function_exists('openssl_random_pseudo_bytes')) {
        $b = openssl_random_pseudo_bytes($octets);
        if ($b !== false && strlen($b) == $octets) {
            return bin2hex($b);
        }
    }
    return substr(md5(uniqid(mt_rand(), true) . microtime()) . sha1(uniqid(mt_rand(), true)), 0, $octets * 2);
}

function empreinte($texte)
{
    return function_exists('hash') ? hash('sha256', $texte) : sha1($texte);
}

/** Comparaison de chaînes à temps constant. */
function comparerChaines($a, $b)
{
    $a = (string) $a;
    $b = (string) $b;
    if (strlen($a) !== strlen($b)) {
        return false;
    }
    $diff = 0;
    for ($i = 0; $i < strlen($a); $i++) {
        $diff |= ord($a[$i]) ^ ord($b[$i]);
    }
    return $diff === 0;
}

/** Hachage salé et itéré (format : s1$sel$empreinte). */
function hasherMotDePasse($mdp, $sel = null)
{
    if ($sel === null) {
        $sel = jetonAleatoire(8);
    }
    $h = empreinte($sel . $mdp);
    for ($i = 0; $i < 2000; $i++) {
        $h = empreinte($h . $sel . $mdp);
    }
    return 's1$' . $sel . '$' . $h;
}

function verifierMotDePasse($mdp, $stocke)
{
    if (substr($stocke, 0, 3) === 's1$') {
        $parts = explode('$', $stocke);
        if (count($parts) !== 3) {
            return false;
        }
        return comparerChaines(hasherMotDePasse($mdp, $parts[1]), $stocke);
    }
    // Compatibilité : anciens hash bcrypt si la fonction existe
    if (substr($stocke, 0, 4) === '$2y$' && function_exists('password_verify')) {
        return password_verify($mdp, $stocke);
    }
    return false;
}

/* ---------------------------------------------------------------
 * Journal d'activité, exports, libellés, graphiques
 * --------------------------------------------------------------- */

/** Adresse IP du visiteur (REMOTE_ADDR uniquement : non falsifiable par l'utilisateur). */
function adresseIp()
{
    return isset($_SERVER['REMOTE_ADDR']) ? substr($_SERVER['REMOTE_ADDR'], 0, 45) : '';
}

/**
 * Enregistre une action dans le journal. Ne bloque jamais l'application :
 * si la table n'existe pas encore (mise à niveau non faite), l'erreur est ignorée.
 */
function journaliser($action, $details = '', $utilisateur = null)
{
    try {
        if ($utilisateur === null && function_exists('utilisateurConnecte')) {
            $utilisateur = utilisateurConnecte();
        }
        $pdo = getPDO();
        $st = $pdo->prepare(
            "INSERT INTO journal_activite (utilisateur_id, utilisateur_nom, role, action, details, adresse_ip)
             VALUES (:uid, :nom, :role, :action, :details, :ip)"
        );
        $st->execute(array(
            'uid' => $utilisateur ? (int) $utilisateur['id'] : null,
            'nom' => $utilisateur ? trim($utilisateur['prenom'] . ' ' . $utilisateur['nom']) : null,
            'role' => $utilisateur ? $utilisateur['role'] : null,
            'action' => substr($action, 0, 60),
            'details' => substr((string) $details, 0, 500),
            'ip' => adresseIp(),
        ));
    } catch (Exception $ex) {
        // journal indisponible : on ignore
    }
}

/** Neutralise les cellules CSV pouvant être interprétées comme formules par Excel. */
function csvCellule($v)
{
    $v = (string) $v;
    $estNombre = preg_match('/^[+-]?\d+([.,]\d+)?$/', $v);
    if ($v !== '' && strpos('=+-@', $v[0]) !== false && !$estNombre) {
        $v = "'" . $v;
    }
    return $v;
}

/** Envoie un fichier CSV (séparateur ; et BOM UTF-8 pour Excel) puis termine le script. */
function telechargerCsv($nomFichier, $entetes, $lignes)
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $nomFichier) . '"');
    header('Pragma: no-cache');
    echo "\xEF\xBB\xBF";
    $sortie = fopen('php://output', 'w');
    fputcsv($sortie, $entetes, ';');
    foreach ($lignes as $ligne) {
        $propre = array();
        foreach ($ligne as $cellule) {
            $propre[] = csvCellule($cellule);
        }
        fputcsv($sortie, $propre, ';');
    }
    fclose($sortie);
    exit;
}

function categoriesDepenses()
{
    return array(
        'EAU_ELECTRICITE' => 'Eau & électricité',
        'NETTOYAGE'       => 'Nettoyage',
        'ASCENSEUR'       => 'Ascenseur',
        'GARDIENNAGE'     => 'Gardiennage',
        'JARDINAGE'       => 'Espaces verts',
        'MAINTENANCE'     => 'Maintenance',
        'ASSURANCE'       => 'Assurance',
        'HONORAIRES'      => 'Honoraires',
        'TRAVAUX'         => 'Travaux',
        'AUTRE'           => 'Autre',
    );
}

function modesPaiementLibelles()
{
    return array('ESPECES' => 'Espèces', 'CHEQUE' => 'Chèque', 'VIREMENT' => 'Virement', 'CARTE' => 'Carte');
}

function pourcentage($partie, $total)
{
    $total = (float) $total;
    if ($total <= 0) {
        return 0;
    }
    return (int) round(((float) $partie / $total) * 100);
}

/** Nom court d'un mois (Janv., Févr., ...) pour les graphiques. */
function moisCourt($m)
{
    $c = array(1 => 'Janv', 2 => 'Févr', 3 => 'Mars', 4 => 'Avr', 5 => 'Mai', 6 => 'Juin',
               7 => 'Juil', 8 => 'Août', 9 => 'Sept', 10 => 'Oct', 11 => 'Nov', 12 => 'Déc');
    return isset($c[(int) $m]) ? $c[(int) $m] : (string) $m;
}

/**
 * Graphique en barres groupées (SVG inline, sans bibliothèque externe).
 * $serie1 / $serie2 : tableaux de valeurs alignés sur $etiquettes.
 */
function graphiqueBarres($etiquettes, $serie1, $serie2, $nom1, $nom2)
{
    $n = count($etiquettes);
    if ($n == 0) {
        return '';
    }
    $max = 1.0;
    foreach ($serie1 as $v) { if ($v > $max) { $max = (float) $v; } }
    foreach ($serie2 as $v) { if ($v > $max) { $max = (float) $v; } }
    // Échelle "propre" : 1, 2, 4, 8 ou 10 × puissance de 10 (graduations lisibles)
    $mag = pow(10, floor(log10($max)));
    $norm = $max / $mag;
    $max = ($norm <= 1 ? 1 : ($norm <= 2 ? 2 : ($norm <= 4 ? 4 : ($norm <= 8 ? 8 : 10)))) * $mag;
    $largeur = 640; $hauteur = 240; $mg = 36; $bas = 28; $haut = 14;
    $zoneH = $hauteur - $bas - $haut;
    $pas = ($largeur - $mg - 10) / $n;
    $bw = max(6, min(26, $pas * 0.32));

    $svg = '<svg class="graphique" viewBox="0 0 ' . $largeur . ' ' . $hauteur . '" role="img" aria-label="Graphique ' . e($nom1) . ' / ' . e($nom2) . '">';
    for ($g = 0; $g <= 4; $g++) {
        $y = $haut + $zoneH - ($zoneH * $g / 4);
        $val = $max * $g / 4;
        $svg .= '<line x1="' . $mg . '" y1="' . round($y, 1) . '" x2="' . ($largeur - 6) . '" y2="' . round($y, 1) . '" class="g-grille"/>';
        $svg .= '<text x="' . ($mg - 6) . '" y="' . round($y + 3, 1) . '" class="g-axe" text-anchor="end">' . ($val >= 1000 ? round($val / 1000, 1) . 'k' : round($val)) . '</text>';
    }
    for ($i = 0; $i < $n; $i++) {
        $cx = $mg + $pas * $i + $pas / 2;
        $h1 = $zoneH * ((float) $serie1[$i] / $max);
        $h2 = $zoneH * ((float) $serie2[$i] / $max);
        $svg .= '<rect x="' . round($cx - $bw - 1, 1) . '" y="' . round($haut + $zoneH - $h1, 1) . '" width="' . round($bw, 1) . '" height="' . round($h1, 1) . '" rx="3" class="g-barre-1"><title>' . e($etiquettes[$i] . ' — ' . $nom1 . ' : ' . formaterMontant($serie1[$i])) . '</title></rect>';
        $svg .= '<rect x="' . round($cx + 1, 1) . '" y="' . round($haut + $zoneH - $h2, 1) . '" width="' . round($bw, 1) . '" height="' . round($h2, 1) . '" rx="3" class="g-barre-2"><title>' . e($etiquettes[$i] . ' — ' . $nom2 . ' : ' . formaterMontant($serie2[$i])) . '</title></rect>';
        $svg .= '<text x="' . round($cx, 1) . '" y="' . ($hauteur - 8) . '" class="g-axe" text-anchor="middle">' . e($etiquettes[$i]) . '</text>';
    }
    $svg .= '</svg>';
    $svg .= '<div class="graphique-legende"><span><i class="pt pt-1"></i>' . e($nom1) . '</span><span><i class="pt pt-2"></i>' . e($nom2) . '</span></div>';
    return $svg;
}

/** Barre de progression HTML. */
function barreProgression($pct, $classe = '')
{
    $pct = max(0, min(100, (int) $pct));
    return '<div class="progression ' . e($classe) . '" role="progressbar" aria-valuenow="' . $pct . '" aria-valuemin="0" aria-valuemax="100"><span style="width:' . $pct . '%"></span></div>';
}

/** Enregistre un justificatif (JPG/PNG/PDF, 5 Mo max). Retourne le nom du fichier ou null. */
function enregistrerJustificatif($champ, $dossierRelatif, &$erreur)
{
    $erreur = '';
    if (!isset($_FILES[$champ]) || $_FILES[$champ]['error'] == UPLOAD_ERR_NO_FILE) {
        return null;
    }
    $f = $_FILES[$champ];
    if ($f['error'] != UPLOAD_ERR_OK) {
        $erreur = 'Le téléversement du fichier a échoué.';
        return null;
    }
    if ($f['size'] > 5 * 1024 * 1024) {
        $erreur = 'Le fichier dépasse 5 Mo.';
        return null;
    }
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, array('jpg', 'jpeg', 'png', 'pdf'))) {
        $erreur = 'Format non accepté (JPG, PNG ou PDF uniquement).';
        return null;
    }
    // Contrôle du contenu réel (signature du fichier), pas seulement de l'extension
    $fh = @fopen($f['tmp_name'], 'rb');
    $debut = $fh ? fread($fh, 8) : '';
    if ($fh) { fclose($fh); }
    $signatureOk = ($ext === 'pdf' && substr($debut, 0, 4) === '%PDF')
                || (($ext === 'jpg' || $ext === 'jpeg') && substr($debut, 0, 3) === "\xFF\xD8\xFF")
                || ($ext === 'png' && substr($debut, 0, 4) === "\x89PNG");
    if (!$signatureOk) {
        $erreur = "Le contenu du fichier ne correspond pas à son format (JPG, PNG ou PDF attendu).";
        return null;
    }
    $dossier = dirname(__FILE__) . '/../' . $dossierRelatif;
    if (!is_dir($dossier)) {
        @mkdir($dossier, 0755, true);
    }
    $nom = date('Ymd_His') . '_' . jetonAleatoire(6) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dossier . '/' . $nom)) {
        $erreur = "Impossible d'enregistrer le fichier sur le serveur.";
        return null;
    }
    return $nom;
}

/** Vrai si la table existe (permet d'afficher un message clair avant la mise à niveau SQL). */
function tableExiste($pdo, $nom)
{
    try {
        $pdo->query('SELECT 1 FROM `' . preg_replace('/[^A-Za-z0-9_]/', '', $nom) . '` LIMIT 1');
        return true;
    } catch (Exception $ex) {
        return false;
    }
}

/** Bloc HTML affiché si une table nécessaire est introuvable et que la mise à jour automatique a échoué. */
function messageModuleNonActive($nomModule)
{
    return '<div class="panneau"><h2>' . icone('settings') . ' Fonction momentanément indisponible</h2>'
         . '<p class="muted">Le module « ' . e($nomModule) . ' » n\'a pas pu être préparé automatiquement (droits insuffisants sur la base de données).</p>'
         . '<p>Contactez l\'administrateur du site : l\'utilisateur MySQL doit pouvoir créer des tables. Le détail est consigné dans <code>logs/erreurs.log</code>.</p></div>';
}

/* ---------------------------------------------------------------
 * Politique de mot de passe, périmètre des copropriétaires, e-mail
 * --------------------------------------------------------------- */

/** Retourne un message d'erreur si le mot de passe est trop faible, sinon une chaîne vide. */
function erreurMotDePasse($mdp)
{
    if (strlen($mdp) < 8) {
        return 'Le mot de passe doit contenir au moins 8 caractères.';
    }
    if (!preg_match('/[A-Za-z]/', $mdp) || !preg_match('/[0-9]/', $mdp)) {
        return 'Le mot de passe doit contenir au moins une lettre et un chiffre.';
    }
    $faibles = array('password', 'password1', 'password123', '12345678', '123456789', 'azerty123', 'azertyuiop', 'motdepasse1', 'motdepasse123', 'qwerty123');
    if (in_array(strtolower($mdp), $faibles)) {
        return 'Ce mot de passe est trop courant : choisissez-en un autre.';
    }
    return '';
}

/** Vérifie le mot de passe actuel d'un utilisateur (exigé avant changement d'e-mail ou de mot de passe). */
function verifierMotDePasseActuel($pdo, $userId, $saisi)
{
    $st = $pdo->prepare('SELECT mot_de_passe FROM utilisateurs WHERE id = :id');
    $st->execute(array('id' => (int) $userId));
    $hash = $st->fetchColumn();
    return $hash !== false && verifierMotDePasse((string) $saisi, $hash);
}

/** Vrai si la colonne existe dans la table (permet de fonctionner avant la mise à niveau SQL). */
function colonneExiste($pdo, $table, $colonne)
{
    static $cache = array();
    $cle = $table . '.' . $colonne;
    if (empty($cache[$cle])) {   // seuls les "oui" sont mémorisés : après une migration on relit l'état réel
        try {
            $pdo->query('SELECT `' . preg_replace('/[^A-Za-z0-9_]/', '', $colonne) . '` FROM `' . preg_replace('/[^A-Za-z0-9_]/', '', $table) . '` LIMIT 1');
            $cache[$cle] = true;
        } catch (Exception $ex) {
            $cache[$cle] = false;
        }
    }
    return $cache[$cle];
}

/**
 * Un syndic ne peut modifier un compte copropriétaire que si TOUS ses appartements
 * sont dans les résidences du syndic, ou s'il l'a créé lui-même et qu'il n'a encore aucun appartement.
 * (empêche de prendre le contrôle du compte d'un propriétaire géré par un autre syndic)
 */
function coproprietaireGerable($pdo, $proprietaireId, $syndicId, $residenceIds)
{
    $proprietaireId = (int) $proprietaireId;
    $st = $pdo->prepare("SELECT id FROM utilisateurs WHERE id = :id AND role = 'PROPRIETAIRE'");
    $st->execute(array('id' => $proprietaireId));
    if (!$st->fetch()) {
        return false;
    }
    $st = $pdo->prepare('SELECT residence_id FROM appartements WHERE proprietaire_id = :id');
    $st->execute(array('id' => $proprietaireId));
    $lignes = $st->fetchAll();
    if (!$lignes) {
        if (colonneExiste($pdo, 'utilisateurs', 'cree_par')) {
            $st = $pdo->prepare('SELECT cree_par FROM utilisateurs WHERE id = :id');
            $st->execute(array('id' => $proprietaireId));
            return (int) $st->fetchColumn() === (int) $syndicId;
        }
        return false;
    }
    foreach ($lignes as $l) {
        if (!in_array((int) $l['residence_id'], $residenceIds)) {
            return false;
        }
    }
    return true;
}

/** URL publique de base (sans slash final), pour les liens envoyés par e-mail. */
function urlPubliqueBase()
{
    if (APP_URL !== '') {
        return rtrim(APP_URL, '/');
    }
    $https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off');
    $hote = isset($_SERVER['HTTP_HOST']) ? preg_replace('/[^A-Za-z0-9.\-:]/', '', $_SERVER['HTTP_HOST']) : 'localhost';
    return ($https ? 'https://' : 'http://') . $hote . rtrim(urlRacineApp(), '/');
}

/** Envoie un e-mail texte via mail(). Retourne true si le serveur l'a accepté. */
function envoyerEmail($destinataire, $sujet, $corps)
{
    $expediteur = MAIL_FROM !== '' ? MAIL_FROM : 'no-reply@' . (isset($_SERVER['HTTP_HOST']) ? preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST']) : 'localhost');
    $entetes = "From: " . APP_NAME . " <" . $expediteur . ">\r\n"
             . "Reply-To: " . $expediteur . "\r\n"
             . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";
    $sujetEncode = '=?UTF-8?B?' . base64_encode($sujet) . '?=';
    return @mail($destinataire, $sujetEncode, $corps, $entetes);
}

/**
 * Copropriétaires que ce syndic a le droit de voir et d'affecter :
 * ceux dont tous les appartements sont dans ses résidences (au moins un),
 * plus ceux qu'il a créés et qui n'ont pas encore d'appartement.
 */
function proprietairesDuPerimetre($pdo, $syndicId, $residenceIds)
{
    $in = clauseIn($residenceIds, 'rp');
    $sql = "SELECT u.id, u.nom, u.prenom FROM utilisateurs u
            WHERE u.role = 'PROPRIETAIRE' AND u.actif = 1
              AND NOT EXISTS (SELECT 1 FROM appartements a2 WHERE a2.proprietaire_id = u.id AND NOT (a2.residence_id {$in['sql']}))
              AND (EXISTS (SELECT 1 FROM appartements a3 WHERE a3.proprietaire_id = u.id)";
    $params = $in['params'];
    if (colonneExiste($pdo, 'utilisateurs', 'cree_par')) {
        $sql .= " OR u.cree_par = :sidp";
        $params['sidp'] = (int) $syndicId;
    }
    $sql .= ") ORDER BY u.nom, u.prenom";
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

/** Tente la mise à niveau automatique de la base ; retourne true si elle a réussi. */
function migrerBaseSiPossible($pdo)
{
    require_once dirname(__FILE__) . '/migrations.php';
    return migrerBase($pdo);
}

/**
 * Liste de points de vigilance sécurité affichés à l'administrateur.
 * Chaque entrée : array('niveau' => 'danger'|'warning', 'texte' => '...').
 */
function diagnosticSecurite($pdo)
{
    $racine = dirname(__FILE__) . '/..';
    $p = array();
    if (file_exists($racine . '/install.php')) {
        $p[] = array('niveau' => 'danger', 'texte' => "Le fichier install.php est encore présent sur le serveur : supprimez-le (FTP / gestionnaire de fichiers).");
    }
    if (!file_exists($racine . '/config/config.local.php')) {
        $p[] = array('niveau' => 'warning', 'texte' => "Aucun fichier config/config.local.php : l'application utilise les réglages par défaut (identifiants MySQL root).");
    }
    if (APP_ENV === 'dev') {
        $p[] = array('niveau' => 'danger', 'texte' => "Le mode « dev » est actif (erreurs techniques visibles). Mettez APP_ENV à 'production'.");
    }
    $https = (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') || (isset($_SERVER['SERVER_PORT']) && $_SERVER['SERVER_PORT'] == 443);
    if (!$https && !in_array(isset($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : '', array('localhost', '127.0.0.1'))) {
        $p[] = array('niveau' => 'danger', 'texte' => "Le site n'est pas servi en HTTPS : les mots de passe circulent en clair. Activez le certificat SSL de votre hébergeur.");
    }
    // comptes de démonstration (mot de passe connu publiquement)
    try {
        $st = $pdo->query("SELECT email, mot_de_passe FROM utilisateurs");
        $nb = 0;
        foreach ($st->fetchAll() as $u) {
            if (verifierMotDePasse('password123', $u['mot_de_passe'])) { $nb++; }
        }
        if ($nb > 0) {
            $p[] = array('niveau' => 'danger', 'texte' => $nb . " compte(s) utilisent le mot de passe de démonstration « password123 » : changez-le ou désactivez ces comptes (Gestion Utilisateurs).");
        }
    } catch (Exception $ex) {
    }
    $logs = $racine . '/logs';
    if (!is_dir($logs) || !is_writable($logs)) {
        $p[] = array('niveau' => 'warning', 'texte' => "Le dossier logs/ n'est pas accessible en écriture : les erreurs ne peuvent pas être consignées.");
    }
    return $p;
}

/* ---------------------------------------------------------------
 * Icônes vectorielles (SVG en ligne, héritent de la couleur du texte)
 * --------------------------------------------------------------- */
function icone($nom, $classe = '')
{
    static $traces = array(
        'home' => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h5v-6h4v6h5V10"/>',
        'users' => '<circle cx="9" cy="8" r="3.2"/><path d="M3 20c0-3.3 2.7-6 6-6s6 2.7 6 6"/><circle cx="17.5" cy="9" r="2.4"/><path d="M17 14.2c2.4.3 4 2.2 4 4.8"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"/>',
        'building' => '<rect x="4" y="3" width="16" height="18" rx="1.5"/><path d="M9 7h2M13 7h2M9 11h2M13 11h2M9 15h2M13 15h2"/>',
        'door' => '<rect x="6" y="3" width="12" height="18" rx="1.5"/><path d="M14.5 12h.01"/>',
        'card' => '<rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="M2.5 10h19M6 15h4"/>',
        'receipt' => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
        'alert' => '<path d="M12 3.5l9.5 16.5h-19z"/><path d="M12 10v4.5M12 17.5h.01"/>',
        'chart' => '<path d="M4 4v16h16"/><path d="M8 16v-4M12 16V8M16 16v-6"/>',
        'trend' => '<path d="M3 17l6-6 4 4 8-8"/><path d="M15 7h6v6"/>',
        'calculator' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8.5 7h7M8.5 12h.01M12 12h.01M15.5 12h.01M8.5 16h.01M12 16h.01M15.5 16h.01"/>',
        'calendar' => '<rect x="3.5" y="5" width="17" height="15" rx="2"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
        'megaphone' => '<path d="M3 11v3a1 1 0 001 1h3l8 4V6L7 10H4a1 1 0 00-1 1z"/><path d="M19 9a4 4 0 010 6"/>',
        'file' => '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M10 13h6M10 17h6"/>',
        'clipboard' => '<rect x="6" y="4" width="12" height="17" rx="2"/><path d="M9 4h6v3H9zM9 12h6M9 16h6"/>',
        'tool' => '<path d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.8-3.8a6 6 0 01-7.9 7.9l-6.9 6.9a2.1 2.1 0 01-3-3l6.9-6.9A6 6 0 0118.1 2.5z"/>',
        'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 2.5v3M12 18.5v3M2.5 12h3M18.5 12h3M5.3 5.3l2.1 2.1M16.6 16.6l2.1 2.1M18.7 5.3l-2.1 2.1M7.4 16.6l-2.1 2.1"/>',
        'shield' => '<path d="M12 3l8 3v6c0 4.5-3.2 7.8-8 9-4.8-1.2-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'lock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 018 0v3"/>',
        'download' => '<path d="M12 4v11M7.5 10.5L12 15l4.5-4.5M5 20h14"/>',
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'search' => '<circle cx="10.5" cy="10.5" r="6.5"/><path d="M15.5 15.5L21 21"/>',
        'edit' => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="M13.5 6.5l4 4"/>',
        'print' => '<path d="M7 9V3h10v6"/><rect x="4" y="9" width="16" height="8" rx="2"/><path d="M7 14h10v7H7z"/>',
        'database' => '<ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v12c0 1.7 3.1 3 7 3s7-1.3 7-3V6M5 12c0 1.7 3.1 3 7 3s7-1.3 7-3"/>',
        'save' => '<path d="M5 3h11l3 3v15H5z"/><path d="M8 3v6h7V3M8 21v-7h8v7"/>',
        'mail' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3.5 7l8.5 6 8.5-6"/>',
        'phone' => '<path d="M6 3h3l2 5-2.5 1.5a11 11 0 006 6L16 13l5 2v3a2 2 0 01-2 2A16 16 0 014 5a2 2 0 012-2z"/>',
        'check' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
        'x' => '<path d="M6 6l12 12M18 6L6 18"/>',
        'arrow-right' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'arrow-left' => '<path d="M19 12H5M11 6l-6 6 6 6"/>',
        'logout' => '<path d="M10 4H5v16h5M15 8l4 4-4 4M19 12H9"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>',
    );
    if (!isset($traces[$nom])) {
        return '';
    }
    return '<svg class="ico' . ($classe !== '' ? ' ' . $classe : '') . '" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $traces[$nom] . '</svg>';
}

/** Libellés lisibles des actions du journal d'activité. */
function libellesActionsJournal()
{
    return array(
        'CONNEXION' => array('Connexion', 'success'),
        'DECONNEXION' => array('Déconnexion', 'secondary'),
        'CONNEXION_BLOQUEE' => array('Connexion bloquée', 'danger'),
        'PAIEMENT_ENREGISTRE' => array('Paiement enregistré', 'success'),
        'DEMANDE_ACCEPTEE' => array('Demande acceptée', 'success'),
        'DEMANDE_REFUSEE' => array('Demande refusée', 'danger'),
        'APPELS_GENERES' => array('Appels générés', 'warning'),
        'DEPENSE_AJOUTEE' => array('Dépense ajoutée', 'warning'),
        'DEPENSE_MODIFIEE' => array('Dépense modifiée', 'warning'),
        'DEPENSE_SUPPRIMEE' => array('Dépense supprimée', 'danger'),
        'AG_CREEE' => array('AG planifiée', 'warning'),
        'AG_MODIFIEE' => array('AG modifiée', 'warning'),
        'AG_SUPPRIMEE' => array('AG supprimée', 'danger'),
        'RELANCE_EDITEE' => array('Relance éditée', 'warning'),
        'EXPORT_CSV' => array('Export CSV', 'secondary'),
        'UTILISATEUR_CREE' => array('Compte créé', 'warning'),
        'UTILISATEUR_MODIFIE' => array('Compte modifié', 'warning'),
        'UTILISATEUR_STATUT' => array('Compte activé/désactivé', 'warning'),
        'COPROPRIETAIRE_CREE' => array('Copropriétaire créé', 'warning'),
        'COPROPRIETAIRE_MODIFIE' => array('Copropriétaire modifié', 'warning'),
        'PROFIL_SECURITE' => array('Sécurité du profil', 'warning'),
        'MDP_OUBLIE' => array('Mot de passe oublié', 'secondary'),
        'MDP_REINITIALISE' => array('Mot de passe réinitialisé', 'warning'),
        'SAUVEGARDE' => array('Sauvegarde téléchargée', 'secondary'),
        'DOCUMENT_CONSULTE' => array('Document consulté', 'secondary'),
    );
}
