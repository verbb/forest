<?php

// Exercise the CP in a separate web application without replacing the console app.
require dirname(__DIR__) . '/runtime/bootstrap.php';
$_SERVER['SCRIPT_FILENAME'] = CRAFT_WEB_ROOT . '/index.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$path = $argv[1] ?? 'forest/settings';
$_GET['p'] = 'admin/' . $path;
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['REQUEST_URI'] = '/admin/' . $path;
$_SERVER['HTTP_HOST'] = getenv('DDEV_SITENAME') . '.ddev.site';
$_SERVER['SERVER_PORT'] = '443';
$_SERVER['HTTPS'] = 'on';
define('CRAFT_CP', true);
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/web.php';
$app->getErrorHandler()->unregister();
$app->getUser()->setIdentity(\craft\elements\User::find()->admin()->one());
foreach ((new \craft\web\twig\variables\Cp())->nav() as $item) {
    if (($item['url'] ?? null) === 'forest' || ($item['id'] ?? null) === 'nav-forest') {
        throw new RuntimeException('Forest must not appear in control panel navigation.');
    }
}
try {
    $response = $app->handleRequest($app->getRequest());
    echo $response->statusCode;
} catch (\yii\web\NotFoundHttpException $exception) {
    echo $exception->statusCode;
}
