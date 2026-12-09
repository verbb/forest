<?php

use verbb\forest\Forest;
use verbb\forest\errors\ExtensionCollisionException;
use verbb\forest\errors\InvalidExtensionException;
use verbb\forest\helpers\Dates;
use verbb\forest\helpers\Hyphenation;
use verbb\forest\helpers\Media;
use verbb\forest\helpers\Minification;
use verbb\forest\helpers\Numbers;
use verbb\forest\helpers\Obfuscation;
use verbb\forest\helpers\Phone;
use verbb\forest\helpers\Strings;
use verbb\forest\helpers\TextAnalysis;
use verbb\forest\helpers\Units;
use verbb\forest\helpers\Urls;
use verbb\forest\models\Settings;
use verbb\forest\services\Extensions;
use verbb\forest\web\twig\Extension;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;
use Twig\Loader\ArrayLoader;
use Twig\Markup;
use Twig\TwigFunction;
use yii\web\View as YiiView;

it('shows when something else holds the forest global', function() {
    $environment = new \Twig\Environment(new \Twig\Loader\ArrayLoader());
    $environment->addExtension(new class extends \Twig\Extension\AbstractExtension implements \Twig\Extension\GlobalsInterface {
        public function getGlobals(): array { return ['forest' => 'peer']; }
    });
    $environment->addExtension(new \verbb\forest\web\twig\Extension($environment));
    expect(forestOutcome($environment, 'global', 'forest'))->toMatchArray(['status' => 'skipped-collision', 'owner' => 'peer']);
});

it('keeps refusing on every render under the error policy', function() {
    $environment = new \Twig\Environment(new \Twig\Loader\ArrayLoader(['t' => 'x']));
    $environment->addExtension(new class extends \Twig\Extension\AbstractExtension {
        public function getFunctions(): array { return [new \Twig\TwigFunction('sample', fn() => 'peer')]; }
    });
    $extensions = new \verbb\forest\services\Extensions(['settings' => new \verbb\forest\models\Settings(['functions' => ['sample' => fn() => 'forest'], 'collisionPolicy' => 'error'])]);
    $environment->addExtension(new \verbb\forest\web\twig\Extension($environment, $extensions));
    foreach ([1, 2, 3] as $attempt) {
        expect(fn() => $environment->render('t'))->toThrow(\Exception::class, "function 'sample'");
    }
});

function ownershipEnvironment(array $settings, array $peers): Environment
{
    $environment = new Environment(new ArrayLoader());
    foreach ($peers as $name => $peer) {
        $environment->addExtension(new class($name, $peer) extends AbstractExtension {
            public function __construct(private string $name, private array $names) {}
            public function getFunctions(): array { return array_map(fn($name) => new TwigFunction($name, fn() => 'peer'), $this->names); }
        });
    }
    $environment->addExtension(new Extension($environment, new Extensions(['settings' => new Settings($settings)])));
    return $environment;
}

it('resolves concrete wildcard and reserved collisions without replacing natives', function() {
    $sample = fn() => 'forest';
    $environment = ownershipEnvironment(['functions' => ['sample' => $sample, 'external_one' => $sample, 'opaque' => $sample, 'free' => $sample], 'reservedNames' => ['function' => ['opaque']]], ['peer' => ['sample', 'external_*', 'peer_only']]);
    $environment->getFunctions();
    expect(forestOutcome($environment, 'function', 'sample'))->toMatchArray(['status' => 'skipped-collision', 'owner' => 'peer', 'qualified' => true]);
    expect(forestOutcome($environment, 'function', 'external_one')['status'])->toBe('skipped-collision');
    expect(forestOutcome($environment, 'function', 'opaque')['status'])->toBe('reserved-external');
    expect(forestOutcome($environment, 'function', 'free')['status'])->toBe('active');
    expect(forestOutcome($environment, 'function', 'peer_only')['status'])->toBe('native');
    expect($environment->getExtension(Extension::class)->getExtensions()->getQualifiedFunction('sample'))->not->toBeNull();
});

it('rejects invalid duplicate and strict collision configurations', function() {
    expect(fn() => projectEnvironment(['functions' => ['bad-name' => fn() => 1]]))->toThrow(InvalidExtensionException::class);
    expect(fn() => projectEnvironment(['functions' => ['get' => fn() => 1]]))->toThrow(InvalidExtensionException::class, 'Duplicate');
    expect(fn() => projectEnvironment(['collisionPolicy' => 'replace']))->toThrow(InvalidExtensionException::class);
    $environment = ownershipEnvironment(['functions' => ['sample' => fn() => 1], 'collisionPolicy' => 'error'], ['peer' => ['sample']]);
    expect(fn() => $environment->getFunctions())->toThrow(ExtensionCollisionException::class);
});

