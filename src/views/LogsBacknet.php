<?php

/**
 * @author  Volkan Cekmez Moll
 * @version 1.2
 * @since   2025-03-19
 * @package StopSales2.0
 */

require_once __DIR__ . '/templates/Header.php';

use src\models\Logger;

$logs = Logger::getLogs('backnet');
?>

<main>
    <h2>Logs de Backnet</h2>
    <table id="logsTable" border="1">
        <?php require_once __DIR__ . '/templates/table/HeaderTable.php'; ?>
        <?php require_once __DIR__ . '/templates/table/BodyTableBacknet.php'; ?>
    </table>
</main>

<?php require_once __DIR__ . '/templates/Footer.php'; ?>