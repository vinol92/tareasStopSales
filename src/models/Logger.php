<?php

/**
 * @author  Volkan Cekmez Moll
 * @version 1.0
 * @since   2025-03-19
 * @package StopSales2.0
 */

namespace src\models;

use Exception;
use PDO;

class Logger
{
    private static $logFile = __DIR__ . '/../../logs/system.log';
    private static $dbLogFile = __DIR__ . '/../../logs/save_db.log';
    private static $dbConnection;

    private static function getDbConnection()
    {
        if (self::$dbConnection === null) {
            $settings = require __DIR__ . '/../../config/Settings.php';
            $logEntry = "[" . date("Y-m-d H:i:s") . "] Cargando configuración de DB: host={$settings['MYSQL_HOST']}, db={$settings['MYSQL_DB']}, user={$settings['MYSQL_USER']}" . PHP_EOL;
            file_put_contents(self::$dbLogFile, $logEntry, FILE_APPEND | LOCK_EX);

            try {
                $dsn = "mysql:host={$settings['MYSQL_HOST']};dbname={$settings['MYSQL_DB']};charset=utf8";
                self::$dbConnection = new PDO($dsn, $settings['MYSQL_USER'], $settings['MYSQL_PASS']);
                self::$dbConnection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $logEntry = "[" . date("Y-m-d H:i:s") . "] Conexión exitosa a la base de datos: {$settings['MYSQL_HOST']}, db={$settings['MYSQL_DB']}" . PHP_EOL;
                file_put_contents(self::$dbLogFile, $logEntry, FILE_APPEND | LOCK_EX);
            } catch (Exception $e) {
                $logEntry = "[" . date("Y-m-d H:i:s") . "] Error de conexión a la base de datos: [Code: {$e->getCode()}] " . $e->getMessage() . PHP_EOL;
                file_put_contents(self::$dbLogFile, $logEntry, FILE_APPEND | LOCK_EX);
            }
        }
        return self::$dbConnection;
    }

    public static function logInfo($source, $message)
    {
        self::writeLog("INFO", $source, $message);
    }

    public static function logError($source, $message)
    {
        self::writeLog("ERROR", $source, $message);
    }

