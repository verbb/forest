<?php

use verbb\forest\Forest;
use verbb\forest\errors\ExtensionCollisionException;
use verbb\forest\errors\InvalidExtensionException;
use verbb\forest\models\Settings;
use verbb\forest\services\Extensions;
use verbb\forest\web\twig\Extension;
use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;
use Twig\Loader\ArrayLoader;
use Twig\TwigFunction;

it('executes the accepted native mapping', function(string $expression, mixed $expected) {
    $twig = Craft::$app->getView()->createTwig();
    $output = $twig->createTemplate('{{ (' . $expression . ')|json_encode|raw }}')->render();
    expect(json_decode($output, true, 512, JSON_THROW_ON_ERROR))->toEqual($expected);
})->with(require __DIR__ . '/../Fixtures/native-examples.php');

it('retains native exactly-one failures and distinguishes balanced split from splitIn', function() {
    $twig = Craft::$app->getView()->createTwig();
    expect(fn() => $twig->createTemplate('{{ collect([]).sole() }}')->render())->toThrow(RuntimeError::class);
    expect(fn() => $twig->createTemplate('{{ collect([1, 2]).sole() }}')->render())->toThrow(RuntimeError::class);
    expect($twig->createTemplate('{{ collect(1..10).splitIn(3).map(v => v.count()).all()|json_encode|raw }}')->render())->toBe('[4,4,2]');
    foreach (['collect', 'combine', 'ul', 'ol', 'svg', 'date'] as $name) {
        expect($twig->getExtension(Extension::class)->getExtensions()->getQualifiedFunction($name))->toBeNull();
    }
});

it('uses native list rendering SVG rendering and explicit purification', function() {
    $view = Craft::$app->getView();
    $html = $view->renderString('{{ ul(["<text>"]) }}|{{ ol(["item"]) }}|{{ svg(markup) }}|{{ dirty|purify }}', [
        'markup' => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1 1"><path d="M0 0"/></svg>',
        'dirty' => '<script>alert(1)</script><b>kept</b>',
    ], \craft\web\View::TEMPLATE_MODE_SITE, true);
    expect($html)->toContain('<ul>', '&lt;text&gt;', '<ol>', '<svg', '<b>kept</b>');
    expect($html)->not->toContain('<script>');
});

it('uses native SVG sanitisation without a Forest alias', function() {
    $twig = Craft::$app->getView()->createTwig();
    $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script><path onload="alert(1)" d="M0 0"/></svg>';
    $result = $twig->createTemplate('{{ svg(markup, sanitize=true, namespace=false) }}')->render(['markup'=>$svg]);
    expect($result)->toContain('<svg', '<path')->not->toContain('<script', 'onload', 'alert(1)');
});

it('executes native mappings for nested columns, immutable removal and balanced groups', function() {
    $view = Craft::$app->getView();
    expect($view->renderString('{{ rows|column("profile.name")|join(",") }}', ['rows' => [['profile'=>['name'=>'Ada']],['profile'=>['name'=>'Lin']]]]))->toBe('Ada,Lin');
    expect($view->renderString('{{ collect(data).except("a.b").all()|json_encode }}', ['data'=>['a'=>['b'=>1,'c'=>2]]]))->toBe('{"a":{"c":2}}');
    expect($view->renderString('{{ collect([1,2,3,4,5]).split(2).map(v => v.count()).all()|json_encode }}'))->toBe('[3,2]');
});
