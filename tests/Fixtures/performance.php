<?php
require dirname(__DIR__) . '/runtime/bootstrap.php';
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
$app->getErrorHandler()->unregister();
$engines = [
    'TalesFromADev\\TailwindMerge\\TailwindMerge',
    'Masterminds\\HTML5', 'Symfony\\Component\\CssSelector\\CssSelectorConverter',
    'Michelf\\SmartyPants', 'OzdemirBurak\\Iris\\Color\\Factory', 'League\\Uri\\Uri',
    'League\\Csv\\Reader', 'League\\Csv\\Writer', 'Spatie\\CalendarLinks\\Link',
];
$beforeClasses = array_filter($engines, fn($class) => class_exists($class, false));
$memory = memory_get_usage(true);
$twig = $app->getView()->createTwig();
$peer = new class extends \Twig\Extension\AbstractExtension implements \Twig\Extension\GlobalsInterface {
    public array $calls = ['functions' => 0, 'filters' => 0, 'tests' => 0, 'globals' => 0];
    public function getFunctions(): array { $this->calls['functions']++; return []; }
    public function getFilters(): array { $this->calls['filters']++; return []; }
    public function getTests(): array { $this->calls['tests']++; return []; }
    public function getGlobals(): array { $this->calls['globals']++; return []; }
};
$twig->addExtension($peer);
$extension = $twig->getExtension(\verbb\forest\web\twig\Extension::class);
$twig->createTemplate('Plain template')->render();
$afterClasses = array_filter($engines, fn($class) => class_exists($class, false));
$initialCalls = $peer->calls;
for ($index = 0; $index < 100; $index++) { $extension->verify(); }
$finalCalls = $peer->calls;
$template = $twig->createTemplate('{% for n in 1..1000 %}{{ forest.before("prefix/value", "/") }}{% endfor %}');
$start = hrtime(true);
$output = $template->render();
$warmMs = (hrtime(true) - $start) / 1e6;
$samples = [];
for ($index = 0; $index < 20; $index++) {
    $start = hrtime(true);
    $environment = $app->getView()->createTwig();
    $environment->getExtension(\verbb\forest\web\twig\Extension::class)->verify();
    $samples[] = (hrtime(true) - $start) / 1e6;
    unset($environment);
    gc_collect_cycles();
}
$sorted = $samples; sort($sorted);
$result = [
    'php' => PHP_VERSION, 'craft' => Craft::$app->getVersion(), 'twig' => \Twig\Environment::VERSION,
    'definitions' => count($extension->getExtensions()->getDeclarations('function')) + count($extension->getExtensions()->getDeclarations('filter')) + count($extension->getExtensions()->getDeclarations('test')),
    'registrationSamplesMs' => $samples, 'registrationP95Ms' => $sorted[18],
    'warm1000CallsMs' => $warmMs, 'outputLength' => strlen($output),
    'memoryDeltaBytes' => memory_get_usage(true) - $memory,
    'specialistsAlreadyLoaded' => array_values($beforeClasses),
    'specialistsLoadedByIdleRender' => array_values(array_diff($afterClasses, $beforeClasses)),
    'initialPeerCalls' => $initialCalls, 'finalPeerCalls' => $finalCalls,
];
echo json_encode($result, JSON_THROW_ON_ERROR);
