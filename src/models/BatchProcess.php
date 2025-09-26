<?php

namespace src\models;

use config\Database;
use Exception;
use PDO;
use src\models\Logger;

class BatchProcess
{
    private $mysql;
    private $odbc;

    public function __construct()
    {
        $db = Database::getInstance();
        $this->mysql = $db->getMysqlConnection();
        $this->odbc = $db->getOdbcConnection();
    }

    public function getLotesCoste(string $origen = 'as400'): array
    {
        try {
            $processId = ($origen === 'backnet') ? 1 : 2;

            $sql = "SELECT b.id AS batch_id,
                           h.building_id,
                           h.building_name,
                           h.building_origin,
                           f.start_date,
                           f.end_date,
                           c.contract_id,
                           c.contract_name,
                           a.accommodation_id,
                           a.accommodation_code,
                           a.accommodation_name,
                           p.state_id,
                           p.id AS idproceso,
                           b.action_id,
                           b.username,
                           GROUP_CONCAT(DISTINCT ag.agency_id) AS agency_id,
                           GROUP_CONCAT(DISTINCT ag.agency_name) AS agency_name,
                           br.code_regime_stps,
                           ba.allocation_value
                    FROM batches b
                    INNER JOIN batch_buildings h ON b.id = h.batch_id
                    INNER JOIN batch_dates f ON b.id = f.batch_id
                    INNER JOIN batch_accommodations a ON b.id = a.batch_id AND h.building_id = a.building_id
                    INNER JOIN batch_contracts c ON b.id = c.batch_id AND h.building_id = c.building_id
                    INNER JOIN batch_processes p ON b.id = p.batch_id AND p.process_id = :processId AND p.state_id = 1
                    LEFT JOIN batch_fees ag ON b.id = ag.batch_id AND ag.building_origin = :origen
                    LEFT JOIN batch_regimes br ON b.id = br.batch_id AND c.id = br.contract_id
                    LEFT JOIN batch_allocations ba ON b.id = ba.batch_id AND a.id = ba.accommodation_id AND b.action_id IN (15, 16, 17, 18)
                    WHERE h.building_origin = :origen
                    GROUP BY b.id, h.building_id, h.building_name, h.building_origin, f.start_date, f.end_date,
                             c.contract_id, c.contract_name, a.accommodation_id, a.accommodation_code,
                             a.accommodation_name, p.state_id, p.id, b.action_id, b.username, br.code_regime_stps, ba.allocation_value
                    ORDER BY b.id, f.start_date, c.contract_id, a.accommodation_id";

            $stmt = $this->mysql->prepare($sql);
            $stmt->bindValue(':origen', $origen, PDO::PARAM_STR);
            $stmt->bindValue(':processId', $processId, PDO::PARAM_INT);
            $stmt->execute();
            $result = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Validar allocation_value según el origen
            foreach ($result as &$lote) {
                if (in_array($lote['action_id'], [15, 16]) && !empty($lote['allocation_value'])) {
                    if ($origen === 'backnet' && !preg_match('/^\d+_0$/', $lote['allocation_value'])) {
                        Logger::logError($origen, "Formato inválido de allocation_value '{$lote['allocation_value']}' para backnet en lote ID {$lote['batch_id']}");
                        $lote['allocation_value'] = null;
                    } elseif ($origen === 'as400' && !in_array($lote['allocation_value'], ['1', '2', '3'])) {
                        Logger::logError($origen, "Formato inválido de allocation_value '{$lote['allocation_value']}' para as400 en lote ID {$lote['batch_id']}");
                        $lote['allocation_value'] = null;
                    }
                } elseif (in_array($lote['action_id'], [17, 18]) && !empty($lote['allocation_value'])) {
                    if ($origen === 'backnet' && (!is_numeric($lote['allocation_value']) || $lote['allocation_value'] < 0 || $lote['allocation_value'] > 999)) {
                        Logger::logError($origen, "Formato inválido de allocation_value '{$lote['allocation_value']}' para backnet (debe ser 0-999) en lote ID {$lote['batch_id']}");
                        $lote['allocation_value'] = null;
                    }
                }
                Logger::logInfo($origen, "Lote ID {$lote['batch_id']} - action_id: {$lote['action_id']}, code_regime_stps: " . ($lote['code_regime_stps'] ?? 'NULL') . ", allocation_value: " . ($lote['allocation_value'] ?? 'NULL'));
            }

            return $result;
        } catch (Exception $e) {
            throw new Exception("Error al obtener lotes de coste: " . $e->getMessage());
        }
    }

