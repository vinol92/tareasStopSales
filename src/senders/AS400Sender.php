<?php


namespace src\senders;


use COM;
use Exception;
use src\models\Logger;


class AS400Sender
{
    private $odbc;
    private $isProduction;
    private $currentDateTime;
    private $adodbConnection;


    public function __construct($odbcConnection, bool $isProduction = false)
    {
        $this->odbc = $odbcConnection;
        $this->isProduction = $isProduction; // PONER FALSE SI QUEREMOS SIMULAR EN LOCAL
        $this->adodbConnection = new COM('ADODB.Connection');


        // Inicializar currentDateTime
        $this->currentDateTime = date("Y-m-d H:i:s");
    }


    // Función para formatear números con ceros a la izquierda
    public function f_num($n, $l)
    {
        $n = (string) $n;
        $n = str_replace(',', '.', trim($n)); // Reemplazar coma por punto si es necesario
        $n = (int) $n;
        return substr(str_pad(number_format($n, 0, '', ''), $l, '0', STR_PAD_LEFT), -$l); // Formatea el número
    }


    // Función para formatear cadenas con espacios a la derecha, pero evitando NULL
    public function f_str($s, $l)
    {
        if ($s === null) {
            $s = ''; // Asignar cadena vacía si es NULL
        }
        return str_pad(substr($s, 0, $l), $l, ' ', STR_PAD_RIGHT); // Rellena con espacios si la cadena es más corta
    }


    // Método que prepara y ejecuta el CALL a AS400 para los costes
    public function enviarVenta($buildingId, $feeId, $startDate, $endDate, $accommodationCode, $agencyId, $tipoCierre, $batchId, $processId = null): string
    {
        if (!$this->isProduction) {
            Logger::logInfo('as400', "Simulación VENTA para batch_id $batchId: Retornando '00'");
            return "00";
        }


        if (!$this->odbc) {
            Logger::logError('as400', "Error de conexión ODBC para batch_id $batchId");
            return "99";
        }


        try {
            if ($this->adodbConnection->State == 1) {
                $this->adodbConnection->Close();
            }


            $this->adodbConnection->Open("Provider=MSDASQL;DSN=as400lectura1;", 'XESC', 'XISCO');


            if ($this->adodbConnection->State == 0) {
                Logger::logError('as400', "Fallo al abrir conexión OLE DB para batch_id $batchId");
                return "99";
            }


            $cmd2 = new COM('ADODB.Command');
            $cmd2->ActiveConnection = $this->adodbConnection;
            $cmd2->Prepared = true;
            $cmd2->CommandType = 1; // adCmdText
            $cmd2->CommandText = '{{CALL SIDETAR.WRKPV012(?,?,?,?,?,?,?,?,?)}}';


            $cmd2->Parameters->Append($cmd2->CreateParameter('ttoo', 8, 1, 5, $this->f_num($agencyId, 5)));
            $cmd2->Parameters->Append($cmd2->CreateParameter('edif', 8, 1, 5, $this->f_num($buildingId, 5)));
            $cmd2->Parameters->Append($cmd2->CreateParameter('crt', 8, 1, 3, $this->f_num($feeId, 3)));
            $cmd2->Parameters->Append($cmd2->CreateParameter('fecini', 8, 1, 10, $this->f_str($startDate, 10)));
            $cmd2->Parameters->Append($cmd2->CreateParameter('fecfin', 8, 1, 10, $this->f_str($endDate, 10)));
            $cmd2->Parameters->Append($cmd2->CreateParameter('acopan', 8, 1, 2, $this->f_str($accommodationCode, 2)));
            $cmd2->Parameters->Append($cmd2->CreateParameter('open', 8, 1, 1, $tipoCierre));
            $cmd2->Parameters->Append($cmd2->CreateParameter('error', 8, 3, 2, '  '));
            $cmd2->Parameters->Append($cmd2->CreateParameter('regimen', 8, 1, 1, ' '));


            $logEntry = "[$this->currentDateTime] [VENTA] batch_id=$batchId, query=" . $cmd2->CommandText
                . ", params=[ttoo=$agencyId, edif=$buildingId, crt=$feeId, fecini=$startDate, fecfin=$endDate, acopan=$accommodationCode, open=$tipoCierre]";
            file_put_contents(__DIR__ . '/../../public/queryAS400.log', $logEntry . PHP_EOL, FILE_APPEND);


            $cmd2->Execute();
            $result = $cmd2->Parameters['error']->Value ?? "UNKNOWN";


            $logEntry = "[$this->currentDateTime] [VENTA] batch_id=$batchId, result=$result";
            file_put_contents(__DIR__ . '/../../public/queryAS400.log', $logEntry . PHP_EOL, FILE_APPEND);


            return is_string($result) ? trim($result) : "UNKNOWN";
        } catch (Exception $e) {
            $logEntry = "[$this->currentDateTime] [ERROR] [VENTA] batch_id=$batchId, error=" . $e->getMessage();
            file_put_contents(__DIR__ . '/../../public/queryAS400.log', $logEntry . PHP_EOL, FILE_APPEND);
            Logger::logError('as400', "Error en enviarVenta para batch_id $batchId: " . $e->getMessage());
            return "ERROR: " . $e->getMessage();
        } finally {
            if ($this->adodbConnection->State == 1) {
                $this->adodbConnection->Close();
            }
        }
    }


