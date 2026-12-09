<?php

use verbb\forest\Forest;
use verbb\forest\errors\ExtensionCollisionException;
use verbb\forest\errors\ForestException;
use verbb\forest\errors\ForestExceptionInterface;
use verbb\forest\errors\InvalidArgumentException;
use verbb\forest\errors\InvalidExtensionException;
use verbb\forest\helpers\Dates;
use verbb\forest\models\Settings;
use verbb\forest\services\Extensions;
use verbb\forest\web\twig\Extension;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use yii\console\ExitCode;
use yii\log\Logger;

// Rulings from 8 December 2026 on settings, public names and exceptions.

function settingsErrors(array $configuration): array
{
    $settings = new Settings($configuration);
    $settings->validate();
    return $settings->getErrorSummary(true);
}

it('names the offending key in settings errors', function() {
    expect(settingsErrors(['functions' => [fn() => 1]]))->toBe(['Forest functions must be keyed by name; entry 0 has no name.']);
    expect(settingsErrors(['globals' => ['forest' => 1]]))->toBe(["Forest globals can't define forest, which Forest provides."]);
    expect(settingsErrors(['globals' => ['bad-name' => 1]]))->toBe(['Forest globals contains an invalid name: bad-name.']);
    expect(settingsErrors(['collectionMacros' => ['doubled' => 'strtoupper']]))->toBe(['Forest collectionMacros.doubled must be a Closure.']);
    expect(settingsErrors(['collectionMacros' => [fn() => 1]]))->toBe(['Forest collectionMacros must be keyed by name; entry 0 has no name.']);
    expect(settingsErrors(['reservedNames' => ['function' => ['bad-name']]]))->toBe(['Forest reservedNames.function contains an invalid name or wildcard: bad-name.']);
    expect(settingsErrors(['reservedNames' => ['global' => ['for*']]]))->toBe(["Forest reservedNames.global can't reserve forest: for*."]);
    expect(settingsErrors(['reservedNames' => ['global' => ['forest']]]))->toBe(["Forest reservedNames.global can't reserve forest: forest."]);
    expect(settingsErrors(['reservedNames' => ['global' => ['other_*']]]))->toBe([]);
});

it('defaults the collision policy to skip and accepts warn as another name for it', function() {
    expect((new Settings())->collisionPolicy)->toBe('skip');
    expect(settingsErrors(['collisionPolicy' => 'warn']))->toBe([]);
    expect(settingsErrors(['collisionPolicy' => 'skip']))->toBe([]);
    expect(settingsErrors(['collisionPolicy' => 'replace']))->toBe(['Forest collisionPolicy must be skip or error.']);

    foreach (['skip', 'warn'] as $policy) {
        $environment = projectEnvironment(['functions' => ['policy_sample' => fn() => 'forest'], 'collisionPolicy' => $policy]);
        $environment->getLoader()->setTemplate('t', '{{ policy_sample() }}');
        $environment->addFunction(new \Twig\TwigFunction('policy_sample', fn() => 'direct'));
        expect($environment->render('t'))->toBe('direct');
    }
});

it('warns about unknown keys in config/forest.php', function() {
    $file = Craft::$app->getConfig()->configDir . '/forest.php';
    expect(file_exists($file))->toBeFalse();
    file_put_contents($file, "<?php\nreturn ['collisionPolicy' => 'skip', 'colisionPolicy' => 'error', 'buisnessDays' => []];\n");
    $logger = Craft::getLogger();
    $before = count($logger->messages);

    try {
        (new Extensions())->getDeclarations('function');
    } finally {
        unlink($file);
    }

    $warnings = array_filter(array_slice($logger->messages, $before), fn($message) => $message[1] === Logger::LEVEL_WARNING && is_string($message[0]) && str_contains($message[0], 'unknown keys'));
    expect(array_map(fn($message) => $message[0], array_values($warnings)))->toBe(['Forest ignored unknown keys in config/forest.php: colisionPolicy, buisnessDays.']);
});

