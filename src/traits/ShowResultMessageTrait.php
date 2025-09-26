<?php
/**
 * @author  Volkan Cekmez Moll
 * @version 2.5
 * @since   2025-03-27
 * @package StopSales2.0
 */

namespace src\traits;

trait ShowResultMessageTrait
{
    private function mostrarMensaje(string $mensaje, bool $exito, string $redirigir, bool $isProduction): void
    {
        $modo = \php_sapi_name() === 'cli' ? 'CLI' : 'WEB';
        $entorno = $isProduction ? 'PRODUCCION' : 'DESARROLLO';

        if ($modo === 'CLI') {
            echo "[{$entorno}] {$mensaje}" . PHP_EOL;
        } else {
            echo <<<HTML
            <!DOCTYPE html>
            <html lang="es">
            <head>
                <meta charset="UTF-8">
                <title>Resultado del proceso</title>
                <meta http-equiv="refresh" content="5;url={$redirigir}">
                <style>
                    body {
                        font-family: Arial, sans-serif;
                        background-color: #f9f9f9;
                        text-align: center;
                        margin-top: 100px;
                    }
                    .message {
                        display: inline-block;
                        padding: 20px;
                        background-color: #d4edda;
                        color: #155724;
                        border: 1px solid #c3e6cb;
                        border-radius: 5px;
                    }
                </style>
            </head>
            <body>
                <div class="message">
                    <h2>{$mensaje} [Modo: {$entorno}]</h2>
                    <p>Redirigiendo en 5 segundos...</p>
                </div>
            </body>
            </html>
            HTML;
        }
    }
}