    public static function getLogs($source)
    {
        if (!file_exists(self::$logFile)) {
            error_log("Archivo de log no encontrado: " . self::$logFile);
            return [];
        }

        $logs = file(self::$logFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        return array_filter($logs, function ($log) use ($source) {
            return stripos($log, "[$source]") !== false;
        });
    }

    private static function writeLog($level, $source, $message)
    {
        try {
            $date = date("Y-m-d H:i:s");
            $logEntry = "[$date] [$level] [$source] $message" . PHP_EOL;
            file_put_contents(self::$logFile, $logEntry, FILE_APPEND | LOCK_EX);

            // Solo registrar en ap_logs si el mensaje comienza con "Procesando COSTE" o "Procesando VENTA"
            if (stripos($message, 'Procesando COSTE') === 0 || stripos($message, 'Procesando VENTA') === 0) {
                $dbLogEntry = "[$date] Intentando registrar en ap_logs: source=$source, level=$level, mensaje=" . substr($message, 0, 50) . "..." . PHP_EOL;
                file_put_contents(self::$dbLogFile, $dbLogEntry, FILE_APPEND | LOCK_EX);

                // Parsear el mensaje para extraer los valores
                $parsedData = self::parseLogMessage($message, $source);
                self::logToDatabase(
                    $level,
                    $source,
                    $parsedData['message'],
                    $parsedData['batch_id'],
                    $parsedData['username'],
                    $parsedData['building_id'],
                    $parsedData['building_name'],
                    $parsedData['agency_id'],
                    $parsedData['agency_name'],
                    $parsedData['accommodation_id'],
                    $parsedData['accommodation_name'],
                    $parsedData['contract_or_fee_id'],
                    $parsedData['contract_or_fee_name'],
                    $parsedData['date_in'],
                    $parsedData['date_out'],
                    $parsedData['type_contract']
                );
            }
        } catch (Exception $e) {
            error_log("Error al escribir en el log: [Code: {$e->getCode()}] " . $e->getMessage());
        }
    }

    private static function parseLogMessage($message, $source)
    {
        $data = [
            'batch_id' => null,
            'username' => null,
            'building_id' => null,
            'building_name' => null,
            'agency_id' => null,
            'agency_name' => null,
            'accommodation_id' => null,
            'accommodation_name' => null,
            'contract_or_fee_id' => null,
            'contract_or_fee_name' => null,
            'date_in' => null,
            'date_out' => null,
            'message' => null,
            'type_contract' => null
        ];

        // Determinar type_contract y mensaje inicial
        if (stripos($message, 'Procesando COSTE') === 0) {
            $data['type_contract'] = 'coste';
            $data['message'] = 'Completado Coste';
        } elseif (stripos($message, 'Procesando VENTA') === 0) {
            $data['type_contract'] = 'venta';
            $data['message'] = 'Completado Venta';
        }

        // Extraer datos con expresiones regulares
        if (preg_match('/lote ID (\d+)/', $message, $match)) {
            $data['batch_id'] = (int) $match[1];
        }
        if (preg_match('/CODEDI\[(\d+) - ([^\]]+)\]/', $message, $match)) {
            $data['building_id'] = (int) $match[1];
            $data['building_name'] = $match[2];
        }
        if (preg_match('/TTOO\[(\d+) - ([^\]]+)\]/', $message, $match)) {
            $data['agency_id'] = (int) $match[1];
            $data['agency_name'] = $match[2];
        }
        if (preg_match('/CRT\[(\d+) - ([^\]]+)\]/', $message, $match)) {
            $data['contract_or_fee_id'] = (int) $match[1];
            $data['contract_or_fee_name'] = $match[2];
        }
        if (preg_match('/ACO\[([^\]]+) - ([^\]]+)\]/', $message, $match)) {
            $data['accommodation_id'] = $match[1]; // Mantener como string
            $data['accommodation_name'] = $match[2];
        }
        if (preg_match('/FECHAS\[([^\|]+) \| ([^\]]+)\]/', $message, $match)) {
            $data['date_in'] = trim($match[1]);
            $data['date_out'] = trim($match[2]);
        }
        if (preg_match('/USUARIO\[([^\]]+)\]/', $message, $match)) {
            $data['username'] = $match[1];
        }

        return $data;
    }

    private static function logToDatabase($logLevel, $source, $message, $batchId, $username, $buildingId, $buildingName, $agencyId, $agencyName, $accommodationCode, $accommodationName, $contractOrFeeId, $contractOrFeeName, $startDate, $endDate, $typeContract)
    {
        try {
            $db = self::getDbConnection();
            if ($db === null) {
                $logEntry = "[" . date("Y-m-d H:i:s") . "] Error en logToDatabase: No se pudo obtener la conexión a la base de datos" . PHP_EOL;
                file_put_contents(self::$dbLogFile, $logEntry, FILE_APPEND | LOCK_EX);
                return;
            }

            $params = [
                ':batch_id' => $batchId,
                ':username' => $username,
                ':logLevel' => $logLevel,
                ':source' => $source,
                ':building_id' => $buildingId,
                ':building_name' => $buildingName,
                ':agency_id' => $agencyId,
                ':agency_name' => $agencyName,
                ':accommodation_code' => $accommodationCode,
                ':accommodation_name' => $accommodationName,
                ':type_contract' => $typeContract,
                ':contract_or_fee_id' => $contractOrFeeId,
                ':contract_or_fee_name' => $contractOrFeeName,
                ':start_date' => $startDate,
                ':end_date' => $endDate,
                ':message' => $message
            ];
            $logEntry = "[" . date("Y-m-d H:i:s") . "] Preparando inserción en ap_logs: source=$source, batch_id=" . ($batchId ?? 'NULL') .
                ", username=" . ($username ?? 'NULL') .
                ", type_contract=" . ($typeContract ?? 'NULL') .
                ", accommodation_id=" . ($accommodationCode ?? 'NULL') .
                ", mensaje=" . substr($message, 0, 50) . "..." . PHP_EOL;
            file_put_contents(self::$dbLogFile, $logEntry, FILE_APPEND | LOCK_EX);

            $stmt = $db->prepare("
                INSERT INTO ap_logs (
                    batch_id, username, type, process_origin, building_id, building_name, agency_id,
                    agency_name, accommodation_id, accommodation_name, type_contract, contract_or_fee_id,
                    contract_or_fee_name, date_in, date_out, message, date_log
                ) VALUES (
                    :batch_id, :username, :logLevel, :source, :building_id, :building_name, :agency_id,
                    :agency_name, :accommodation_code, :accommodation_name, :type_contract, :contract_or_fee_id,
                    :contract_or_fee_name, :start_date, :end_date, :message, NOW()
                )
            ");
            $stmt->execute($params);
            $logEntry = "[" . date("Y-m-d H:i:s") . "] Inserción exitosa en ap_logs: source=$source, batch_id=" . ($batchId ?? 'NULL') . PHP_EOL;
            file_put_contents(self::$dbLogFile, $logEntry, FILE_APPEND | LOCK_EX);
        } catch (Exception $e) {
            $logEntry = "[" . date("Y-m-d H:i:s") . "] Error al registrar en ap_logs: [SQLSTATE: {$e->getCode()}] " . $e->getMessage() . PHP_EOL;
            file_put_contents(self::$dbLogFile, $logEntry, FILE_APPEND | LOCK_EX);

            // Reintentar con el mensaje de error en el campo message
            $params[':message'] = $e->getMessage();
            try {
                $stmt->execute($params);
                $logEntry = "[" . date("Y-m-d H:i:s") . "] Inserción exitosa (error) en ap_logs: source=$source, batch_id=" . ($batchId ?? 'NULL') . PHP_EOL;
                file_put_contents(self::$dbLogFile, $logEntry, FILE_APPEND | LOCK_EX);
            } catch (Exception $e2) {
                $logEntry = "[" . date("Y-m-d H:i:s") . "] Error al registrar error en ap_logs: [SQLSTATE: {$e2->getCode()}] " . $e2->getMessage() . PHP_EOL;
                file_put_contents(self::$dbLogFile, $logEntry, FILE_APPEND | LOCK_EX);
            }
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
        $agencyIds = explode(',', $lote['agency_id'] ?? 'SIN DATOS');
        $agencyNames = explode(',', $lote['agency_name'] ?? 'SIN DATOS');
        $contractId = $tipo === 'coste' ? ($lote['contract_id'] ?? 'SIN DATOS') : ($lote['fee_id'] ?? 'SIN DATOS');
        $contractName = $tipo === 'coste' ? ($lote['contract_name'] ?? 'SIN DATOS') : ($lote['fee_name'] ?? 'SIN DATOS');

        foreach ($agencyIds as $index => $agencyId) {
            $agencyName = $agencyNames[$index] ?? 'SIN DATOS';
            $message = "Procesando ERROR lote ID $batchId - "
                . "CODEDI[$buildingId - $buildingName] "
                . "TTOO[$agencyId - $agencyName] "
                . "CRT[$contractId - $contractName] "
                . "ACO[$accommodationCode - $accommodationName] "
                . "FECHAS[$startDate | $endDate] "
                . "USUARIO[$username] "
                . "MENSAJE[" . $e->getMessage() . "]";
            $dbLogEntry = "[" . date("Y-m-d H:i:s") . "] Registrando error de lote en ap_logs: batch_id=$batchId, agency_id=$agencyId" . PHP_EOL;
            file_put_contents(self::$dbLogFile, $dbLogEntry, FILE_APPEND | LOCK_EX);
            Logger::logError('as400', $message);

            Logger::logToDatabase(
                'ERROR',
                'as400',
                $e->getMessage(),
                $batchId === 'SIN DATOS' ? null : (int) $batchId,
                $username === 'SIN DATOS' ? null : $username,
                $buildingId === 'SIN DATOS' ? null : (int) $buildingId,
                $buildingName === 'SIN DATOS' ? null : $buildingName,
                $agencyId === 'SIN DATOS' ? null : (int) $agencyId,
                $agencyName === 'SIN DATOS' ? null : $agencyName,
                $accommodationCode === 'SIN DATOS' ? null : $accommodationCode,
                $accommodationName === 'SIN DATOS' ? null : $accommodationName,
                $contractId === 'SIN DATOS' ? null : (int) $contractId,
                $contractName === 'SIN DATOS' ? null : $contractName,
                $startDate === 'SIN DATOS' ? null : $startDate,
                $endDate === 'SIN DATOS' ? null : $endDate,
                $tipo
            );
        }
    }
}
