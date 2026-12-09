<?php

// Exercise an ordinary site template request in a separate web application.
require dirname(__DIR__) . '/runtime/bootstrap.php';
$_SERVER['SCRIPT_FILENAME'] = CRAFT_WEB_ROOT . '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET['p'] = 'forest-lifecycle';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_URI'] = '/forest-lifecycle';
$_SERVER['HTTP_HOST'] = getenv('DDEV_SITENAME') . '.ddev.site';
$_SERVER['SERVER_PORT'] = '443';
$_SERVER['HTTPS'] = 'on';
define('CRAFT_CP', false);
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/web.php';
$app->getErrorHandler()->unregister();
$app->getView()->setTemplatesPath(__DIR__ . '/templates');
$response = $app->handleRequest($app->getRequest());
if ($response->statusCode !== 200) {
    throw new RuntimeException('Unexpected site status: ' . $response->statusCode);
}
$response->send();
