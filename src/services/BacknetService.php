<?php

namespace src\Services;

use src\models\BatchProcess;
use src\models\Logger;
use Exception;
use PDO;
use src\senders\BacknetSender;
use src\traits\ShowResultMessageTrait;

class BacknetService
{
    use ShowResultMessageTrait;
    private $batchProcess;
    private bool $isProduction;

    public function __construct(bool $isProduction = false)
    {
        $this->batchProcess = new BatchProcess();
        $this->isProduction = $isProduction;
    }

    public function obtenerLogs()
    {
        return Logger::getLogs('backnet');
    }

    private function logErrorDatosMinimos(string $tipo, Exception $e): void
    {
        try {
            $query = "
                SELECT
                    b.id AS batch_id,
                    b.username,
                    bb.building_id,
                    bb.building_name,
                    a.accommodation_code,
                    a.accommodation_name,
                    d.start_date,
                    d.end_date,
                    ag.agency_id,
                    ag.agency_name,
                    c.contract_id,
                    c.contract_name
                FROM batches b
                JOIN batch_processes p ON b.id = p.batch_id
                LEFT JOIN batch_buildings bb ON b.id = b.batch_id
                LEFT JOIN batch_accommodations a ON b.id = a.batch_id AND bb.building_id = a.building_id
                LEFT JOIN batch_dates d ON b.id = d.batch_id
                LEFT JOIN batch_fees ag ON b.id = ag.batch_id
                LEFT JOIN batch_contracts c ON b.id = c.batch_id AND bb.building_id = c.building_id
                WHERE p.process_id = 1 AND p.state_id IN (1,4)
                ORDER BY b.id DESC
                LIMIT 1";

            $stmt = $this->batchProcess->getMysqlConnection()->prepare($query);
            $stmt->execute();
            $datos = $stmt->fetch(\PDO::FETCH_ASSOC);

            $batchId = $datos['batch_id'] ?? 'NO DATOS';
            $username = $datos['username'] ?? 'SIN DATOS';
            $buildingId = $datos['building_id'] ?? 'SIN ID';
            $buildingName = $datos['building_name'] ?? 'SIN NOMBRE';
            $accommodationCode = $datos['accommodation_code'] ?? 'SIN DATOS';
            $accommodationName = $datos['accommodation_name'] ?? 'SIN ACOMODACION';
            $startDate = $datos['start_date'] ?? 'SIN FECHA INICIO';
            $endDate = $datos['end_date'] ?? 'SIN FECHA FIN';
            $agencyId = $datos['agency_id'] ?? 'SIN ID AGENCIA';
            $agencyName = $datos['agency_name'] ?? 'SIN NOMBRE AGENCIA';
            $contractId = $datos['contract_id'] ?? 'SIN ID CONTRATO';
            $contractName = $datos['contract_name'] ?? 'SIN NOMBRE CONTRATO';

            $log = "Procesando ERROR lote ID $batchId - "
                . "CODEDI[$buildingId - $buildingName] "
                . "TTOO[$agencyId - $agencyName] "
                . "CRT[$contractId - $contractName] "
                . "ACO[$accommodationCode - $accommodationName] "
                . "FECHAS[$startDate | $endDate] "
                . "USUARIO[$username] "
                . "MENSAJE[" . $e->getMessage() . "]";

            Logger::logError('backnet', $log);
        } catch (Exception $innerEx) {
            Logger::logError('backnet', "Procesando ERROR lote ID -1 - MENSAJE[" . $e->getMessage() . "] (ERROR adicional: " . $innerEx->getMessage() . ")");
        }
    }

    private function logErrorPorLote(array $lote, Exception $e, string $tipo): void
    {
        $batchId = $lote['batch_id'] ?? '-1';
        $username = $lote['username'] ?? 'SIN DATOS';
        $buildingId = $lote['building_id'] ?? 'SIN DATOS';
        $buildingName = $lote['building_name'] ?? 'SIN DATOS';
        $accommodationCode = $lote['accommodation_code'] ?? 'SIN DATOS';
        $accommodationName = $lote['accommodation_name'] ?? 'SIN DATOS';
        $startDate = $lote['start_date'] ?? 'SIN DATOS';
        $endDate = $lote['end_date'] ?? 'SIN DATOS';
        $agencyId = $lote['agency_id'] ?? 'SIN DATOS';
        $agencyName = $lote['agency_name'] ?? 'SIN DATOS';
        $contractId = $tipo === 'coste' ? ($lote['contract_id'] ?? 'SIN DATOS') : ($lote['fee_id'] ?? 'SIN DATOS');
        $contractName = $tipo === 'coste' ? ($lote['contract_name'] ?? 'SIN DATOS') : ($lote['fee_name'] ?? 'SIN DATOS');

        $log = "Procesando ERROR lote ID $batchId - "
            . "CODEDI[$buildingId - $buildingName] "
            . "TTOO[$agencyId - $agencyName] "
            . "CRT[$contractId - $contractName] "
            . "ACO[$accommodationCode - $accommodationName] "
            . "FECHAS[$startDate | $endDate] "
            . "USUARIO[$username] "
            . "MENSAJE[" . $e->getMessage() . "]";

        Logger::logError('backnet', $log);
    }

