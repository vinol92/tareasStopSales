<?php

/**
 * @author  Volkan Cekmez Moll
 * @version 1.0
 * @since   2025-03-19
 * @package StopSales2.0
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/Settings.php';

// Obtener la URL y parámetros
$url = isset($_GET['url']) ? rtrim($_GET['url'], '/') : '';
$params = $_GET;
unset($params['url']);

// Definir las rutas
$routes = [
    'logs/as400' => ['controller' => 'src\controllers\AS400Controller', 'method' => 'mostrarLogs'],
    'logs/backnet' => ['controller' => 'src\controllers\BacknetController', 'method' => 'mostrarLogs'],
    'procesar/as400' => ['controller' => 'src\controllers\AS400Controller', 'method' => 'ejecutarProceso'],
    'procesar/backnet' => ['controller' => 'src\controllers\BacknetController', 'method' => 'ejecutarProceso'],
    'procesar/documentos' => ['controller' => 'src\controllers\DocumentController', 'method' => 'processDocuments'],
    'procesar/update-states' => ['controller' => 'src\controllers\StateController', 'method' => 'updateStates']
];

// Verificar si la URL existe en las rutas
if (array_key_exists($url, $routes)) {
    $controllerName = $routes[$url]['controller'];
    $method = $routes[$url]['method'];

    $controller = new $controllerName();
    call_user_func_array([$controller, $method], [$params]);
} else {
    $viewFile = __DIR__ . '/../src/views/' . ucfirst($url) . '.php';
    if (file_exists($viewFile)) {
        require_once $viewFile;
    } else {
        http_response_code(404);
        include_once __DIR__ . '/../src/views/404.php';
    }
}
