<?php
namespace src\controllers;

use src\services\DocumentReaderService;
use config\Database;

class DocumentController
{
    private $documentReaderService;
    private $dbConnection;

    public function __construct()
    {
        // Obtener la conexión de base de datos
        $this->dbConnection = Database::getInstance()->getMysqlConnection();
        
        // Establecer el directorio de la carpeta que contiene los documentos
        $folderPath = 'C:/Users/pmivolkan/Desktop/garantias & depositos';

        // Crear instancia del servicio
        $this->documentReaderService = new DocumentReaderService($this->dbConnection, $folderPath);
    }

    public function processDocuments()
    {
        $this->documentReaderService->leerYGuardarDocumentos();
    }
}