    private function validateParameters(array $lote, string $tipo): void
    {
        $mysql = $this->batchProcess->getMysqlConnection();

        // Validar parámetros básicos
        if (empty($lote['building_id']) || empty($lote['start_date']) || empty($lote['end_date']) || empty($lote['accommodation_id'])) {
            throw new Exception("Datos incompletos en lote ID {$lote['batch_id']} (building_id, fechas o accommodation_id).");
        }

        // Validar building_id
        $query = "SELECT COUNT(*) FROM batch_buildings WHERE building_id = ? AND batch_id = ?";
        $stmt = $mysql->prepare($query);
        $stmt->execute([$lote['building_id'], $lote['batch_id']]);
        if ($stmt->fetchColumn() == 0) {
            throw new Exception("building_id {$lote['building_id']} no válido para lote ID {$lote['batch_id']}.");
        }

        if ($tipo === 'coste') {
            // Validar contract_id para cierres estándar y con régimen
            if ($lote['action_id'] < 15 && empty($lote['contract_id'])) {
                throw new Exception("contract_id faltante en lote ID {$lote['batch_id']} para coste.");
            }
            if ($lote['action_id'] < 15) {
                $query = "SELECT COUNT(*) FROM batch_contracts WHERE contract_id = ? AND batch_id = ? AND building_id = ?";
                $stmt = $mysql->prepare($query);
                $stmt->execute([$lote['contract_id'], $lote['batch_id'], $lote['building_id']]);
                if ($stmt->fetchColumn() == 0) {
                    throw new Exception("contract_id {$lote['contract_id']} no válido para lote ID {$lote['batch_id']} y building_id {$lote['building_id']}.");
                }
            }
            // Validar allocation_value para cierres por ocupación, estancia mínima y release
            if (in_array($lote['action_id'], [15, 16, 17, 18]) && empty($lote['allocation_value'])) {
                throw new Exception("allocation_value faltante en lote ID {$lote['batch_id']} para acción {$lote['action_id']}.");
            }
            // Registrar error si code_regime_stps está vacío para action_id 3-12
            if ($lote['action_id'] >= 3 && $lote['action_id'] <= 12 && empty($lote['code_regime_stps'])) {
                Logger::logError('backnet', "code_regime_stps faltante para action_id {$lote['action_id']} en lote ID {$lote['batch_id']}.");
            }
        }
    }

    public function procesarParos(): void
    {
        try {
            $coste = [];

            try {
                $coste = $this->batchProcess->getLotesCoste('backnet');
            } catch (Exception $e) {
                $this->logErrorDatosMinimos('coste', $e);
                Logger::logError('backnet', "Error al obtener lotes de coste: " . $e->getMessage());
                echo "Error al obtener lotes de coste: " . $e->getMessage() . "\n";
            }

            if (empty($coste)) {
                $query = "SELECT batch_id FROM batch_processes WHERE process_id = 1 AND state_id IN (1, 4) ORDER BY batch_id DESC LIMIT 1";
                $stmt = $this->batchProcess->getMysqlConnection()->prepare($query);
                $stmt->execute();
                $result = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($result && isset($result['batch_id'])) {
                    $batchId = $result['batch_id'];
                    $this->batchProcess->actualizarEstado(
                        (int)$batchId,
                        7,
                        "Error: Sin lotes de Coste",
                        'backnet'
                    );
                    Logger::logError('backnet', "Lote ID $batchId marcado como fracasado: Sin lotes de Coste");
                    echo "Lote ID $batchId: Sin lotes de Coste\n";
                }

                $modo = $this->isProduction ? "PRODUCCIÓN" : "DESARROLLO";
                $this->mostrarMensaje(
                    "No hay lotes pendientes para procesar en Backnet.",
                    false,
                    '/logs/backnet',
                    $this->isProduction
                );
                return;
            }

            $sender = new BacknetSender($this->batchProcess->getMysqlConnection(), $this->isProduction);
            $procesados = 0;
            $batchResults = [];

            foreach ($coste as $lote) {
                $batchId = $lote['batch_id'];
                if (!isset($batchResults[$batchId])) {
                    $batchResults[$batchId] = ['coste' => null];
                }
                $result = $this->procesarLote($lote, 'coste', $sender);
                $batchResults[$batchId]['coste'] = ['success' => $result['success'], 'message' => $result['message']];
                $procesados++;
            }

            foreach ($batchResults as $batchId => $result) {
                $costeSuccess = $result['coste']['success'];
                $estado = $costeSuccess ? 8 : 7;
                $error = $costeSuccess ? 0 : 1;
                $mensaje = $costeSuccess ? "Completado con Coste" : $result['coste']['message'];

                $this->batchProcess->actualizarEstado(
                    (int)$batchId,
                    $estado,
                    $mensaje,
                    'backnet'
                );
                echo "Batch ID $batchId: estado=$estado, error=$error, mensaje=$mensaje\n";
                Logger::logInfo('backnet', "Batch ID $batchId: estado=$estado, error=$error, mensaje=$mensaje");
            }

            $modo = $this->isProduction ? "PRODUCCIÓN" : "DESARROLLO";
            $this->mostrarMensaje(
                "Se procesaron $procesados lotes para Backnet.",
                true,
                '/logs/backnet',
                $this->isProduction
            );
            echo "Procesados $procesados lotes para Backnet\n";
        } catch (Exception $e) {
            $batchId = $lote['batch_id'] ?? 'SIN DATOS';
            Logger::logError('backnet', "Procesando ERROR lote ID $batchId - MENSAJE[" . $e->getMessage() . "]");
            $this->batchProcess->actualizarEstado(
                (int)$batchId,
                7,
                "Error al procesar Backnet: " . $e->getMessage(),
                'backnet'
            );
            echo "Error al procesar Backnet para lote ID $batchId: " . $e->getMessage() . "\n";
            $this->mostrarMensaje(
                "Error al procesar Backnet: " . $e->getMessage(),
                true,
                '/logs/backnet',
                $this->isProduction
            );
        }
    }

