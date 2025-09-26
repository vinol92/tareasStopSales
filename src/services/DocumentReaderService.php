<?php
namespace src\services;

use PhpOffice\PhpWord\IOFactory;
use src\models\Logger;
use src\traits\ShowResultMessageTrait;  // Asegúrate de incluir el trait
use Exception;

class DocumentReaderService
{
    use ShowResultMessageTrait;  // Usamos el trait para acceder a mostrarMensaje

    private $dbConnection;
    private $folderPath;

    public function __construct($dbConnection, $folderPath)
    {
        $this->dbConnection = $dbConnection;
        $this->folderPath = $folderPath;
    }

    // Método para leer todos los documentos .docx dentro de la carpeta y subcarpetas
    public function leerYGuardarDocumentos()
    {
        try {
            $this->leerCarpetas($this->folderPath);

            // Después de procesar todos los documentos, mostrar mensaje de éxito
            $this->mostrarMensaje(
                "Documentos procesados correctamente.",
                true,
                '/logs/backnet',  // Cambia esto según la vista correspondiente (logs/as400 o logs/backnet)
                false  // En entorno de desarrollo
            );
            
        } catch (Exception $e) {
            Logger::logError('document_reader', "Error al leer documentos: " . $e->getMessage());
            // Si hay un error, mostramos el mensaje de error y redirigimos
            $this->mostrarMensaje(
                "Error al procesar los documentos: " . $e->getMessage(),
                false,
                '/logs/backnet',  // O la ruta correspondiente
                false  // En entorno de desarrollo
            );
        }
    }

    // Recursivamente leer carpetas y documentos
    private function leerCarpetas($dir)
    {
        // Obtener todas las carpetas dentro del directorio
        $carpetas = glob($dir . '/*', GLOB_ONLYDIR);

        // Leer cada carpeta
        foreach ($carpetas as $carpeta) {
            // Leer los documentos .docx dentro de la carpeta
            $this->leerDocumentosWord($carpeta);

            // Recursión en subcarpetas
            $this->leerCarpetas($carpeta);
        }
    }

    // Leer los documentos .docx dentro de una carpeta
    private function leerDocumentosWord($dir)
    {
        // Obtener todos los archivos .docx en la carpeta
        $archivos = glob($dir . '/*.docx');

        foreach ($archivos as $archivo) {
            // Procesar el archivo Word
            $this->procesarDocumento($archivo, $dir);
        }
    }

    // Procesar un documento Word
    private function procesarDocumento($archivo, $dir)
    {
        try {
            // Usar PHPWord para cargar el archivo .docx
            $phpWord = IOFactory::load($archivo);
            $contenido = '';

            // Iterar sobre las secciones del documento
            foreach ($phpWord->getSections() as $section) {
                // Iterar sobre los elementos dentro de la sección
                foreach ($section->getElements() as $element) {
                    // Si el elemento es un párrafo (Text)
                    if ($element instanceof \PhpOffice\PhpWord\Element\TextRun) {
                        foreach ($element->getElements() as $textElement) {
                            if ($textElement instanceof \PhpOffice\PhpWord\Element\Text) {
                                $contenido .= $textElement->getText() . "\n";
                            }
                        }
                    }

                    // Si el elemento es una tabla, iteramos sobre las filas y celdas
                    if ($element instanceof \PhpOffice\PhpWord\Element\Table) {
                        foreach ($element->getRows() as $row) {
                            foreach ($row->getCells() as $cell) {
                                // Obtener texto de cada celda
                                $contenido .= $cell->getText() . " ";
                            }
                        }
                    }
                }
            }

            // Guardar el contenido en la base de datos
            $this->guardarEnBaseDeDatos($archivo, $contenido, $dir);
        } catch (Exception $e) {
            Logger::logError('document_reader', "Error al procesar el documento $archivo: " . $e->getMessage());
        }
    }

    // Guardar el contenido en la base de datos
    private function guardarEnBaseDeDatos($archivo, $contenido, $dir)
    {
        try {
            // Extraer dinámicamente el tipo a partir del contenido del archivo
            $tipo = $this->detectarTipo($contenido);
            $nombre = pathinfo($archivo, PATHINFO_FILENAME);  // Usamos el nombre del archivo como 'nombre'
            $isCupo = ($tipo === 'cupo') ? 1 : 0;  // Asignamos el valor correcto a is_cupo: 1 para 'cupo', 0 para 'garantia'

            // Insertar los datos en la base de datos solo con los campos necesarios
            $query = "INSERT INTO building_extra_info (type, nombre, is_cupo, description) 
                      VALUES (?, ?, ?, ?)";

            $stmt = $this->dbConnection->prepare($query);
            $stmt->execute([$tipo, $nombre, $isCupo, $contenido]);

            Logger::logInfo('document_reader', "Documento $archivo guardado en la base de datos.");
        } catch (Exception $e) {
            Logger::logError('document_reader', "Error al guardar el documento $archivo en la base de datos: " . $e->getMessage());
        }
    }

    // Detectar el tipo basándose en el contenido del documento
    private function detectarTipo($contenido)
    {
        // Buscar palabras clave en el contenido del documento para determinar el tipo
        if (preg_match('/cupo de seguridad|security allotment/i', $contenido)) {
            return 'cupo';  // Si contiene 'cupo de seguridad' o 'security allotment', es un tipo 'cupo'
        }
        if (preg_match('/guarantee|garantia/i', $contenido)) {
            return 'garantia';  // Si contiene 'guarantee' o 'garantia', es un tipo 'garantia'
        }
        return 'promocion';  // Si no coincide con ninguno de los anteriores, asumimos que es 'promocion'
    }
}