it('checks the configured region on first use and in the console command, not on every request', function() {
    // A well-formed region passes settings validation without loading the holiday data.
    expect(settingsErrors(['businessDays' => ['region' => 'zz-nowhere']]))->toBe([]);
    expect(settingsErrors(['businessDays' => ['region' => 'nowhere']]))->toBe(['Forest businessDays: region must be a supported holiday calendar code.']);

    $settings = Forest::$plugin->getSettings();
    $original = $settings->businessDays;
    $settings->businessDays = ['region' => 'zz-nowhere'];

    try {
        expect(fn() => Dates::businessIsDay('2026-03-09'))->toThrow(InvalidArgumentException::class, 'Unknown holiday region');
        $controller = new class('extensions', Forest::$plugin) extends \verbb\forest\console\controllers\ExtensionsController {
            public string $errors = '';
            public function stderr($string, ...$format): int|false { $this->errors .= $string; return strlen($string); }
            public function stdout($string, ...$format): int|false { return strlen($string); }
        };
        expect($controller->actionIndex())->toBe(ExitCode::CONFIG);
        expect($controller->errors)->toContain('Unknown holiday region');
    } finally {
        $settings->businessDays = $original;
    }
});

it('lists holidays for the configured region when no region is passed', function() {
    $settings = Forest::$plugin->getSettings();
    $original = $settings->businessDays;

    try {
        $settings->businessDays = [];
        expect(fn() => Dates::businessHolidays(2026))->toThrow(InvalidArgumentException::class, 'region is required when businessDays.region is not configured.');
        expect(fn() => Dates::businessHolidaysOn('2026-07-14'))->toThrow(InvalidArgumentException::class, 'region is required when businessDays.region is not configured.');
        $settings->businessDays = ['region' => 'fr'];
        expect(Dates::businessHolidays(2026))->toBe(Dates::businessHolidays(2026, 'fr'));
        expect(Dates::businessHolidays(2026, null))->toBe(Dates::businessHolidays(2026, 'fr'));
        expect(array_column(Dates::businessHolidaysOn('2026-07-14'), 'id'))->toBe(array_column(Dates::businessHolidaysOn('2026-07-14', 'fr'), 'id'));
        expect(Dates::businessHolidays(2026, 'au-vic'))->not->toBe(Dates::businessHolidays(2026));
    } finally {
        $settings->businessDays = $original;
    }
});

it('names the first argument data in get, has, has_any and set', function() {
    $environment = new Environment(new ArrayLoader());
    $environment->addExtension(new Extension($environment));
    $render = fn(string $template) => $environment->createTemplate($template)->render();
    expect($render('{{ get(data={a: {b: 1}}, path="a.b") }}'))->toBe('1');
    expect($render('{{ has(data={a: null}, path="a") ? "yes" : "no" }}'))->toBe('yes');
    expect($render('{{ has_any(data={a: 1}, paths=["x", "a"]) ? "yes" : "no" }}'))->toBe('yes');
    expect($render('{{ set(data={a: 1}, path="b", value=2)|json_encode|raw }}'))->toBe('{"a":1,"b":2}');
    expect($render('{{ forest.get(data={a: 1}, path="a") }}'))->toBe('1');
    expect(fn() => $render('{{ set(data="text", path="a", value=1) }}'))->toThrow(\Twig\Error\RuntimeError::class, "parameter 'data' must be an array.");
});

it('marks every Forest exception with one interface', function() {
    foreach ([ForestException::class, InvalidExtensionException::class, ExtensionCollisionException::class, InvalidArgumentException::class] as $class) {
        expect(new $class('x'))->toBeInstanceOf(ForestExceptionInterface::class);
    }

    try {
        Dates::businessHolidays(2026, 'nowhere');
    } catch (ForestExceptionInterface $exception) {
        expect($exception)->toBeInstanceOf(\InvalidArgumentException::class);
    }

    expect($exception ?? null)->not->toBeNull();
});
