<?php
require dirname(__DIR__) . '/runtime/bootstrap.php';
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
$app->getErrorHandler()->unregister();
$environment = $app->getView()->getTwig();

// A Forest filter proves the extension is usable, not only attached. Without Forest it's an unknown filter.
try {
    $render = $environment->createTemplate("{{ 'life/cycle'|before('/') }}")->render();
} catch (\Twig\Error\SyntaxError $exception) {
    $render = str_contains($exception->getMessage(), 'before') ? 'unknown filter' : $exception->getMessage();
}

echo json_encode([
    'installed' => $app->getPlugins()->isPluginInstalled('forest'),
    'enabled' => $app->getPlugins()->isPluginEnabled('forest'),
    'extension' => $environment->hasExtension(\verbb\forest\web\twig\Extension::class),
    'render' => $render,
], JSON_THROW_ON_ERROR);
