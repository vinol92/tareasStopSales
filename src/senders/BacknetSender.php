<?php

namespace src\senders;

use PDO;
use SoapClient;
use SoapFault;
use Exception;
use src\models\Logger;

class BacknetSender
{
    private PDO $mysql;
    private bool $isProduction;

    public function __construct(PDO $mysqlConnection, bool $isProduction = true)
    {
        $this->mysql = $mysqlConnection;
        $this->isProduction = $isProduction;
    }

    private function convertToIso88591(string $input): string
    {
        if (mb_detect_encoding($input, 'UTF-8', true)) {
            return mb_convert_encoding($input, 'ISO-8859-1', 'UTF-8');
        }
        return $input;
    }

    public function enviarCoste(
        string $buildingId,
        string $contractId,
        string $startDate,
        string $endDate,
        string $accommodationCode,
        string $tipoCierre,
        int|string $userCode,
        string $regimen,
        bool $includeAmbitos,
        int $batchId,
        ?int $processId = null
    ): string {
        if (!$this->isProduction) {
            Logger::logInfo('backnet', "Simulación COSTE para batch_id $batchId: Retornando '00'");
            return "00 - Simulación en desarrollo";
        }

        try {
            // Convertir parámetros a ISO-8859-1
            $buildingId = $this->convertToIso88591($buildingId);
            $contractId = $this->convertToIso88591($contractId);
            $startDate = $this->convertToIso88591($startDate);
            $endDate = $this->convertToIso88591($endDate);
            $accommodationCode = $this->convertToIso88591($accommodationCode);
            $tipoCierre = $this->convertToIso88591($tipoCierre);
            $regimen = $this->convertToIso88591($regimen);

            $ambitos = $includeAmbitos
                ? '<AMBITOS><AMBITO tipo="NACIONAL" /><AMBITO tipo="INTERNACIONAL" /></AMBITOS>'
                : '<AMBITOS></AMBITOS>';

            $xmlParam = sprintf(
                '<?xml version="1.0" encoding="iso-8859-1"?>' .
                    '<PLANNING id_edificio="%s" concepto="CUPO" valor="%s" ocupacion="X" regimen="%s">' .
                    '<PERIODOS><PERIODO fch_desde="%s" fch_hasta="%s"/></PERIODOS>' .
                    '<TARIFAS></TARIFAS>' .
                    '<CONTRATOS><CONTRATO id="%s"/></CONTRATOS>' .
                    '<NOTIFICACIONES><PIE></PIE>%s<AGENCIAS></AGENCIAS></NOTIFICACIONES>' .
                    '<ACOMODS todas="0"><ACOMOD id="%s"/></ACOMODS></PLANNING>',
                htmlspecialchars($buildingId, ENT_QUOTES, 'ISO-8859-1'),
                htmlspecialchars($tipoCierre, ENT_QUOTES, 'ISO-8859-1'),
                htmlspecialchars($regimen, ENT_QUOTES, 'ISO-8859-1'),
                htmlspecialchars($startDate, ENT_QUOTES, 'ISO-8859-1'),
                htmlspecialchars($endDate, ENT_QUOTES, 'ISO-8859-1'),
                htmlspecialchars($contractId, ENT_QUOTES, 'ISO-8859-1'),
                $ambitos,
                htmlspecialchars($accommodationCode, ENT_QUOTES, 'ISO-8859-1')
            );

            $logEntry = "[" . date("Y-m-d H:i:s") . "] [COSTE] batch_id=$batchId, xml=" . $xmlParam;
            file_put_contents(__DIR__ . '/../../public/queryBacknet.log', $logEntry . PHP_EOL, FILE_APPEND);

            $wsdl = "https://backnet.sidetours.com/webservices/oficina/side_services.php?wsdl";
            //$wsdl = "https://web-test.sidetours.com/webservices/oficina/side_services.php?wsdl";

            $client = new SoapClient($wsdl, [
                'trace' => true,
                'exceptions' => true,
                'encoding' => 'ISO-8859-1',
                'soap_version' => SOAP_1_1
            ]);

            $response = $client->__soapCall('service', [
                3002,
                'sidebot',
                '6a22426f0fb66388b5caaab88d4e2088',
                $xmlParam
            ]);

            $response = $this->convertToIso88591($response);
            $logEntry = "[" . date("Y-m-d H:i:s") . "] [COSTE] batch_id=$batchId, response=" . $response;
            file_put_contents(__DIR__ . '/../../public/queryBacknet.log', $logEntry . PHP_EOL, FILE_APPEND);

            $responseXml = simplexml_load_string($response);
            if (!$responseXml) {
                $errorMsg = "98 - Error al procesar la respuesta SOAP";
                Logger::logError('backnet', "Error en enviarCoste para batch_id $batchId: $errorMsg, response=$response");
                return $errorMsg;
            }

            if (isset($responseXml->ERROR)) {
                $errorCode = (string) $responseXml->ERROR['cod'];
                $errorMessage = (string) $responseXml->ERROR['msg'];
                $errorMsg = "ERROR SOAP - Código: $errorCode, Mensaje: $errorMessage";
                Logger::logError('backnet', "Error en enviarCoste para batch_id $batchId: $errorMsg, response=$response");
                return $errorMsg;
            }

            $successMsg = "00 - Respuesta exitosa";
            Logger::logInfo('backnet', "Éxito en enviarCoste para batch_id $batchId: $successMsg");
            return $successMsg;
        } catch (SoapFault $fault) {
            $errorMsg = "ERROR SOAP - Código: {$fault->faultcode}, Mensaje: {$fault->faultstring}";
            Logger::logError('backnet', "Error en enviarCoste para batch_id $batchId: $errorMsg");
            return $errorMsg;
        } catch (Exception $ex) {
            $errorMsg = "ERROR GENERAL - Excepción: " . $ex->getMessage();
            Logger::logError('backnet', "Error en enviarCoste para batch_id $batchId: $errorMsg");
            return $errorMsg;
        }
    }

