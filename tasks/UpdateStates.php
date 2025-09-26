<?php

/**
 * @author  Vincent Orero
 * @version 2.1
 * @since   2025-09-24
 * @package StopSales2.0
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/Database.php';

use config\Environment;
use PDOException;

$isProduction = Environment::isProduction();
$modo = $isProduction ? "PRODUCCIÓN" : "DESARROLLO";

// Conexión a DB
$pdo = \config\Database::getInstance()->getMysqlConnection();

try {
    // Cambiar state_id=3 a state_id=1 para todos los process_id
    $stmt = $pdo->prepare("UPDATE batch_processes SET state_id = 1, process_message = 'PENDIENTE EN ENVIOS', updated_at = NOW() WHERE state_id = 3");
    $stmt->execute();
    $updatedRows = $stmt->rowCount();
    $logMessage = "[$modo] Actualizados $updatedRows registros de state_id=3 a state_id=1.";

    file_put_contents(__DIR__ . '/../logs/state_update.log', date('Y-m-d H:i:s') . " $logMessage\n", FILE_APPEND);
    echo "[SUCCESS] $logMessage" . PHP_EOL;
} catch (PDOException $e) {
    $errorMessage = "[$modo] Error al actualizar estados: " . $e->getMessage();
    file_put_contents(__DIR__ . '/../logs/state_update.log', date('Y-m-d H:i:s') . " $errorMessage\n", FILE_APPEND);
    echo "[ERROR] $errorMessage" . PHP_EOL;
}
