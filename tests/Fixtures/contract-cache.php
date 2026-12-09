<?php
require dirname(__DIR__) . '/runtime/bootstrap.php';
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
$app->getErrorHandler()->unregister();

// A peer's globals change between runs, as they do when an admin adds a Global Set.
$peer = new class($argv[2]) extends \Twig\Extension\AbstractExtension implements \Twig\Extension\GlobalsInterface {
    public function __construct(private string $name) {}
    public function getGlobals(): array { return [$this->name => 'value']; }
};
$environment = new \Twig\Environment(new \Twig\Loader\ArrayLoader(['disk-contract' => '{{ "one/two"|before("/") }}']), ['cache' => $argv[1]]);
$environment->addExtension($peer);
$environment->addExtension(new \verbb\forest\web\twig\Extension($environment));
echo $environment->render('disk-contract');
