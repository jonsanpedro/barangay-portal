<?php

// Prevent duplicate initialization
if (defined('PORTAL_ERROR_HANDLER_LOADED')) {
    return;
}

define('PORTAL_ERROR_HANDLER_LOADED', true);

// Production error settings
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');

error_reporting(E_ALL);

// Record errors in a protected directory
function portalLogError($type, $file, $line)
{
    $logFile = __DIR__ . '/application_errors.log';

    $entry = sprintf(
        "[%s] [%s] File: %s | Line: %d%s",
        gmdate('Y-m-d H:i:s') . ' UTC',
        $type,
        basename($file),
        $line,
        PHP_EOL
    );

    // Limit log growth to approximately 1 MB
    clearstatcache(true, $logFile);

    if (is_file($logFile) && filesize($logFile) >= 1048576) {
        @rename($logFile, $logFile . '.1.log');
    }

    return @file_put_contents(
        $logFile,
        $entry,
        FILE_APPEND | LOCK_EX
    ) !== false;
}

// Handle PHP warnings and notices
set_error_handler(function ($severity, $message, $file, $line) {

    if (!(error_reporting() & $severity)) {
        return false;
    }

    portalLogError(
        'PHP ERROR ' . $severity,
        $file,
        $line
    );

    return true;
});

// Handle uncaught exceptions
set_exception_handler(function ($exception) {

    portalLogError(
        'UNCAUGHT EXCEPTION',
        $exception->getFile(),
        $exception->getLine()
    );

    if (!headers_sent()) {
        http_response_code(500);
    }

    echo 'Something went wrong. Please try again later.';
});

// Handle fatal errors after initialization
register_shutdown_function(function () {

    $error = error_get_last();

    if ($error === null) {
        return;
    }

    $fatalErrors = [
        E_ERROR,
        E_PARSE,
        E_CORE_ERROR,
        E_COMPILE_ERROR,
        E_USER_ERROR
    ];

    if (in_array($error['type'], $fatalErrors, true)) {

        portalLogError(
            'FATAL ERROR ' . $error['type'],
            $error['file'],
            $error['line']
        );
    }
});