    public function enviarOcupacion(
        string $buildingId,
        string $contractId,
        string $startDate,
        string $endDate,
        string $accommodationCode,
        string $tipoCierre,
        string $concepto,
        string $regimen,
        bool $includeAmbitos,
        int $batchId,
        ?int $processId = null
    ): string {
        if (!$this->isProduction) {
            Logger::logInfo('backnet', "Simulación " . ($concepto === 'EM' ? 'ESTANCIA MINIMA' : ($concepto === 'RELEASE' ? 'RELEASE' : 'OCUPACION')) . " para batch_id $batchId: Retornando '00'");
            return "00 - Simulación en desarrollo";
        }

        try {
            // Convertir parámetros a ISO-8859-1
            $buildingId = $this->convertToIso88591($buildingId);
            $contractId = $this->convertToIso88591($contractId);
            $startDate = $this->convertToIso88591($startDate);
            $endDate = $this->convertToIso88591($endDate);
            $accommodationCode = $this->convertToIso88591($accommodationCode);
            $tipoCierre = $this->convertToIso88591($tipoCierre);
            $concepto = $this->convertToIso88591($concepto);
            $regimen = $this->convertToIso88591($regimen);

            $ambitos = $includeAmbitos
                ? '<AMBITOS><AMBITO tipo="NACIONAL" /><AMBITO tipo="INTERNACIONAL" /></AMBITOS>'
                : '<AMBITOS></AMBITOS>';

            $xmlParam = sprintf(
                '<?xml version="1.0" encoding="iso-8859-1"?>' .
                    '<PLANNING id_edificio="%s" concepto="%s" valor="%s" ocupacion="X" regimen="%s">' .
                    '<PERIODOS><PERIODO fch_desde="%s" fch_hasta="%s"/></PERIODOS>' .
                    '<TARIFAS></TARIFAS>' .
                    '<CONTRATOS><CONTRATO id="%s"/></CONTRATOS>' .
                    '<NOTIFICACIONES><PIE></PIE>%s<AGENCIAS></AGENCIAS></NOTIFICACIONES>' .
                    '<ACOMODS todas="0"><ACOMOD id="%s"/></ACOMODS></PLANNING>',
                htmlspecialchars($buildingId, ENT_QUOTES, 'ISO-8859-1'),
                htmlspecialchars($concepto, ENT_QUOTES, 'ISO-8859-1'),
                htmlspecialchars($tipoCierre, ENT_QUOTES, 'ISO-8859-1'),
                htmlspecialchars($regimen, ENT_QUOTES, 'ISO-8859-1'),
                htmlspecialchars($startDate, ENT_QUOTES, 'ISO-8859-1'),
                htmlspecialchars($endDate, ENT_QUOTES, 'ISO-8859-1'),
                htmlspecialchars($contractId, ENT_QUOTES, 'ISO-8859-1'),
                $ambitos,
                htmlspecialchars($accommodationCode, ENT_QUOTES, 'ISO-8859-1')
            );

            $logEntry = "[" . date("Y-m-d H:i:s") . "] [" . ($concepto === 'EM' ? 'ESTANCIA MINIMA' : ($concepto === 'RELEASE' ? 'RELEASE' : 'OCUPACION')) . "] batch_id=$batchId, xml=" . $xmlParam;
            file_put_contents(__DIR__ . '/../../public/queryBacknet.log', $logEntry . PHP_EOL, FILE_APPEND);

            $wsdl = "https://backnet.sidetours.com/webservices/oficina/side_services.php?wsdl";
            //$wsdl = "https://web-test.sidetours.com/webservices/oficina/side_services.php?wsdl";

            $client = new SoapClient($wsdl, [
                'trace' => true,
                'exceptions' => true,
                'encoding' => 'ISO-8859-1',
                'soap_version' => SOAP_1_1
            ]);

            $response = $client->__soapCall('service', [
                3002,
                'sidebot',
                '6a22426f0fb66388b5caaab88d4e2088',
                $xmlParam
            ]);

            $response = $this->convertToIso88591($response);
            $logEntry = "[" . date("Y-m-d H:i:s") . "] [" . ($concepto === 'EM' ? 'ESTANCIA MINIMA' : ($concepto === 'RELEASE' ? 'RELEASE' : 'OCUPACION')) . "] batch_id=$batchId, response=" . $response;
            file_put_contents(__DIR__ . '/../../public/queryBacknet.log', $logEntry . PHP_EOL, FILE_APPEND);

            $responseXml = simplexml_load_string($response);
            if (!$responseXml) {
                $errorMsg = "98 - Error al procesar la respuesta SOAP";
                Logger::logError('backnet', "Error en enviarOcupacion ($concepto) para batch_id $batchId: $errorMsg, response=$response");
                return $errorMsg;
            }

            if (isset($responseXml->ERROR)) {
                $errorCode = (string) $responseXml->ERROR['cod'];
                $errorMessage = (string) $responseXml->ERROR['msg'];
                $errorMsg = "ERROR SOAP - Código: $errorCode, Mensaje: $errorMessage";
                Logger::logError('backnet', "Error en enviarOcupacion ($concepto) para batch_id $batchId: $errorMsg, response=$response");
                return $errorMsg;
            }

            $successMsg = "00 - " . ($concepto === 'EM' ? 'Estancia Mínima exitosa' : ($concepto === 'RELEASE' ? 'Release exitoso' : 'Ocupación exitosa'));
            Logger::logInfo('backnet', "Éxito en enviarOcupacion ($concepto) para batch_id $batchId: $successMsg");
            return $successMsg;
        } catch (SoapFault $fault) {
            $errorMsg = "ERROR SOAP - Código: {$fault->faultcode}, Mensaje: {$fault->faultstring}";
            Logger::logError('backnet', "Error en enviarOcupacion ($concepto) para batch_id $batchId: $errorMsg");
            return $errorMsg;
        } catch (Exception $ex) {
            $errorMsg = "ERROR GENERAL - Excepción: " . $ex->getMessage();
            Logger::logError('backnet', "Error en enviarOcupacion ($concepto) para batch_id $batchId: $errorMsg");
            return $errorMsg;
        }
    }

