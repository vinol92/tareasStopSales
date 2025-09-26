<?php
/**
 * @author  Volkan Cekmez Moll
 * @version 1.0
 * @since   2025-03-19
 * @package StopSales2.0
 */

namespace src\services;

use src\models\BatchProcess;
use src\models\Logger;
use Exception;

class StopSalesService {
    protected $db;

    public function __construct($db) {
        $this->db = $db;
    }

    // public function procesarParos($tipo) {
    //     try {
    //         $batchProcess = new BatchProcess($this->db);
    //         $lotes = $batchProcess->getLotesPendientes($tipo);
            
    //         if (empty($lotes)) {
    //             return "No hay lotes pendientes para procesar en $tipo.";
    //         }
            
    //         foreach ($lotes as $lote) {
    //             $this->procesarLote($lote, $tipo);
    //         }
            
    //         return "Todos los lotes de $tipo han sido procesados.";
    //     } catch (Exception $e) {
    //         Logger::logError($tipo, $e->getMessage());
    //         throw new Exception("Error al procesar $tipo: " . $e->getMessage());
    //     }
    // }

    protected function procesarLote($lote, $tipo) {
        throw new Exception("Método procesarLote debe ser implementado en subclases.");
    }
}
