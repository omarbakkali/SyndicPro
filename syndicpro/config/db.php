<?php
/**
 * Accès à la base de données — compatible PHP 5.x (testé en visant PHP 5.2)
 * --------------------------------------------------------------------------
 * Cette couche choisit automatiquement le premier pilote disponible :
 *   1) PDO_MYSQL   2) mysqli   3) mysql_* (ancienne extension)
 * Elle expose la même interface que PDO (prepare / execute / fetch / fetchAll
 * / fetchColumn / query / lastInsertId / beginTransaction / commit / rollBack)
 * afin que le reste de l'application n'ait pas à se soucier du pilote.
 *
 * >>> Les identifiants se règlent dans config/config.local.php. <<<
 */

// Les identifiants se règlent dans config/config.local.php (voir config.local.php.example).
require_once dirname(__FILE__) . '/config.php';

$__drv = getenv('SYNDIC_DB_DRIVER');           // pour forcer un pilote (tests) : pdo | mysqli | mysql
define('DB_DRIVER', $__drv ? $__drv : 'auto');

class DbStatement
{
    var $db;
    var $sql;
    var $rows = array();
    var $pos = 0;

    function __construct($db, $sql)
    {
        $this->db = $db;
        $this->sql = $sql;
    }

    function execute($params = array())
    {
        $res = $this->db->run($this->sql, $params);
        $this->rows = is_array($res) ? $res : array();
        $this->pos = 0;
        return true;
    }

    function fetch()
    {
        if ($this->pos < count($this->rows)) {
            return $this->rows[$this->pos++];
        }
        return false;
    }

    function fetchAll()
    {
        $reste = array_slice($this->rows, $this->pos);
        $this->pos = count($this->rows);
        return $reste;
    }

    function fetchColumn()
    {
        $ligne = $this->fetch();
        if ($ligne === false) {
            return false;
        }
        $valeurs = array_values($ligne);
        return $valeurs[0];
    }
}

class Db
{
    var $driver;
    var $link;
    var $params_courants = array();

    function __construct()
    {
        $choix = DB_DRIVER;
        if ($choix == 'auto') {
            if (class_exists('PDO') && extension_loaded('pdo_mysql')) {
                $choix = 'pdo';
            } elseif (function_exists('mysqli_connect')) {
                $choix = 'mysqli';
            } elseif (function_exists('mysql_connect')) {
                $choix = 'mysql';
            } else {
                throw new Exception("Aucune extension MySQL disponible. Activez pdo_mysql, mysqli ou mysql dans php.ini.");
            }
        }
        $this->driver = $choix;

        if ($choix == 'pdo') {
            $this->link = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME, DB_USER, DB_PASS);
            $this->link->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } elseif ($choix == 'mysqli') {
            $this->link = mysqli_connect(DB_HOST, DB_USER, DB_PASS, DB_NAME);
            if (!$this->link) {
                throw new Exception(mysqli_connect_error());
            }
        } else {
            $this->link = mysql_connect(DB_HOST, DB_USER, DB_PASS);
            if (!$this->link) {
                throw new Exception(mysql_error());
            }
            if (!mysql_select_db(DB_NAME, $this->link)) {
                throw new Exception(mysql_error($this->link));
            }
        }
        try {
            $this->run("SET NAMES utf8mb4");
        } catch (Exception $e) {
            $this->run("SET NAMES utf8");
        }
    }

    function prepare($sql)
    {
        return new DbStatement($this, $sql);
    }

    function query($sql)
    {
        $st = new DbStatement($this, $sql);
        $st->execute();
        return $st;
    }

    function beginTransaction() { $this->run("START TRANSACTION"); return true; }
    function commit()           { $this->run("COMMIT"); return true; }
    function rollBack()         { $this->run("ROLLBACK"); return true; }

    function lastInsertId()
    {
        if ($this->driver == 'pdo')    return $this->link->lastInsertId();
        if ($this->driver == 'mysqli') return mysqli_insert_id($this->link);
        return mysql_insert_id($this->link);
    }

    /** Protège et met entre apostrophes une valeur PHP pour l'injecter dans le SQL. */
    function quote($v)
    {
        if ($v === null)   return 'NULL';
        if (is_bool($v))   return $v ? '1' : '0';
        if (is_int($v))    return (string) $v;
        if (is_float($v))  return sprintf('%F', $v);
        $v = (string) $v;
        if ($this->driver == 'pdo')    return $this->link->quote($v);
        if ($this->driver == 'mysqli') return "'" . mysqli_real_escape_string($this->link, $v) . "'";
        return "'" . mysql_real_escape_string($v, $this->link) . "'";
    }

    /** Callback de preg_replace_callback : remplace :nom par la valeur protégée. */
    function remplacerParametre($m)
    {
        $cle = $m[1];
        if (!array_key_exists($cle, $this->params_courants)) {
            throw new Exception("Paramètre SQL manquant : " . $cle);
        }
        return $this->quote($this->params_courants[$cle]);
    }

    /**
     * Exécute une requête. Retourne un tableau de lignes (SELECT) ou true.
     */
    function run($sql, $params = array())
    {
        if ($params) {
            $this->params_courants = $params;
            $sql = preg_replace_callback('/:([A-Za-z_][A-Za-z0-9_]*)/', array($this, 'remplacerParametre'), $sql);
        }

        $rows = array();

        if ($this->driver == 'pdo') {
            if (preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN)/i', $sql)) {
                $r = $this->link->query($sql);
                $rows = $r->fetchAll(PDO::FETCH_ASSOC);
                return $rows;
            }
            $this->link->exec($sql);
            return true;
        }

        if ($this->driver == 'mysqli') {
            $r = mysqli_query($this->link, $sql);
            if ($r === false) {
                throw new Exception(mysqli_error($this->link));
            }
            if ($r === true) {
                return true;
            }
            while ($ligne = mysqli_fetch_assoc($r)) {
                $rows[] = $ligne;
            }
            mysqli_free_result($r);
            return $rows;
        }

        $r = mysql_query($sql, $this->link);
        if ($r === false) {
            throw new Exception(mysql_error($this->link));
        }
        if ($r === true) {
            return true;
        }
        while ($ligne = mysql_fetch_assoc($r)) {
            $rows[] = $ligne;
        }
        mysql_free_result($r);
        return $rows;
    }
}

/** Retourne l'unique connexion (nom conservé pour compatibilité avec le reste du code). */
function getPDO()
{
    static $db = null;

    if ($db === null) {
        try {
            $db = new Db();
        } catch (Exception $e) {
            ecrireLog('Connexion base de données impossible : ' . $e->getMessage());
            if (APP_ENV !== 'dev') {
                afficherPageErreur(500, 'Service momentanément indisponible',
                    'La connexion à la base de données est impossible. Réessayez dans quelques instants ; si le problème persiste, contactez l’administrateur.');
                exit;
            }
            header('HTTP/1.1 500 Internal Server Error');
            die(
                '<div style="font-family:sans-serif;max-width:600px;margin:80px auto;' .
                'padding:24px;border:1px solid #f1c40f;background:#fffbea;">' .
                '<h2 style="color:#b7791f;margin-top:0;">Erreur de connexion à la base de données</h2>' .
                '<p>Vérifiez que MySQL est démarré, que les identifiants de <code>config/db.php</code> ' .
                'sont corrects et que <code>sql/schema.sql</code> a bien été importé.</p>' .
                '<p style="color:#888;font-size:13px;">Détail : ' . htmlspecialchars($e->getMessage()) . '</p></div>'
            );
        }
    }
    return $db;
}
