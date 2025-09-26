<?php

/**
 * @author  Volkan Cekmez Moll
 * @version 2.12
 * @since   2025-07-31
 * @package StopSales2.0
 * Unificación del manejo de entorno en el constructor, igual que en BacknetService.
 * Soporte para cierres/aperturas por ocupación (action_id 15 y 16) en coste y venta.
 * Corrección de mensajes repetidos y manejo de allocation_value para venta.
 */

namespace src\services;

use src\models\BatchProcess;
use src\models\Logger;
use Exception;
use PDO;
use src\senders\AS400Sender;
use src\traits\ShowResultMessageTrait;

class AS400Service
{
    use ShowResultMessageTrait;

    private BatchProcess $batchProcess;
    private bool $isProduction = false;

    public function __construct(bool $isProduction = false)
    {
        $this->batchProcess = new BatchProcess();
        $this->isProduction = $isProduction;
    }

    public function obtenerLogs()
    {
        return Logger::getLogs('as400');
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
                LEFT JOIN batch_buildings bb ON b.id = bb.batch_id
                LEFT JOIN batch_accommodations a ON b.id = a.batch_id AND bb.building_id = a.building_id
                LEFT JOIN batch_dates d ON b.id = d.batch_id
                LEFT JOIN batch_fees ag ON b.id = ag.batch_id AND ag.building_origin = 'as400'
                LEFT JOIN batch_contracts c ON b.id = c.batch_id AND bb.building_id = c.building_id
                WHERE p.process_id = 2 AND p.state_id IN (1,4)
                ORDER BY b.id DESC
                LIMIT 1";

            $stmt = $this->batchProcess->getMysqlConnection()->prepare($query);
            $stmt->execute();
            $datos = $stmt->fetch(\PDO::FETCH_ASSOC);

            $batchId = $datos['batch_id'] ?? '-1';
            $username = $datos['username'] ?? 'SIN DATOS';
            $buildingId = $datos['building_id'] ?? 'SIN DATOS';
            $buildingName = $this->sanitizeString($datos['building_name'] ?? 'SIN DATOS');
            $accommodationCode = $datos['accommodation_code'] ?? 'SIN DATOS';
            $accommodationName = $this->sanitizeString($datos['accommodation_name'] ?? 'SIN DATOS');
            $startDate = $datos['start_date'] ?? 'SIN DATOS';
            $endDate = $datos['end_date'] ?? 'SIN DATOS';
            $agencyId = $datos['agency_id'] ?? 'SIN DATOS';
            $agencyName = $this->sanitizeString($datos['agency_name'] ?? 'SIN DATOS');
            $contractId = $datos['contract_id'] ?? 'SIN DATOS';
            $contractName = $this->sanitizeString($datos['contract_name'] ?? 'SIN DATOS');

            $log = "Procesando ERROR lote ID $batchId - "
                . "CODEDI[$buildingId - $buildingName] "
                . "TTOO[$agencyId - $agencyName] "
                . "CRT[$contractId - $contractName] "
                . "ACO[$accommodationCode - $accommodationName] "
                . "FECHAS[$startDate | $endDate] "
                . "USUARIO[$username] "
                . "MENSAJE[" . $e->getMessage() . "]";
            Logger::logError('as400', $log);
        } catch (Exception $innerEx) {
            Logger::logError('as400', "Procesando ERROR lote ID " . $batchId . " - CODEDI[SIN DATOS - SIN DATOS] TTOO[SIN DATOS - SIN DATOS] CRT[SIN DATOS - SIN DATOS] ACO[SIN DATOS - SIN DATOS] FECHAS[SIN DATOS - SIN DATOS] USUARIO[SIN DATOS] MENSAJE[" . $e->getMessage() . "] (ERROR adicional: " . $innerEx->getMessage() . ")");
        }
    }

    private function logErrorPorLote(array $lote, Exception $e, string $tipo): void
    {
        $batchId = $lote['batch_id'] ?? '-1';
        $username = $lote['username'] ?? 'SIN DATOS';
        $buildingId = $lote['building_id'] ?? 'SIN DATOS';
        $buildingName = $this->sanitizeString($lote['building_name'] ?? 'SIN DATOS');
        $accommodationCode = $lote['accommodation_code'] ?? 'SIN DATOS';
        $accommodationName = $this->sanitizeString($lote['accommodation_name'] ?? 'SIN DATOS');
        $startDate = $lote['start_date'] ?? 'SIN DATOS';
        $endDate = $lote['end_date'] ?? 'SIN DATOS';
        $agencyIds = explode(',', $lote['agency_id'] ?? 'SIN DATOS');
        $agencyNames = explode(',', $lote['agency_name'] ?? 'SIN DATOS');
        $contractId = $tipo === 'coste' ? ($lote['contract_id'] ?? 'SIN DATOS') : ($lote['fee_id'] ?? 'SIN DATOS');
        $contractName = $this->sanitizeString($tipo === 'coste' ? ($lote['contract_name'] ?? 'SIN DATOS') : ($lote['fee_name'] ?? 'SIN DATOS'));

        // Log solo para la primera agencia para evitar repeticiones
        $agencyId = $agencyIds[0] ?? 'SIN DATOS';
        $agencyName = $this->sanitizeString($agencyNames[0] ?? 'SIN DATOS');
        $log = "Procesando ERROR lote ID $batchId - "
            . "CODEDI[$buildingId - $buildingName] "
            . "TTOO[$agencyId - $agencyName] "
            . "CRT[$contractId - $contractName] "
            . "ACO[$accommodationCode - $accommodationName] "
            . "FECHAS[$startDate | $endDate] "
            . "USUARIO[$username] "
            . "MENSAJE[" . $e->getMessage() . "] "
            . "ALLOCATION_VALUE[" . ($lote['allocation_value'] ?? 'NULL') . "]";
        Logger::logError('as400', $log);
    }

    private function sanitizeString(string $input): string
    {
        // Convertir a UTF-8 y reemplazar caracteres problemáticos
        $sanitized = mb_convert_encoding($input, 'UTF-8', 'auto');
        $sanitized = str_replace(["'", "`"], ["", ""], $sanitized);
        return $sanitized;
    }

    private function validateParameters(array $lote, string $tipo): void
    {
        $mysql = $this->batchProcess->getMysqlConnection();

        // Validar parámetros básicos
        if (empty($lote['building_id']) || empty($lote['start_date']) || empty($lote['end_date']) || empty($lote['accommodation_code'])) {
            throw new Exception("Datos incompletos en lote ID {$lote['batch_id']} (building_id, fechas o accommodation_code).");
        }

        // Validar building_id
        $query = "SELECT COUNT(*) FROM batch_buildings WHERE building_id = ? AND batch_id = ?";
        $stmt = $mysql->prepare($query);
        $stmt->execute([$lote['building_id'], $lote['batch_id']]);
        if ($stmt->fetchColumn() == 0) {
            throw new Exception("building_id {$lote['building_id']} no válido para lote ID {$lote['batch_id']}.");
        }

        // Validar contract_id o fee_id según el tipo
        if ($tipo === 'coste' && $lote['action_id'] < 15 && (!isset($lote['contract_id']) || $lote['contract_id'] === null)) {
            throw new Exception("contract_id faltante en lote ID {$lote['batch_id']} para coste.");
        }
        if ($tipo === 'coste' && $lote['action_id'] < 15) {
            $query = "SELECT COUNT(*) FROM batch_contracts WHERE contract_id = ? AND batch_id = ? AND building_id = ?";
            $stmt = $mysql->prepare($query);
            $stmt->execute([$lote['contract_id'], $lote['batch_id'], $lote['building_id']]);
            if ($stmt->fetchColumn() == 0) {
                throw new Exception("contract_id {$lote['contract_id']} no válido para lote ID {$lote['batch_id']} y building_id {$lote['building_id']}.");
            }
        }
        if ($tipo === 'venta' && (!isset($lote['fee_id']) || $lote['fee_id'] === null)) {
            throw new Exception("fee_id faltante en lote ID {$lote['batch_id']} para venta.");
        }
        if ($tipo === 'venta') {
            $query = "SELECT COUNT(*) FROM batch_fees WHERE fee_id = ? AND batch_id = ? AND building_id = ?";
            $stmt = $mysql->prepare($query);
            $stmt->execute([$lote['fee_id'], $lote['batch_id'], $lote['building_id']]);
            if ($stmt->fetchColumn() == 0) {
                throw new Exception("fee_id {$lote['fee_id']} no válido para lote ID {$lote['batch_id']} y building_id {$lote['building_id']}.");
            }
        }

        // Validar allocation_value para action_id 15
        if ($lote['action_id'] == 15 && empty($lote['allocation_value'])) {
            throw new Exception("allocation_value faltante en lote ID {$lote['batch_id']} para cierre por ocupación.");
        }
        if ($lote['action_id'] == 15 && !in_array($lote['allocation_value'], ['1', '2', '3'])) {
            throw new Exception("allocation_value '{$lote['allocation_value']}' no válido para cierre por ocupación en lote ID {$lote['batch_id']}.");
        }
        // Para apertura por ocupación (action_id 16), no se requiere allocation_value
    }

    public function procesarParos(): void
    {
        try {
            $coste = [];
            $venta = [];

            try {
                $coste = $this->batchProcess->getLotesCoste('as400');
            } catch (Exception $e) {
                $this->logErrorDatosMinimos('coste', $e);
                Logger::logError('as400', "Error al obtener lotes de coste: " . $e->getMessage());
                echo "Error al obtener lotes de coste: " . $e->getMessage() . "\n";
                return;
            }

            try {
                $venta = $this->batchProcess->getLotesVenta('as400');
                // Log para depuración
                foreach ($venta as $lote) {
                    Logger::logInfo('as400', "Lote VENTA ID {$lote['batch_id']} - action_id: {$lote['action_id']}, accommodation_id: " . ($lote['accommodation_id'] ?? 'NULL') . ", allocation_value: " . ($lote['allocation_value'] ?? 'NULL'));
                }
            } catch (Exception $e) {
                $this->logErrorDatosMinimos('venta', $e);
                Logger::logError('as400', "Error al obtener lotes de venta: " . $e->getMessage());
                echo "Error al obtener lotes de venta: " . $e->getMessage() . "\n";
                return;
            }

            if (empty($coste) && empty($venta)) {
                $query = "SELECT batch_id FROM batch_processes WHERE process_id = 2 AND state_id IN (1, 4) ORDER BY batch_id DESC LIMIT 1";
                $stmt = $this->batchProcess->getMysqlConnection()->prepare($query);
                $stmt->execute();
                $result = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($result && isset($result['batch_id'])) {
                    $batchId = $result['batch_id'];
                    $this->batchProcess->actualizarEstado(
                        (int)$batchId,
                        7,
                        "Error: Sin Coste ni Venta",
                        'as400'
                    );
                    Logger::logError('as400', "Lote ID $batchId marcado como fracasado: Sin Coste ni Venta");
                    echo "Lote ID $batchId: Sin Coste ni Venta\n";
                }

                $modo = $this->isProduction ? "PRODUCCIÓN" : "DESARROLLO";
                $this->mostrarMensaje(
                    "No hay lotes pendientes para procesar en AS400.",
                    false,
                    '/logs/as400',
                    $this->isProduction
                );
                return;
            }

            $sender = new AS400Sender($this->batchProcess->getOdbcConnection(), $this->isProduction);
            $procesados = 0;
            $batchResults = [];

            foreach ($coste as $lote) {
                $batchId = $lote['batch_id'];
                if (!isset($batchResults[$batchId])) {
                    $batchResults[$batchId] = ['coste' => false, 'venta' => false, 'success' => true, 'message' => ''];
                }
                $result = $this->procesarLote($lote, 'coste', $sender);
                $batchResults[$batchId]['coste'] = true;
                $batchResults[$batchId]['success'] = $batchResults[$batchId]['success'] && $result['success'];
                $batchResults[$batchId]['message'] = $this->sanitizeString($result['message']);
                $procesados++;
            }

            foreach ($venta as $lote) {
                $batchId = $lote['batch_id'];
                if (!isset($batchResults[$batchId])) {
                    $batchResults[$batchId] = ['coste' => false, 'venta' => false, 'success' => true, 'message' => ''];
                }
                $result = $this->procesarLote($lote, 'venta', $sender);
                $batchResults[$batchId]['venta'] = true;
                $batchResults[$batchId]['success'] = $batchResults[$batchId]['success'] && $result['success'];
                $batchResults[$batchId]['message'] = $this->sanitizeString($result['message']);
                $procesados++;
            }

            foreach ($batchResults as $batchId => $result) {
                $estado = $result['success'] ? 8 : 7;
                $hasCoste = $result['coste'];
                $hasVenta = $result['venta'];
                $mensaje = $result['message'];

                if ($estado === 8) {
                    if ($hasCoste && $hasVenta) {
                        $mensaje = "Completado con Coste y Venta";
                    } elseif ($hasCoste) {
                        $mensaje = "Completado sin Venta";
                    } else {
                        $mensaje = "Completado sin Coste";
                    }
                }

                $mensaje = $this->sanitizeString($mensaje);
                $this->batchProcess->actualizarEstado(
                    (int)$batchId,
                    $estado,
                    $mensaje,
                    'as400'
                );
                echo "Batch ID $batchId: estado=$estado, mensaje=$mensaje\n";
            }

            $modo = $this->isProduction ? "PRODUCCIÓN" : "DESARROLLO";
            $this->mostrarMensaje(
                "Se procesaron $procesados lotes para AS400.",
                true,
                '/logs/as400',
                $this->isProduction
            );
            echo "Procesados $procesados lotes para AS400\n";
        } catch (Exception $e) {
            $batchId = isset($lote['batch_id']) ? $lote['batch_id'] : '-1';
            $mensaje = $this->sanitizeString("Error al procesar AS400: " . $e->getMessage());
            Logger::logError('as400', "Procesando ERROR lote ID $batchId - MENSAJE[" . $e->getMessage() . "]");
            $this->batchProcess->actualizarEstado(
                (int)$batchId,
                7,
                $mensaje,
                'as400'
            );
            echo "Error al procesar AS400 para lote ID $batchId: " . $e->getMessage() . "\n";
            $this->mostrarMensaje(
                $mensaje,
                true,
                '/logs/as400',
                $this->isProduction
            );
        }
    }

    private function procesarLote(array $lote, string $tipo, AS400Sender $sender): array
    {
        if (!isset($lote['batch_id'])) {
            throw new Exception("Error: El lote no contiene un batch_id válido.");
        }

        try {
            $this->validateParameters($lote, $tipo);
        } catch (Exception $e) {
            $this->logErrorPorLote($lote, $e, $tipo);
            return ['success' => false, 'message' => $this->sanitizeString("Error en $tipo: " . $e->getMessage()), 'type' => $tipo];
        }

        $agencyIds = isset($lote['agency_id']) ? array_filter(explode(',', $lote['agency_id']), fn($id) => $id !== 'SIN DATOS' && !empty($id)) : [];
        $agencyNames = isset($lote['agency_name']) ? array_filter(explode(',', $lote['agency_name']), fn($name) => $name !== 'SIN DATOS' && !empty($name)) : [];

        if ($tipo === 'venta' && empty($agencyIds)) {
            $this->batchProcess->actualizarEstado(
                (int)$lote['batch_id'],
                7,
                "Error: Sin Venta (No hay agencias)",
                'as400'
            );
            Logger::logError('as400', "Lote ID {$lote['batch_id']} marcado como fracasado: Sin Venta (No hay agencias)");
            return ['success' => false, 'message' => "Error: Sin Venta (No hay agencias)", 'type' => $tipo];
        }

        if ($tipo === 'coste' && empty($agencyIds)) {
            $agencyIds = ['SIN AGENCIA'];
            $agencyNames = ['SIN AGENCIA'];
        }

        $success = true;
        $errorMessage = '';

        foreach ($agencyIds as $index => $agencyId) {
            $agencyName = $this->sanitizeString($agencyNames[$index] ?? 'SIN DATOS');
            $ttoo = "TTOO[$agencyId - $agencyName] ";

            try {
                // Determinar tipoCierre según action_id
                if ($lote['action_id'] == 15) {
                    $tipoCierre = $lote['allocation_value']; // Cierre por ocupación: usar allocation_value ('1', '2', '3')
                } elseif ($lote['action_id'] == 16) {
                    $tipoCierre = ' '; // Apertura por ocupación: enviar espacio en blanco
                } else {
                    $tipoCierre = $this->mapeoTipoCierre($lote['action_id']);
                    if ($tipoCierre === false) {
                        throw new Exception("action_id {$lote['action_id']} no soportado para lote ID {$lote['batch_id']}.");
                    }
                }

                if ($tipo === 'coste') {
                    Logger::logInfo(
                        'as400',
                        "Procesando COSTE lote ID {$lote['batch_id']} - "
                            . "CODEDI[{$lote['building_id']} - {$this->sanitizeString($lote['building_name'])}] "
                            . $ttoo
                            . "CRT[{$lote['contract_id']} - {$this->sanitizeString($lote['contract_name'])}] "
                            . "ACO[{$lote['accommodation_code']} - {$this->sanitizeString($lote['accommodation_name'])}] "
                            . "FECHAS[{$lote['start_date']} | {$lote['end_date']}] "
                            . "TIPO_CIERRE[$tipoCierre] "
                            . "OCUPACION[" . ($lote['allocation_value'] ?? 'NULL') . "] "
                            . "USUARIO[{$lote['username']}]"
                    );
                    $resultado = $sender->enviarCoste(
                        $lote['building_id'],
                        $lote['contract_id'],
                        $lote['start_date'],
                        $lote['end_date'],
                        $lote['accommodation_code'],
                        $tipoCierre,
                        $lote['batch_id'],
                        $lote['idproceso'] ?? null
                    );
                    if ($resultado !== "00") {
                        $success = false;
                        if ($lote['action_id'] == 15) {
                            $errorMessage = "Error en Cierre Ocupación: Código $resultado";
                            Logger::logError('as400', "Error en CIERRE OCUPACION para batch_id {$lote['batch_id']}, resultado=$resultado");
                        } elseif ($lote['action_id'] == 16) {
                            $errorMessage = "Error en Apertura Ocupación: Código $resultado";
                            Logger::logError('as400', "Error en APERTURA OCUPACION para batch_id {$lote['batch_id']}, resultado=$resultado");
                        } else {
                            $errorMessage = "Error en Coste: Código $resultado";
                            Logger::logError('as400', "Error en COSTE para batch_id {$lote['batch_id']}, resultado=$resultado");
                        }
                    }
                } else {
                    Logger::logInfo(
                        'as400',
                        "Procesando VENTA lote ID {$lote['batch_id']} - "
                            . "CODEDI[{$lote['building_id']} - {$this->sanitizeString($lote['building_name'])}] "
                            . $ttoo
                            . "CRT[{$lote['fee_id']} - {$this->sanitizeString($lote['fee_name'])}] "
                            . "ACO[{$lote['accommodation_code']} - {$this->sanitizeString($lote['accommodation_name'])}] "
                            . "FECHAS[{$lote['start_date']} | {$lote['end_date']}] "
                            . "TIPO_CIERRE[$tipoCierre] "
                            . "OCUPACION[" . ($lote['allocation_value'] ?? 'NULL') . "] "
                            . "USUARIO[{$lote['username']}]"
                    );
                    $resultado = $sender->enviarVenta(
                        $lote['building_id'],
                        $lote['fee_id'],
                        $lote['start_date'],
                        $lote['end_date'],
                        $lote['accommodation_code'],
                        $agencyId,
                        $tipoCierre,
                        $lote['batch_id'],
                        $lote['idproceso'] ?? null
                    );
                    if ($resultado !== "00") {
                        $success = false;
                        if ($lote['action_id'] == 15) {
                            $errorMessage = "Error en Cierre Ocupación: Código $resultado";
                            Logger::logError('as400', "Error en CIERRE OCUPACION para batch_id {$lote['batch_id']}, resultado=$resultado");
                        } elseif ($lote['action_id'] == 16) {
                            $errorMessage = "Error en Apertura Ocupación: Código $resultado";
                            Logger::logError('as400', "Error en APERTURA OCUPACION para batch_id {$lote['batch_id']}, resultado=$resultado");
                        } else {
                            $errorMessage = "Error en Venta: Código $resultado";
                            Logger::logError('as400', "Error en VENTA para batch_id {$lote['batch_id']}, resultado=$resultado");
                        }
                    }
                }
            } catch (Exception $e) {
                $success = false;
                if ($lote['action_id'] == 15) {
                    $errorMessage = "Error en Cierre Ocupación: " . $e->getMessage();
                } elseif ($lote['action_id'] == 16) {
                    $errorMessage = "Error en Apertura Ocupación: " . $e->getMessage();
                } else {
                    $errorMessage = "Error en $tipo: " . $e->getMessage();
                }
                $this->logErrorPorLote($lote, $e, $tipo);
            }
        }

        // Asignar mensaje de éxito o error según el resultado global
        if ($success) {
            if ($lote['action_id'] == 15) {
                $message = "Completado con Cierre Ocupación";
            } elseif ($lote['action_id'] == 16) {
                $message = "Completado con Apertura Ocupación";
            } elseif ($tipo === 'coste') {
                $message = "Completado con Coste";
            } else {
                $message = "Completado con Venta";
            }
        } else {
            $message = $errorMessage;
        }

        return ['success' => $success, 'message' => $this->sanitizeString($message), 'type' => $tipo];
    }

    private function mapeoTipoCierre(mixed $id): string|bool
    {
        return match ((string)$id) {
            '1' => 'X',  // Cierre normal
            '2' => ' ',  // Apertura
            '3' => 'H',  // Solo habitación
            '4' => 'D',  // Solo desayuno
            '5' => 'M',  // Media pensión
            '6' => 'P',  // Pensión completa
            '7' => 'T',  // Todo incluido
            '8' => ' ',  // Apertura Solo habitación
            '9' => ' ',  // Apertura Solo desayuno
            '10' => ' ', // Apertura Media pensión
            '11' => ' ', // Apertura Pensión completa
            '12' => ' ', // Apertura Todo incluido
            '13' => 'C', // Cierre anticipado
            '14' => 'S', // Paro interno
            default => false,
        };
    }
}