    public function getLotesVenta(string $origen = 'as400'): array
    {
        try {
            $processId = ($origen === 'backnet') ? 1 : 2;

            $sql = "SELECT b.id AS batch_id,
                           h.building_id,
                           h.building_name,
                           h.building_origin,
                           f.start_date,
                           f.end_date,
                           t.agency_id,
                           t.agency_name,
                           t.fee_id,
                           t.fee_name,
                           a.accommodation_id,
                           a.accommodation_code,
                           a.accommodation_name,
                           p.state_id,
                           p.id AS idproceso,
                           b.action_id,
                           b.username,
                           ba.allocation_value
                    FROM batches b
                    INNER JOIN batch_buildings h ON b.id = h.batch_id
                    INNER JOIN batch_dates f ON b.id = f.batch_id
                    INNER JOIN batch_accommodations a ON b.id = a.batch_id AND h.building_id = a.building_id AND a.building_origin = :origen
                    INNER JOIN batch_fees t ON b.id = t.batch_id AND t.building_origin = :origen
                    INNER JOIN batch_processes p ON b.id = p.batch_id AND p.process_id = :processId AND p.state_id IN (1, 4)
                    LEFT JOIN batch_allocations ba ON b.id = ba.batch_id AND a.id = ba.accommodation_id AND b.action_id IN (15, 16, 17, 18)
                    WHERE h.building_origin = :origen
                    GROUP BY b.id, h.building_id, h.building_name, h.building_origin, f.start_date, f.end_date,
                             t.agency_id, t.agency_name, t.fee_id, t.fee_name, a.accommodation_id,
                             a.accommodation_code, a.accommodation_name, p.state_id, p.id,
                             b.action_id, b.username, ba.allocation_value
                    ORDER BY f.start_date, t.agency_id, a.accommodation_id";

            $stmt = $this->mysql->prepare($sql);
            $stmt->bindValue(':origen', $origen, PDO::PARAM_STR);
            $stmt->bindValue(':processId', $processId, PDO::PARAM_INT);
            $stmt->execute();
            $result = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Validar allocation_value según el origen
            foreach ($result as &$lote) {
                if (in_array($lote['action_id'], [15, 16]) && !empty($lote['allocation_value'])) {
                    if ($origen === 'backnet' && !preg_match('/^\d+_0$/', $lote['allocation_value'])) {
                        Logger::logError($origen, "Formato inválido de allocation_value '{$lote['allocation_value']}' para backnet en lote ID {$lote['batch_id']}");
                        $lote['allocation_value'] = null;
                    } elseif ($origen === 'as400' && !in_array($lote['allocation_value'], ['1', '2', '3'])) {
                        Logger::logError($origen, "Formato inválido de allocation_value '{$lote['allocation_value']}' para as400 en lote ID {$lote['batch_id']}");
                        $lote['allocation_value'] = null;
                    }
                } elseif (in_array($lote['action_id'], [17, 18]) && !empty($lote['allocation_value'])) {
                    if ($origen === 'backnet' && (!is_numeric($lote['allocation_value']) || $lote['allocation_value'] < 0 || $lote['allocation_value'] > 999)) {
                        Logger::logError($origen, "Formato inválido de allocation_value '{$lote['allocation_value']}' para backnet (debe ser 0-999) en lote ID {$lote['batch_id']}");
                        $lote['allocation_value'] = null;
                    }
                }
                Logger::logInfo($origen, "Lote ID {$lote['batch_id']} - action_id: {$lote['action_id']}, allocation_value: " . ($lote['allocation_value'] ?? 'NULL'));
            }

            return $result;
        } catch (Exception $e) {
            throw new Exception("Error al obtener lotes de venta: " . $e->getMessage());
        }
    }

    public function actualizarEstado(int $batchId, int $estado, string $mensaje = "", string $origen = 'backnet'): bool
    {
        try {
            $processId = ($origen === 'backnet') ? 1 : 2;
            $error = ($estado === 7) ? 1 : 0;

            $query = "UPDATE batch_processes SET state_id = ?, process_message = ?, error = ?, updated_at = NOW()
                      WHERE batch_id = ? AND process_id = ?";
            $stmt = $this->mysql->prepare($query);
            $success = $stmt->execute([$estado, $mensaje, $error, $batchId, $processId]);

            if ($success) {
                Logger::logInfo($origen, "Actualizado estado para batch_id $batchId: estado=$estado, mensaje=$mensaje");
            } else {
                Logger::logError($origen, "Fallo al actualizar estado para batch_id $batchId");
            }

            return $success;
        } catch (Exception $e) {
            Logger::logError($origen, "Error al actualizar estado del lote $batchId: " . $e->getMessage());
            throw new Exception("Error al actualizar estado del lote: " . $e->getMessage());
        }
    }

    public function getOdbcConnection()
    {
        return $this->odbc;
    }

    public function getMysqlConnection()
    {
        return $this->mysql;
    }
}
