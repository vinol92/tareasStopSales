<?php
/**
 * @author  Volkan Cekmez Moll
 * @version 1.2
 * @since   2025-03-19
 * @package StopSales2.0
 */
?>
<div id="docModal" class="modal">
    <div class="modal-content">
        <span class="close" id="closeDoc">&times;</span>
        <h2>Documentación Técnica del Sistema de Paro de Ventas</h2>

        <p>Este sistema gestiona automáticamente los paros de venta de unidades alojativas en diferentes plataformas, específicamente <strong>AS400</strong> y <strong>Backnet</strong>. Se compone de módulos de backend en PHP, vistas en HTML/PHP, y una capa de persistencia y trazabilidad basada en logs. Está orientado a la robustez, trazabilidad y mantenimiento escalable.</p>

        <h3>1.Estructura general</h3>
        <ul>
            <li><strong>Modelo principal:</strong> <code>BatchProcess</code> (centraliza conexión y consultas)</li>
            <li><strong>Servicios:</strong> <code>AS400Service</code> y <code>BacknetService</code> (gestionan la lógica de negocio)</li>
            <li><strong>Logger:</strong> clase que almacena trazabilidad con timestamp</li>
            <li><strong>Rutas:</strong> gestionadas desde <code>index.php</code> en función del <code>REQUEST_URI</code></li>
            <li><strong>Interfaz:</strong> vistas HTML + JS con ordenación y visualización de errores</li>
        </ul>

        <h3>2.Procesamiento por origen</h3>
        <p>Ambos orígenes comparten la estructura de lotes, pero cada uno con su <code>process_id</code>:</p>
        <ul>
            <li><code>AS400</code>: <strong>process_id = 2</strong></li>
            <li><code>Backnet</code>: <strong>process_id = 1</strong></li>
        </ul>

        <p>El proceso general:</p>
        <ol>
            <li>Se llama al endpoint <code>/procesar/&lt;origen&gt;</code></li>
            <li>Se obtienen lotes de coste y venta</li>
            <li>Se procesan uno a uno, registrando su estado (OK o error)</li>
            <li>Se actualiza el estado en la base de datos</li>
            <li>Se genera un log explicativo por cada lote</li>
        </ol>

        <h3>3.Estructura de datos por lote</h3>
        <ul>
            <li><code>batch_id</code></li>
            <li><code>building_id</code>, <code>building_name</code></li>
            <li><code>contract_id</code> o <code>fee_id</code> + sus nombres</li>
            <li><code>accommodation_code</code>, <code>accommodation_name</code></li>
            <li><code>agency_id</code>, <code>agency_name</code></li>
            <li><code>start_date</code>, <code>end_date</code></li>
            <li><code>username</code></li>
        </ul>

        <h3>4.Logs y trazabilidad</h3>
        <ul>
            <li>Todos los eventos se registran en archivos de log por origen</li>
            <li>Formato estandarizado con timestamp, nivel, origen y mensaje</li>
            <li>Se usa <code>Logger::logInfo</code> y <code>Logger::logError</code></li>
            <li>Errores capturados incluso cuando no hay lotes disponibles</li>
            <li>En errores globales se intenta recuperar al menos el último lote con estado pendiente</li>
        </ul>

        <h3>5.Vista y ordenación</h3>
        <ul>
            <li>Logs mostrados en tabla interactiva (HTML + JavaScript)</li>
            <li>Se extraen datos desde el mensaje del log con expresiones regulares</li>
            <li>Columnas ordenables y colores por nivel (verde para INFO, rojo para ERROR)</li>
            <li>Se muestran datos como agencia, fechas, contrato, usuario y mensaje</li>
        </ul>

        <h3>6.Modal de documentación</h3>
        <ul>
            <li>Botón "Documentación" activa este modal</li>
            <li>Estilos personalizados + animaciones CSS</li>
            <li>Contiene toda la referencia técnica para mantenimiento y debugging</li>
        </ul>

        <h3>7.Buenas prácticas y mantenimiento</h3>
        <ul>
            <li>Todo el sistema es modular y fácilmente extensible</li>
            <li>Para añadir nuevos orígenes, usar nuevo <code>process_id</code> y extender <code>BatchProcess</code></li>
            <li>Consultar los logs si algún lote no aparece procesado</li>
            <li>Usar excepciones para capturar fallos de conexión o ejecución de SQL</li>
        </ul>

        <h3>8. Conexión a Bases de Datos</h3>
        <p>El sistema centraliza las conexiones a MySQL y ODBC mediante un patrón <strong>Singleton</strong>, definido en <code>config/Database.php</code>. Esto permite una única instancia reutilizable en toda la aplicación, optimizando recursos y facilitando el mantenimiento.</p>

        <ul>
            <li><strong>MySQL:</strong> utilizado para toda la lógica de paros, logs y gestión de lotes</li>
            <li><strong>ODBC (AS400):</strong> conexión externa para obtener datos en tiempo real</li>
        </ul>

        <p>Las credenciales se almacenan en <code>config/Settings.php</code>, lo que permite separar la configuración del código.</p>

        <pre><code>return [
                'MYSQL_HOST' => '',
                'MYSQL_DB'   => '',
                'MYSQL_USER' => '',
                'MYSQL_PASS' => '',
                'ODBC_DSN'   => '',
                'ODBC_USER'  => '',
                'ODBC_PASS'  => '',
            ];</code></pre>

        <p>El modelo <code>BatchProcess</code> ha sido refactorizado para utilizar esta clase:</p>

        <pre><code>public function __construct() {
                $db = Database::getInstance();
                $this->mysql = $db->getMysqlConnection();
                $this->odbc = $db->getOdbcConnection();
            }</code></pre>

        <p>Esto garantiza que todas las consultas y operaciones se realicen de forma centralizada y eficiente.</p>

        <h3>9.Posibles mejoras</h3>
        <ul>
            <li>Exportar logs a Excel o CSV</li>
            <li>Integrar autenticación de usuarios para control de acceso</li>
            <li>Agregar sistema de notificaciones en tiempo real</li>
            <li>Internacionalización para entornos multilingües</li>
        </ul>

        <p><strong>Última actualización:</strong> 2025-03-27</p>
    </div>
</div>