<?php

/**
 * @author  Vincent Orero
 * @version 2.1
 * @since   2025-09-24
 * @package StopSales2.0
 */

namespace src\controllers;

use config\Database;
use config\Environment;
use PDOException;

class StateController
{
    private $pdo;
    private $modo;

    public function __construct()
    {
        $this->pdo = Database::getInstance()->getMysqlConnection();
        $this->modo = Environment::isProduction() ? "PRODUCCIÓN" : "DESARROLLO";
    }

    public function updateStates($params = [])
    {
        try {
            // Cambiar state_id=3 a state_id=1 para todos los process_id (1=Backnet, 2=AS400)
            $stmt = $this->pdo->prepare("UPDATE batch_processes SET state_id = 1, process_message = 'PENDIENTE EN ENVIOS', updated_at = NOW() WHERE state_id = 3");
            $stmt->execute();
            $updatedRows = $stmt->rowCount();
            $logMessage = "[$this->modo] Actualizados $updatedRows registros de state_id=3 a state_id=1.";

            file_put_contents(__DIR__ . '/../../logs/state_update.log', date('Y-m-d H:i:s') . " $logMessage\n", FILE_APPEND);
            echo json_encode(['status' => 'success', 'message' => $logMessage]);
        } catch (PDOException $e) {
            $errorMessage = "[$this->modo] Error al actualizar estados: " . $e->getMessage();
            file_put_contents(__DIR__ . '/../../logs/state_update.log', date('Y-m-d H:i:s') . " $errorMessage\n", FILE_APPEND);
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => $errorMessage]);
        }
    }
}
