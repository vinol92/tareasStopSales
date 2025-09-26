<?php
/**
 * @author  Volkan Cekmez Moll
 * @version 2.4
 * @since   2025-03-27
 * @package StopSales2.0
 */

namespace config;

class Environment
{
    public static function isProduction(): bool
    {
        $produccionFile = __DIR__ . '/../public/produccion.txt';
        return file_exists($produccionFile);
    }
}