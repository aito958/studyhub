<?php
/**
 * Router para el servidor embebido de PHP.
 * Sirve los archivos estaticos existentes y manda el resto a index.php.
 */

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$file = __DIR__ . str_replace('/', DIRECTORY_SEPARATOR, urldecode($path));

if ($path !== '/' && is_file($file)) {
    return false; // deja que el servidor embebido lo entregue
}

require __DIR__ . '/index.php';
