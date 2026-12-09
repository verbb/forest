<?php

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
use verbb\forest\web\twig\Extension;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Extension\AbstractExtension;
use Twig\Markup;
use Twig\TwigFilter;
use Twig\TwigFunction;
use yii\web\View as YiiView;

it('registers a Forest extension in the actual Craft environment', function() {
    expect(Craft::$app->getView()->getTwig()->hasExtension(Extension::class))->toBeTrue();
});

it('respects concrete and wildcard peer ownership in either extension order', function(bool $first, bool $wildcard) {
    $configured = projectEnvironment(['functions' => ['project_sample' => fn() => 'forest']]);
    $extension = $configured->getExtension(Extension::class);
    $environment = new Environment(new \Twig\Loader\ArrayLoader());
    $forest = new Extension($environment, $extension->getExtensions());
    $peer = new class($wildcard) extends AbstractExtension {
        public function __construct(private bool $wildcard) {}
        public function getFunctions(): array { return [new TwigFunction($this->wildcard ? 'project_*' : 'project_sample', fn(...$args)=>'peer')]; }
    };
    foreach ($first ? [$forest,$peer] : [$peer,$forest] as $item) { $environment->addExtension($item); }
    expect($environment->createTemplate('{# order:' . (int)$first . ',wildcard:' . (int)$wildcard . ' #}{{ project_sample() }}')->render())->toBe('peer');
    expect(forestOutcome($environment, 'function', 'project_sample')['status'])->toBe('skipped-collision');
})->with([[true,true],[true,false],[false,true],[false,false]]);

it('registers ordinary enumerable functions filters and tests', function() {
    $environment = projectEnvironment([
        'functions' => ['project_sample' => fn($value='default')=>$value],
        'filters' => ['project_sample' => fn($value)=>strtoupper($value)],
        'tests' => ['project_sample' => fn($value)=>$value==='yes'],
    ]);
    expect($environment->createTemplate('{{ project_sample() }}|{{ "text"|project_sample }}|{{ "yes" is project_sample ? "yes" : "no" }}')->render())->toBe('default|TEXT|yes');
    expect($environment->getFunctions())->toHaveKey('project_sample');
    expect($environment->getFilters())->toHaveKey('project_sample');
    expect($environment->getTests())->toHaveKey('project_sample');
});

it('leaves every built-in name free of Twig and Craft natives', function() {
    $twig = Craft::$app->getView()->createTwig();
    $skipped = array_filter($twig->getExtension(Extension::class)->getExtensions()->getDiagnostics($twig), fn($entry) => in_array($entry['status'], ['skipped-collision', 'reserved-external'], true));
    expect(array_column($skipped, 'name'))->toBe([]);
});

it('adds the filter forms people reach for', function() {
    $twig = Craft::$app->getView()->createTwig();
    $source = '{{ data|has("a") ? "y" : "n" }}|{{ data|has_any(["z", "a"]) ? "y" : "n" }}|{{ "One two three"|read_time(60) }}|{{ ("One two."|text_stats).words }}|{{ ("<h2>A</h2>"|headings)|length }}|{{ ("<h2>A</h2>"|table_of_contents)|length }}';
    expect($twig->createTemplate($source)->render(['data' => ['a' => 1]]))->toBe('y|y|3|2|1|1');
});

it('leaves a peer colour filter in place and keeps Forest colour functions reachable', function() {
    $twig = Craft::$app->getView()->createTwig();
    $twig->addExtension(new class extends AbstractExtension {
        public function getFilters(): array { return [new TwigFilter('mix', fn() => 'legacy')]; }
    });
    $template = "{{ 'red'|mix('blue') }}|{{ forest.mix('red', 'blue', 50) }}|{{ color('red')|trim('#') }}|{{ color_components('red', 'rgb').red }}|{{ forest.complement('blue') }}|{{ 'white' is light_color ? 'light' : 'dark' }}";
    expect($twig->createTemplate($template)->render())->toBe('legacy|#800080|ff0000|255|#ffff00|light');
    expect($twig->getExtension(Extension::class)->getExtensions()->getQualifiedFunction('mix'))->not->toBeNull();
});