    public function enviarCoste($buildingId, $contractId, $startDate, $endDate, $accommodationCode, $tipoCierre, $batchId, $processId = null): string
    {
        if (!$this->isProduction) {
            Logger::logInfo('as400', "Simulación COSTE para batch_id $batchId: Retornando '00'");
            return "00";
        }


        if (!$this->odbc) {
            Logger::logError('as400', "Error de conexión ODBC para batch_id $batchId");
            return "99";
        }


        try {
            if ($this->adodbConnection->State == 1) {
                $this->adodbConnection->Close();
            }


            $this->adodbConnection->Open("Provider=MSDASQL;DSN=as400lectura1;", 'XESC', 'XISCO');


            if ($this->adodbConnection->State == 0) {
                Logger::logError('as400', "Fallo al abrir conexión OLE DB para batch_id $batchId");
                return "99";
            }


            $cmd1 = new COM('ADODB.Command');
            $cmd1->ActiveConnection = $this->adodbConnection;
            $cmd1->Prepared = true;
            $cmd1->CommandType = 1;
            $cmd1->CommandText = '{{CALL SIDETAR.WRKPV011(?,?,?,?,?,?,?,?)}}';


            $cmd1->Parameters->Append($cmd1->CreateParameter('edif', 8, 1, 5, $this->f_num($buildingId, 5)));
            $cmd1->Parameters->Append($cmd1->CreateParameter('crt', 8, 1, 3, $this->f_num($contractId, 3)));
            $cmd1->Parameters->Append($cmd1->CreateParameter('fecini', 8, 1, 10, $this->f_str($startDate, 10)));
            $cmd1->Parameters->Append($cmd1->CreateParameter('fecfin', 8, 1, 10, $this->f_str($endDate, 10)));
            $cmd1->Parameters->Append($cmd1->CreateParameter('acopan', 8, 1, 2, $this->f_str($accommodationCode, 2)));
            $cmd1->Parameters->Append($cmd1->CreateParameter('open', 8, 1, 1, $tipoCierre));
            $cmd1->Parameters->Append($cmd1->CreateParameter('error', 8, 3, 2, '  '));
            $cmd1->Parameters->Append($cmd1->CreateParameter('regimen', 8, 1, 1, ' '));


            $logEntry = "[$this->currentDateTime] [COSTE] batch_id=$batchId, query=" . $cmd1->CommandText
                . ", params=[edif=$buildingId, crt=$contractId, fecini=$startDate, fecfin=$endDate, acopan=$accommodationCode, open=$tipoCierre]";
            file_put_contents(__DIR__ . '/../../public/queryAS400.log', $logEntry . PHP_EOL, FILE_APPEND);


            $cmd1->Execute();
            $result = $cmd1->Parameters['error']->Value ?? "UNKNOWN";


            $logEntry = "[$this->currentDateTime] [COSTE] batch_id=$batchId, result=$result";
            file_put_contents(__DIR__ . '/../../public/queryAS400.log', $logEntry . PHP_EOL, FILE_APPEND);


            return is_string($result) ? trim($result) : "UNKNOWN";
        } catch (Exception $e) {
            $logEntry = "[$this->currentDateTime] [ERROR] [COSTE] batch_id=$batchId, error=" . $e->getMessage();
            file_put_contents(__DIR__ . '/../../public/queryAS400.log', $logEntry . PHP_EOL, FILE_APPEND);
            Logger::logError('as400', "Error en enviarCoste para batch_id $batchId: " . $e->getMessage());
            return "ERROR: " . $e->getMessage();
        } finally {
            if ($this->adodbConnection->State == 1) {
                $this->adodbConnection->Close();
            }
        }
    }
}
