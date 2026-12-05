<?php
/**
 * Passerelle de téléchargement des pièces jointes (justificatifs de paiement, factures).
 * Les dossiers uploads/ sont fermés à l'accès direct : tout passe ici, avec contrôle des droits.
 */
require_once dirname(__FILE__) . '/includes/auth.php';
require_once dirname(__FILE__) . '/includes/functions.php';

$utilisateur = exigerRole(array('ADMIN', 'SYNDIC', 'PROPRIETAIRE'));
$pdo = getPDO();
$type = isset($_GET['type']) ? $_GET['type'] : '';
$id = (int) (isset($_GET['id']) ? $_GET['id'] : 0);

$fichier = null;
$dossier = null;

if ($type === 'justificatif') {
    $st = $pdo->prepare("SELECT dp.justificatif, dp.proprietaire_id, a.residence_id
                         FROM demandes_paiement dp
                         JOIN cotisations c ON c.id = dp.cotisation_id
                         JOIN appartements a ON a.id = c.appartement_id
                         WHERE dp.id = :id");
    $st->execute(array('id' => $id));
    $l = $st->fetch();
    if ($l && $l['justificatif']) {
        $autorise = false;
        if ($utilisateur['role'] === 'ADMIN') {
            $autorise = true;
        } elseif ($utilisateur['role'] === 'PROPRIETAIRE') {
            $autorise = ((int) $l['proprietaire_id'] === (int) $utilisateur['id']);
        } elseif ($utilisateur['role'] === 'SYNDIC') {
            $autorise = in_array((int) $l['residence_id'], residencesDuSyndic($pdo, (int) $utilisateur['id']));
        }
        if ($autorise) {
            $fichier = $l['justificatif'];
            $dossier = 'uploads/justificatifs';
        }
    }
} elseif ($type === 'depense') {
    $st = $pdo->prepare("SELECT justificatif, residence_id FROM depenses WHERE id = :id");
    $st->execute(array('id' => $id));
    $l = $st->fetch();
    if ($l && $l['justificatif']) {
        $autorise = ($utilisateur['role'] === 'ADMIN')
            || ($utilisateur['role'] === 'SYNDIC' && in_array((int) $l['residence_id'], residencesDuSyndic($pdo, (int) $utilisateur['id'])));
        if ($autorise) {
            $fichier = $l['justificatif'];
            $dossier = 'uploads/depenses';
        }
    }
}

if ($fichier === null) {
    afficherPageErreur(404, 'Document introuvable', "Ce document n'existe pas ou vous n'avez pas le droit de le consulter.");
    exit;
}

$chemin = dirname(__FILE__) . '/' . $dossier . '/' . basename($fichier);
if (!is_file($chemin)) {
    afficherPageErreur(404, 'Document introuvable', "Le fichier n'est plus disponible sur le serveur.");
    exit;
}

$ext = strtolower(pathinfo($chemin, PATHINFO_EXTENSION));
$types = array('pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png');
if (!isset($types[$ext])) {
    afficherPageErreur(404, 'Document introuvable', "Format de fichier non pris en charge.");
    exit;
}

journaliser('DOCUMENT_CONSULTE', $type . ' n°' . $id, $utilisateur);
header('Content-Type: ' . $types[$ext]);
header('Content-Length: ' . filesize($chemin));
header('Content-Disposition: inline; filename="document-' . $id . '.' . $ext . '"');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox");
header('Cache-Control: private, max-age=0, no-store');
readfile($chemin);
exit;
