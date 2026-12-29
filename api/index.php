<?php

// Vercel terminates HTTPS before forwarding to its loopback PHP server.
if (in_array(getenv('VERCEL_ENV'), ['preview', 'production'], true)) {
    $_SERVER['HTTPS'] = 'on';
}

// The router and its Vite assets ship in the same function.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)
    && is_string($path)
    && preg_match('~\A/(?:build/assets/[\w-]+\.(?:css|js|ttf|woff2?)|images/casetrack-icon\.(?:ico|png)|favicon\.ico|robots\.txt)\z~', $path)
    && is_file(__DIR__.'/../public'.$path)) {
    return false;
}

// Laravel should resolve the route against its front controller, even for paths to files.
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = __DIR__.'/../public/index.php';

require $_SERVER['SCRIPT_FILENAME'];