it('keeps native names out of qualified functions', function() {
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->getExtension(Extension::class)->getExtensions()->getQualifiedFunction('collect'))->toBeNull();
    expect(forestOutcome($twig, 'function', 'collect'))->toMatchArray(['status' => 'native', 'owner' => 'craft']);
    expect(forestOutcome($twig, 'filter', 'column')['owner'])->toBe('craft');
    expect(forestOutcome(new_plain_forest_environment(), 'filter', 'upper')['owner'])->toBe('twig');
});

it('tracks ownership for actual environments without retaining discarded ones', function() {
    $service = new Extensions(['settings' => new Settings()]);
    $environment = new Environment(new ArrayLoader());
    $environment->addExtension(new Extension($environment, $service));
    $reference = WeakReference::create($environment);
    $environment->getFunctions();
    unset($environment);
    gc_collect_cycles();
    expect($reference->get())->toBeNull();
});

it('reports recursive peer metadata instead of overflowing', function() {
    $environment = new Environment(new ArrayLoader());
    $environment->addExtension(new class($environment) extends AbstractExtension {
        public function __construct(private Environment $environment) {}
        public function getFunctions(): array { $this->environment->getExtension(Extension::class)->getFunctions(); return []; }
    });
    $environment->addExtension(new Extension($environment));
    expect(fn() => $environment->getFunctions())->toThrow(LogicException::class, 'recursive');
});

it('reads peer globals only once for an environment', function() {
    $peer = new class extends AbstractExtension implements GlobalsInterface {
        public int $calls = 0;
        public function getGlobals(): array { $this->calls++; return ['peer_global' => 'value']; }
    };
    $environment = new Environment(new ArrayLoader());
    $environment->addExtension($peer);
    $extension = new Extension($environment);
    $environment->addExtension($extension);
    $extension->getGlobals();
    $extension->getGlobals();
    expect($peer->calls)->toBe(1);
});

it('survives a peer whose globals read the environment', function() {
    $environment = new Environment(new ArrayLoader());
    $extension = new Extension($environment);
    $environment->addExtension(new class($extension) extends AbstractExtension implements GlobalsInterface {
        public function __construct(private Extension $extension) {}
        public function getGlobals(): array { return ['seen' => array_key_exists('forest', $this->extension->getGlobals())]; }
    });
    $environment->addExtension($extension);
    expect($extension->getGlobals())->toHaveKey('forest');
});

it('reports ownership through the console command', function() {
    // Console output goes straight to STDOUT, so capture it on the controller instead.
    $controller = new class('extensions', Forest::$plugin) extends \verbb\forest\console\controllers\ExtensionsController {
        public string $output = '';
        public array $rows = [];
        public function stdout($string, ...$format): int|false { $this->output .= $string; return strlen($string); }
        public function table(array $headers, array $data, array $options = []): void { $this->rows = $data; }
    };
    expect($controller->actionIndex())->toBe(0);
    expect($controller->output)->toContain('Forest owns all of its names in this environment.');
    expect($controller->rows)->toBe([]);
    $controller->all = true;
    $controller->output = '';
    expect($controller->actionIndex())->toBe(0);
    $squish = array_values(array_filter($controller->rows, fn($row) => $row[1] === 'squish'));
    expect(array_map(fn($row) => [$row[0], $row[2], $row[3], $row[5]], $squish))->toEqualCanonicalizing([
        ['function', 'active', 'forest', 'forest.squish()'],
        ['filter', 'active', 'forest', ''],
    ]);
});

function new_plain_forest_environment(): Environment
{
    $environment = new Environment(new ArrayLoader());
    $environment->addExtension(new Extension($environment));
    return $environment;
}

it('lets reserved names stand aside under the strict collision policy', function() {
    $environment = ownershipEnvironment(['functions' => ['opaque' => fn() => 1], 'collisionPolicy' => 'error', 'reservedNames' => ['function' => ['opaque']]], []);
    $environment->getFunctions();
    expect(forestOutcome($environment, 'function', 'opaque')['status'])->toBe('reserved-external');
    expect($environment->createTemplate("{{ 'a'|upper }}")->render())->toBe('A');
});

it('lists clashes in diagnostics under the strict collision policy, while rendering still stops', function() {
    $environment = ownershipEnvironment(['collisionPolicy' => 'error'], ['peer' => ['humanize']]);
    expect(forestOutcome($environment, 'function', 'humanize')['status'])->not->toBe('active');
    expect(fn() => $environment->createTemplate("{{ 'a'|upper }}")->render())->toThrow("Forest skipped function 'humanize'");
});
