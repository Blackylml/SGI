<?php
/**
 * Configuración dinámica del sistema
 * Este archivo detecta automáticamente la carpeta raíz del proyecto
 * para que funcione sin importar en dónde esté ubicado
 */

// Detectar la carpeta raíz del proyecto dinámicamente
if (!function_exists('getProjectRoot')) {
    function getProjectRoot() {
        // Obtener la ruta actual del script
        $scriptPath = $_SERVER['SCRIPT_FILENAME'];

        // Encontrar la carpeta que contiene el archivo index.php, admin.php o similar
        // Subir directorios hasta encontrar una carpeta con archivos del sistema
        $dir = dirname($scriptPath);

        // La carpeta raíz es donde está este config.php
        return $dir;
    }
}

// Detectar el nombre de la carpeta del proyecto
if (!function_exists('getProjectFolder') ) {
    function getProjectFolder() {
        $root = getProjectRoot();
        return basename($root);
    }
}

// Detectar la ruta web de la carpeta del proyecto
if (!function_exists('getWebPath')) {
    function getWebPath() {
        // Obtener el script actual ej: /web/SGI - copia/admin.php
        $scriptName = $_SERVER['SCRIPT_NAME'];

        // Extraer la parte que incluye /web/[carpeta]
        // Patrón: /web/[nombre-carpeta]/[archivo.php]
        preg_match('/\/web\/[^\/]+/', $scriptName, $matches);

        if (!empty($matches)) {
            return $matches[0];
        }

        // Fallback: construir desde el nombre de la carpeta
        return '/web/' . getProjectFolder();
    }
}

// Detectar el protocolo y host
if (!function_exists('getFullUrl')) {
    function getFullUrl($path = '') {
        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
        $host = $_SERVER['HTTP_HOST'];

        return $protocol . $host . $path;
    }
}

// Generar URL a un archivo del proyecto
if (!function_exists('getProjectUrl')) {
    function getProjectUrl($file = '') {
        $webPath = getWebPath();
        $url = $webPath;

        if (!empty($file)) {
            $url .= '/' . ltrim($file, '/');
        }

        return getFullUrl($url);
    }
}

// Constantes globales
define('PROJECT_ROOT', getProjectRoot());
define('PROJECT_FOLDER', getProjectFolder());
define('WEB_PATH', getWebPath());

// Ruta de archivos (mantener como antes)
if (!defined('FILES_DIR')) {
    define('FILES_DIR', 'D:\\');
}

if (!defined('OBSOLETE_DIR')) {
    define('OBSOLETE_DIR', 'D:\\Obsoletos\\SISTEMA');
}

// URLs para emails
define('BASE_URL', getFullUrl(WEB_PATH));
