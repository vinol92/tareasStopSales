<?php
/**
 * @author  Volkan Cekmez Moll
 * @version 1.2
 * @since   2025-03-19
 * @package StopSales2.0
 */
?>

 <!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Paro de Ventas</title>
    <link rel="stylesheet" href="/assets/css/styles.css">
    <script src="/assets/js/scripts.js" defer></script>
</head>
<body>
    <header>
        <h1>Gestión de Paro de Ventas</h1>
        <nav>
            <ul>
                <li><a href="/logs/as400">Logs AS400</a></li>
                <li><a href="/logs/backnet">Logs Backnet</a></li>
                <li><a href="/procesar/as400">Procesar AS400</a></li>
                <li><a href="/procesar/backnet">Procesar Backnet</a></li>
                <li><a href="/procesar/documentos">Procesar Documentos</a></li>
                <li><a href="#" id="openDoc">Documentación</a></li>
            </ul>
        </nav>
    </header>

    

    <main>
    <?php require_once __DIR__ . '/modal/Modal.php'; ?>