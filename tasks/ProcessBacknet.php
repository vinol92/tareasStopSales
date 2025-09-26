<?php
/**
 * @author  Volkan Cekmez Moll
 * @version 2.1
 * @since   2025-03-28
 * @package StopSales2.0
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/Database.php';

use config\Environment;
use src\services\BacknetService;

$isProduction = Environment::isProduction();

$service = new BacknetService($isProduction);
$modo = $isProduction ? "PRODUCCIÓN" : "DESARROLLO";

try {
    $service->procesarParos();
    echo "[SUCCESS] Proceso Backnet ejecutado correctamente en modo $modo" . PHP_EOL;
} catch (Exception $e) {
    echo "[ERROR] en modo $modo: " . $e->getMessage() . PHP_EOL;
}