    public function enviarVenta(
        string $buildingId,
        string $feeId,
        string $startDate,
        string $endDate,
        string $accommodationCode,
        string $agencyId,
        string $tipoCierre,
        int|string $userCode,
        int $batchId,
        ?int $processId = null
    ): string {
        if (!$this->isProduction) {
            Logger::logInfo('backnet', "Simulación VENTA para batch_id $batchId: Retornando '00'");
            return "00 - Simulación en desarrollo";
        }

        try {
            // Convertir parámetros a ISO-8859-1
            $buildingId = $this->convertToIso88591($buildingId);
            $feeId = $this->convertToIso88591($feeId);
            $startDate = $this->convertToIso88591($startDate);
            $endDate = $this->convertToIso88591($endDate);
            $accommodationCode = $this->convertToIso88591($accommodationCode);
            $agencyId = $this->convertToIso88591($agencyId);
            $tipoCierre = $this->convertToIso88591($tipoCierre);

            $xmlParam = sprintf(
                '<?xml version="1.0" encoding="iso-8859-1"?>' .
                    '<PLANNING id_edificio="%s" concepto="CUPO" valor="%s" ocupacion="X" regimen="0">' .
                    '<PERIODOS><PERIODO fch_desde="%s" fch_hasta="%s"/></PERIODOS>' .
                    '<TARIFAS><TARIFA id="%s"/></TARIFAS>' .
                    '<NOTIFICACIONES><AGENCIAS><AGENCIA id="%s"/></AGENCIAS></NOTIFICACIONES>' .
                    '<ACOMODS todas="0"><ACOMOD id="%s"/></ACOMODS></PLANNING>',
                htmlspecialchars($buildingId, ENT_QUOTES, 'ISO-8859-1'),
                htmlspecialchars($tipoCierre, ENT_QUOTES, 'ISO-8859-1'),
                htmlspecialchars($startDate, ENT_QUOTES, 'ISO-8859-1'),
                htmlspecialchars($endDate, ENT_QUOTES, 'ISO-8859-1'),
                htmlspecialchars($feeId, ENT_QUOTES, 'ISO-8859-1'),
                htmlspecialchars($agencyId, ENT_QUOTES, 'ISO-8859-1'),
                htmlspecialchars($accommodationCode, ENT_QUOTES, 'ISO-8859-1')
            );

            $logEntry = "[" . date("Y-m-d H:i:s") . "] [VENTA] batch_id=$batchId, xml=" . $xmlParam;
            file_put_contents(__DIR__ . '/../../public/queryBacknet.log', $logEntry . PHP_EOL, FILE_APPEND);

            $wsdl = "https://backnet.sidetours.com/webservices/oficina/side_services.php?wsdl";
            // $wsdl = "https://web-test.sidetours.com/webservices/oficina/side_services.php?wsdl";

            $client = new SoapClient($wsdl, [
                'trace' => true,
                'exceptions' => true,
                'encoding' => 'ISO-8859-1',
                'soap_version' => SOAP_1_1
            ]);

            $response = $client->__soapCall('service', [
                3002,
                'sidebot',
                '6a22426f0fb66388b5caaab88d4e2088',
                $xmlParam
            ]);

            $response = $this->convertToIso88591($response);
            $logEntry = "[" . date("Y-m-d H:i:s") . "] [VENTA] batch_id=$batchId, response=" . $response;
            file_put_contents(__DIR__ . '/../../public/queryBacknet.log', $logEntry . PHP_EOL, FILE_APPEND);

            $responseXml = simplexml_load_string($response);
            if (!$responseXml) {
                $errorMsg = "98 - Error al procesar la respuesta SOAP";
                Logger::logError('backnet', "Error en enviarVenta para batch_id $batchId: $errorMsg, response=$response");
                return $errorMsg;
            }

            if (isset($responseXml->ERROR)) {
                $errorCode = (string) $responseXml->ERROR['cod'];
                $errorMessage = (string) $responseXml->ERROR['msg'];
                $errorMsg = "ERROR SOAP - Código: $errorCode, Mensaje: $errorMessage";
                Logger::logError('backnet', "Error en enviarVenta para batch_id $batchId: $errorMsg, response=$response");
                return $errorMsg;
            }

            $successMsg = "00 - Venta exitosa";
            Logger::logInfo('backnet', "Éxito en enviarVenta para batch_id $batchId: $successMsg");
            return $successMsg;
        } catch (SoapFault $fault) {
            $errorMsg = "ERROR SOAP - Código: {$fault->faultcode}, Mensaje: {$fault->faultstring}";
            Logger::logError('backnet', "Error en enviarVenta para batch_id $batchId: $errorMsg");
            return $errorMsg;
        } catch (Exception $ex) {
            $errorMsg = "ERROR GENERAL - Excepción: " . $ex->getMessage();
            Logger::logError('backnet', "Error en enviarVenta para batch_id $batchId: $errorMsg");
            return $errorMsg;
        }
    }
}