    private function procesarLote(array $lote, string $tipo, BacknetSender $sender): array
    {
        if (!isset($lote['batch_id'])) {
            throw new Exception("Error: El lote no contiene un batch_id válido.");
        }

        try {
            $this->validateParameters($lote, $tipo);
        } catch (Exception $e) {
            $this->logErrorPorLote($lote, $e, $tipo);
            return ['success' => false, 'message' => "Error en $tipo: " . $e->getMessage(), 'type' => $tipo];
        }

        $success = true;
        $message = '';

        // Determinar si usar accommodation_id o accommodation_code según el origen
        $accommodationIdentifier = ($lote['building_origin'] === 'backnet') ? $lote['accommodation_id'] : $lote['accommodation_code'];

        // Determinar tipo de cierre y parámetros según action_id
        if ($lote['action_id'] == 1) {
            $tipoCierre = 'C'; // Cierre estándar
            $regimen = '0';
            $includeAmbitos = false;
        } elseif ($lote['action_id'] == 2) {
            $tipoCierre = 'A'; // Apertura estándar
            $regimen = '0';
            $includeAmbitos = false;
        } elseif ($lote['action_id'] >= 3 && $lote['action_id'] <= 7) {
            $tipoCierre = 'CB'; // Cierre con régimen
            $regimen = $lote['code_regime_stps'] ?? '0';
            $includeAmbitos = true;
        } elseif ($lote['action_id'] >= 8 && $lote['action_id'] <= 12) {
            $tipoCierre = 'AB'; // Apertura con régimen
            $regimen = $lote['code_regime_stps'] ?? '0';
            $includeAmbitos = true;
        } elseif ($lote['action_id'] == 15) {
            $tipoCierre = 'CB'; // Cierre por ocupación
            $regimen = '0';
            $includeAmbitos = false;
        } elseif ($lote['action_id'] == 16) {
            $tipoCierre = 'AB'; // Apertura por ocupación
            $regimen = '0';
            $includeAmbitos = false;
        } elseif ($lote['action_id'] == 17) {
            $tipoCierre = $lote['allocation_value']; // Estancia mínima
            $regimen = '0';
            $includeAmbitos = true;
        } elseif ($lote['action_id'] == 18) {
            $tipoCierre = $lote['allocation_value']; // Release
            $regimen = '0';
            $includeAmbitos = true;
        } else {
            throw new Exception("action_id {$lote['action_id']} no soportado para lote ID {$lote['batch_id']}.");
        }

        // Log para depurar regimen y allocation_value
        Logger::logInfo('backnet', "Procesando lote ID {$lote['batch_id']} - action_id: {$lote['action_id']}, regimen: " . ($regimen ?? 'NULL') . ", allocation_value: " . ($lote['allocation_value'] ?? 'NULL') . ", includeAmbitos: " . ($includeAmbitos ? 'true' : 'false'));

        if ($tipo === 'coste') {
            try {
                Logger::logInfo(
                    'backnet',
                    "Procesando COSTE lote ID {$lote['batch_id']} - "
                        . "CODEDI[{$lote['building_id']} - {$lote['building_name']}] "
                        . "CRT[{$lote['contract_id']} - {$lote['contract_name']}] "
                        . "ACO[{$accommodationIdentifier} - {$lote['accommodation_name']}] "
                        . "FECHAS[{$lote['start_date']} | {$lote['end_date']}] "
                        . "REGIMEN[" . ($regimen ?? 'NULL') . "] "
                        . "OCUPACION[" . ($lote['allocation_value'] ?? 'NULL') . "] "
                        . "USUARIO[{$lote['username']}]"
                );

                if (in_array($lote['action_id'], [15, 16, 17, 18])) {
                    // Procesar cierre/apertura por ocupación, estancia mínima o release
                    $resultado = $sender->enviarOcupacion(
                        $lote['building_id'],
                        $lote['contract_id'],
                        $lote['start_date'],
                        $lote['end_date'],
                        $accommodationIdentifier,
                        $tipoCierre,
                        in_array($lote['action_id'], [15, 16]) ? $lote['allocation_value'] : ($lote['action_id'] == 17 ? 'EM' : 'RELEASE'),
                        $regimen,
                        $includeAmbitos,
                        $lote['batch_id'],
                        $lote['idproceso'] ?? null
                    );
                } else {
                    // Procesar cierre/apertura estándar o con régimen
                    $resultado = $sender->enviarCoste(
                        $lote['building_id'],
                        $lote['contract_id'],
                        $lote['start_date'],
                        $lote['end_date'],
                        $accommodationIdentifier,
                        $tipoCierre,
                        98,
                        $regimen,
                        $includeAmbitos,
                        $lote['batch_id'],
                        $lote['idproceso'] ?? null
                    );
                }

                if (strpos($resultado, "00") === 0) {
                    $message = in_array($lote['action_id'], [15, 16]) ? "Completado con Ocupación" : ($lote['action_id'] == 17 ? "Completado con Estancia Mínima" : ($lote['action_id'] == 18 ? "Completado con Release" : "Completado con Coste"));
                } else {
                    $success = false;
                    $message = in_array($lote['action_id'], [15, 16]) ? "Error en Ocupación: $resultado" : ($lote['action_id'] == 17 ? "Error en Estancia Mínima: $resultado" : ($lote['action_id'] == 18 ? "Error en Release: $resultado" : "Error en Coste: $resultado"));
                    Logger::logError('backnet', "Error en " . (in_array($lote['action_id'], [15, 16]) ? "OCUPACION" : ($lote['action_id'] == 17 ? "ESTANCIA MINIMA" : ($lote['action_id'] == 18 ? "RELEASE" : "COSTE"))) . " para batch_id {$lote['batch_id']}, resultado=$resultado");
                }
            } catch (Exception $e) {
                $success = false;
                $message = in_array($lote['action_id'], [15, 16]) ? "Error en Ocupación: " . $e->getMessage() : ($lote['action_id'] == 17 ? "Error en Estancia Mínima: " . $e->getMessage() : ($lote['action_id'] == 18 ? "Error en Release: " . $e->getMessage() : "Error en Coste: " . $e->getMessage()));
                $this->logErrorPorLote($lote, $e, $tipo);
            }
        } elseif ($tipo === 'venta') {
            try {
                Logger::logInfo(
                    'backnet',
                    "Procesando VENTA lote ID {$lote['batch_id']} - "
                        . "CODEDI[{$lote['building_id']} - {$lote['building_name']}] "
                        . "TTOO[{$lote['agency_id']} - {$lote['agency_name']}] "
                        . "TARIFA[{$lote['fee_id']} - {$lote['fee_name']}] "
                        . "ACO[{$accommodationIdentifier} - {$lote['accommodation_name']}] "
                        . "FECHAS[{$lote['start_date']} | {$lote['end_date']}] "
                        . "USUARIO[{$lote['username']}]"
                );
                $resultado = $sender->enviarVenta(
                    $lote['building_id'],
                    $lote['fee_id'],
                    $lote['start_date'],
                    $lote['end_date'],
                    $accommodationIdentifier,
                    $lote['agency_id'],
                    $tipoCierre,
                    98,
                    $lote['batch_id'],
                    $lote['idproceso'] ?? null
                );
                if (strpos($resultado, "00") === 0) {
                    $message = "Completado con Venta";
                } else {
                    $success = false;
                    $message = "Error en Venta: $resultado";
                    Logger::logError('backnet', "Error en VENTA para batch_id {$lote['batch_id']}, resultado=$resultado");
                }
            } catch (Exception $e) {
                $success = false;
                $message = "Error en Venta: " . $e->getMessage();
                $this->logErrorPorLote($lote, $e, $tipo);
            }
        }

        return ['success' => $success, 'message' => $message, 'type' => $tipo];
    }
}
