<?php
if (!defined('BASE_URL')) {
    $appRoot = rtrim(str_replace('\\', '/', realpath(dirname(__DIR__)) ?: dirname(__DIR__)), '/');
    $scriptFile = !empty($_SERVER['SCRIPT_FILENAME']) ? rtrim(str_replace('\\', '/', realpath($_SERVER['SCRIPT_FILENAME']) ?: $_SERVER['SCRIPT_FILENAME']), '/') : '';
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $baseUrl = '';

    if ($scriptFile !== '' && $scriptName !== '' && stripos($scriptFile, $appRoot) === 0) {
        $relScript = substr($scriptFile, strlen($appRoot));
        if ($relScript !== '' && strlen($scriptName) >= strlen($relScript) && strcasecmp(substr($scriptName, -strlen($relScript)), $relScript) === 0) {
            $baseUrl = rtrim(substr($scriptName, 0, strlen($scriptName) - strlen($relScript)), '/') . '/';
        }
    }

    if ($baseUrl === '') {
        $docRoot = rtrim(str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: ''), '/');
        $baseUrl = ($docRoot !== '' && stripos($appRoot, $docRoot) === 0)
            ? rtrim(substr($appRoot, strlen($docRoot)), '/') . '/'
            : '/';
    }

    define('BASE_URL', $baseUrl);
}
