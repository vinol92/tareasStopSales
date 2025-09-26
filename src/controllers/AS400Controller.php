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
use src\services\AS400Service;


class AS400Controller
{
    private $service;


    public function __construct()
    {
        $this->service = new AS400Service(Environment::isProduction());
    }


    public function mostrarLogs()
    {
        $this->service->obtenerLogs();
        require_once __DIR__ . '/../views/LogsAS400.php';
    }


    public function ejecutarProceso()
    {
        try {
            $this->service->procesarParos();
        } catch (Exception $e) {
            //echo json_encode(["status" => "error", "message" => $e->getMessage()]);
        }
    }
}
