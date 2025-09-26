<?php

/**
 * @author  Volkan Cekmez Moll
 * @version 1.0
 * @since   2025-03-19
 * @package StopSales2.0
 */

namespace src\controllers;

use config\Environment;
use Exception;
use src\services\BacknetService;

class BacknetController
{
    private $service;

    public function __construct()
    {
        $this->service = new BacknetService(Environment::isProduction());
    }

    public function mostrarLogs($params = [])
    {
        $this->service->obtenerLogs();
        require_once __DIR__ . '/../views/LogsBacknet.php';
    }

    public function ejecutarProceso($params = [])
    {
        try {
            $this->service->procesarParos();
        } catch (Exception $e) {
            //echo json_encode(["status" => "error", "message" => $e->getMessage()]);
        }
    }
}
