<?php
require_once dirname(__FILE__) . '/includes/auth.php';
require_once dirname(__FILE__) . '/includes/functions.php';
journaliser('DECONNEXION', '');
deconnecter();
header('Location: login.php');
exit;
