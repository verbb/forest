<?php
require dirname(__DIR__) . '/runtime/bootstrap.php';
try {
    $app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
    $app->getErrorHandler()->unregister();
    $twig = $app->getView()->getTwig();
    $result = $twig->createTemplate('{{ project_greeting() }}|{{ forest.project_greeting(name="Ada") }}|{{ "text"|project_shout }}|{{ 2 is project_positive ? "yes" : "no" }}|{{ project_label }}|{{ project_object.label }}|{{ project_context() }}|{{ forest.get({name: "nested"}, "name") }}')->render(['current' => 'context']);
    echo json_encode(['output' => $result, 'closure' => $twig->getGlobals()['project_callback'] instanceof Closure]);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage());
    exit(2);
}
