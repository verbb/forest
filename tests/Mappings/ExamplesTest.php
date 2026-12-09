<?php

use verbb\forest\helpers\Html;
use verbb\forest\helpers\Obfuscation;
use verbb\forest\helpers\Regex;
use verbb\forest\helpers\Svg;
use verbb\forest\helpers\Typography;
use verbb\forest\helpers\Urls;

it('renders the private SVG loading recipe with configured directories, classes, sanitisation and fallback', function() {
    $directory = dirname(__DIR__) . '/Fixtures/svg';
    $twig = Craft::$app->getView()->createTwig();
    $recipe = file_get_contents($directory . '/loading-compatibility.twig');
    $template = $recipe . "{{ _self.icon('replacement', paths, {class: 'custom'}, 'Status', 'status-id') }}|{{ _self.icon('missing', paths) }}";
    $result = $twig->createTemplate($template)->render(['paths' => [$directory]]);
    expect($result)->toContain('class="custom"', 'role="img"', 'aria-labelledby="status-id"', '>Status</title>', 'Icon unavailable')->not->toContain('<script');
});

it('renders each mapping example for plugins without a Craft 5 release', function(string $slug, string $expected) {
    $template = file_get_contents(dirname(__DIR__) . '/Fixtures/switching/' . $slug . '.twig');
    $twig = Craft::$app->getView()->createTwig();
    $output = $twig->createTemplate($template)->render();
    expect(html_entity_decode($output, ENT_QUOTES | ENT_HTML5, 'UTF-8'))->toContain($expected);
})->with([
    ['craft-email-obfuscator','hello@example.com'],
    ['collections','Bea, Cal'],
    ['expressive','item #'],
    ['path-tools','/thumbs/photo.webp?download=1'],
    ['regex-replace','item #'],
]);

it('renders each mapping example for Craft 5 plugins', function(string $slug) {
    $template = file_get_contents(dirname(__DIR__) . '/Fixtures/switching/' . $slug . '.twig');
    $twig = $slug === 'twig-toolbox' ? projectEnvironment([
        'functions' => ['project_upper' => 'strtoupper'],
        'filters' => ['project_trim' => 'trim'],
        'tests' => ['project_even' => fn($value) => $value % 2 === 0],
        'globals' => ['project_brand' => 'Our Site'],
    ]) : Craft::$app->getView()->createTwig();
    // Console tests supply the web-request value used by these visitor examples.
    $context = in_array($slug, ['device-detect', 'mobile-detect'], true) ? ['craft' => (object)['app' => (object)['request' => (object)['userAgent' => '']]]] : [];
    $output = $twig->createTemplate($template)->render($context);
    $expected = [
        'device-detect'=>'Other device', 'mobile-detect'=>'Other platform', 'curses'=>'*******',
        'minify'=>'&lt;world&gt;', 'classnames'=>'button', 'empty-coalesce'=>'Fallback',
        'craft-excerptify'=>'Hello', 'remarry'=>'&nbsp;', 'supersort'=>'123',
        'video-utils'=>'dQw4w9WgXcQ', 'obfuscator'=>'mailto:', 'datastone-obfuscate'=>'hello@example.com',
        'inline-svg'=>'class="icon search"', 'svg-toolkit'=>'status-title', 'table-of-contents'=>'href="#start"',
        'twig-toolbox'=>'Our Site', 'tailwind-merge'=>'p-1 text-blue-500',
    ];
    expect(html_entity_decode($output, ENT_QUOTES | ENT_HTML5, 'UTF-8'))->toContain(html_entity_decode($expected[$slug], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
})->with(['device-detect','mobile-detect','curses','minify','classnames','empty-coalesce','craft-excerptify','remarry','supersort','video-utils','obfuscator','datastone-obfuscate','inline-svg','svg-toolkit','table-of-contents','twig-toolbox','tailwind-merge']);
