<?php

use verbb\forest\helpers\CssClasses;
use verbb\forest\helpers\Dates;
use verbb\forest\helpers\Device;
use verbb\forest\helpers\Hyphenation;
use verbb\forest\helpers\Media;
use verbb\forest\helpers\Minification;
use verbb\forest\helpers\Numbers;
use verbb\forest\helpers\Obfuscation;
use verbb\forest\helpers\Phone;
use verbb\forest\helpers\Profanity;
use verbb\forest\helpers\Strings;
use verbb\forest\helpers\TextAnalysis;
use verbb\forest\helpers\Units;
use verbb\forest\helpers\Urls;
use Twig\Error\RuntimeError;
use Twig\Markup;
use yii\web\View as YiiView;

it('keeps Craft asset placeholders through minify', function(array $options) {
    $page = '<!doctype html><html><head>' . YiiView::PH_HEAD . '<title>x</title></head><body>' . YiiView::PH_BODY_BEGIN . '<p>x</p>' . YiiView::PH_BODY_END . '</body></html>';
    $minified = Minification::minify($page, 'html', $options);
    expect($minified)->toContain(YiiView::PH_HEAD, YiiView::PH_BODY_BEGIN, YiiView::PH_BODY_END)->not->toContain('FOREST');
    expect(strpos($minified, YiiView::PH_HEAD))->toBeLessThan(strpos($minified, '</head>'));
})->with([[[]], [['preserveLicenseComments' => false]], [['removeComments' => false]]]);

it('keeps head and body assets when a whole page is minified', function() {
    $view = Craft::$app->getView();
    $directory = sys_get_temp_dir() . '/forest-minify-' . bin2hex(random_bytes(8));
    mkdir($directory);
    file_put_contents($directory . '/page.twig', '{% apply minify|raw %}<!doctype html><html><head><title>x</title>{{ head() }}</head><body>{{ beginBody() }}<p>x</p>{{ endBody() }}</body></html>{% endapply %}{% css "p{color:red}" %}{% js "window.ready=1" %}');
    $mode = $view->getTemplateMode();
    $view->setTemplateMode(\craft\web\View::TEMPLATE_MODE_SITE);
    $root = $view->getTemplatesPath();
    try {
        $view->setTemplatesPath($directory);
        $output = $view->renderPageTemplate('page', [], \craft\web\View::TEMPLATE_MODE_SITE);
        expect($output)->toContain('color:red', 'window.ready=1')->not->toContain('YII-BLOCK', 'FOREST');
    } finally {
        $view->setTemplatesPath($root);
        $view->setTemplateMode($mode);
        unlink($directory . '/page.twig');
        rmdir($directory);
    }
});

it('minifies all four modes while preserving raw text data scripts and inline spacing', function() {
    expect(Minification::minify('p { color: red; margin: 0px; }', 'css'))->toBe('p{color:red;margin:0}');
    expect(Minification::minify("var x = 1; // comment\nvar y = 'a b';", 'js'))->toBe("var x=1;var y='a b';");
    $input = '<p>Hello <b>world</b> !</p><pre> a  b' . "\n" . '</pre><textarea> a  b </textarea><style>p { color: red; }</style><script>var x = 1;</script><script type="application/ld+json"> { "text": " a  b " } </script>';
    $html = Minification::minify($input);
    expect($html)->toContain('<p>Hello <b>world</b> !</p>', '<style>p { color: red; }</style>', '<script>var x = 1;</script>', '<pre> a  b' . "\n" . '</pre>', '<textarea> a  b </textarea>', '> { "text": " a  b " } </script>');
    $all = Minification::minify($input, 'all');
    expect($all)->toContain('<style>p{color:red}</style>', '<script>var x=1;</script>', '> { "text": " a  b " } </script>');
    expect(Minification::minify('<!DOCTYPE html><html><head><title>A</title></head><body><p>Hi</p></body></html>'))->toContain('<!DOCTYPE html>', '<html>', '</html>');
    expect(Minification::minify('<script type="text/template"> <b> a  b </b> </script>', 'all'))->toContain('> <b> a  b </b> </script>');
});

it('preserves modern javascript css strings license comments and source policy', function() {
    $js = 'const text = `hello ${name}`; const r = /a\\/b/g; const x = data?.item ?? "a b";';
    $min = Minification::minify($js, 'js');
    expect($min)->toContain('`hello ${name}`', '/a\\/b/g', '?.', '??', '"a b"');
    expect(Minification::minify('a { width: calc(100% - 2rem); --label: "a  b"; background: url("https://example.test/a b.png"); }', 'css'))->toContain('calc(100% - 2rem)', '"a  b"', 'https://example.test/a b.png');
    expect(Minification::minify('/*! License */ var a = 1;', 'js'))->toContain('License');
    expect(Minification::minify('/*! License */ var a = 1;', 'js', ['preserveLicenseComments' => false]))->not->toContain('License');
    $limits = [ini_get('memory_limit'), ini_get('pcre.backtrack_limit'), ini_get('max_execution_time')];
    expect(Minification::minify('@import "https://example.invalid/a.css"; a { color: red; }', 'css'))->toContain('@import');
    expect([ini_get('memory_limit'), ini_get('pcre.backtrack_limit'), ini_get('max_execution_time')])->toBe($limits);
});

it('supports disabled minification options captured blocks and ordinary escaping', function() {
    $input = '<!-- keep --><p> a   b </p>';
    expect(Minification::minify($input, 'html', [], false))->toBe($input);
    expect(Minification::minify($input, 'html', ['removeComments' => false, 'collapseWhitespace' => false]))->toContain('<!-- keep -->', 'a   b');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{% apply minify("html")|raw %}<p>{{ label }}</p>{% endapply %}')->render(['label' => '<script>']))->toBe('<p>&lt;script&gt;</p>');
    expect($twig->createTemplate('{{ minify("<p>Hi</p>") }}')->render())->toBe('&lt;p&gt;Hi&lt;/p&gt;');
    expect(Minification::minify(str_repeat('x',262145)))->toBe(str_repeat('x',262145));
    foreach ([fn() => Minification::minify([]), fn() => Minification::minify('x','file'), fn() => Minification::minify('x','html',['loadFile'=>true])] as $call) {expect($call)->toThrow(InvalidArgumentException::class);}
});
