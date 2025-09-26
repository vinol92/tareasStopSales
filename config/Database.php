<?php
/**
 * @author  Volkan Cekmez Moll
 * @version 1.0
 * @since   2025-03-19
 * @package StopSales2.0
 */

namespace config;

use PDO;
use Exception;

class Database {
    private static $instance = null;
    private $mysqlConnection;
    private $odbcConnection;

    private function __construct() {
        $settings = require __DIR__ . '/Settings.php';

        // Conexión a MySQL (Backnet)
        try {
            $dsn = "mysql:host={$settings['MYSQL_HOST']};dbname={$settings['MYSQL_DB']};charset=utf8";
            $this->mysqlConnection = new PDO($dsn, $settings['MYSQL_USER'], $settings['MYSQL_PASS']);
            $this->mysqlConnection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch (Exception $e) {
            die("Error de conexión a MySQL: " . $e->getMessage());
        }

        // Conexión a ODBC (AS400)
        try {
            $this->odbcConnection = odbc_connect($settings['ODBC_DSN'], $settings['ODBC_USER'], $settings['ODBC_PASS']);
            if (!$this->odbcConnection) {
                throw new Exception("Error de conexión a ODBC: " . \odbc_errormsg());
            }
        } catch (Exception $e) {
            die("Error de conexión a ODBC: " . $e->getMessage());
        }
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getMysqlConnection() {
        return $this->mysqlConnection;
    }

    public function getOdbcConnection() {
        return $this->odbcConnection;
    }
}
