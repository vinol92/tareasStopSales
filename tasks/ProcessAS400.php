<?php
/**
 * @author  Volkan Cekmez Moll
 * @version 2.1
 * @since   2025-03-19
 * @package StopSales2.0
 */

 require_once __DIR__ . '/../vendor/autoload.php';
 require_once __DIR__ . '/../config/Database.php';

use config\Environment;
use src\services\AS400Service;
 
 $isProduction = Environment::isProduction();
 
 $service = new AS400Service($isProduction);
 $modo = $isProduction ? "PRODUCCIÓN" : "DESARROLLO";
 
 try {
     $service->procesarParos();
     echo "[SUCCESS] Proceso AS400 ejecutado correctamente en modo $modo" . PHP_EOL;
 } catch (Exception $e) {
     echo "[ERROR] en modo $modo: " . $e->getMessage() . PHP_EOL;
 }
 
