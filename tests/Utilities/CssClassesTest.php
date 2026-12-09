<?php

use verbb\forest\helpers\CssClasses;
use verbb\forest\helpers\Device;
use verbb\forest\helpers\Html;
use verbb\forest\helpers\Media;
use verbb\forest\helpers\Minification;
use verbb\forest\helpers\Numbers;
use verbb\forest\helpers\Profanity;
use verbb\forest\helpers\Strings;

it('composes stable unique class tokens from nested lists and conditional maps', function() {
    expect(CssClasses::compose('a b', ['b', ['c', false, null]], ['d e' => true, 'x' => false], "\n a\tc", 'p-2 p-4'))->toBe('a b c d e p-2 p-4');
    expect(CssClasses::compose(null, false, '', ' ', []))->toBe('');
    expect(CssClasses::compose('0 00 A a'))->toBe('0 00 A a');
    expect(fn() => CssClasses::compose(new stdClass()))->toThrow(InvalidArgumentException::class, 'values');
    expect(CssClasses::compose(true, 0, 2, 3.5))->toBe('0 2 3.5');
    expect(CssClasses::compose([2 => 'gap']))->toBe('gap');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ cx("a", ["b", {c: true, d: false}]) }}|{{ forest.cx("a", "b", "a") }}')->render())->toBe('a b c|a b');
    expect(Craft::$app->getView()->renderString('<div class="{{ cx(value) }}"></div>', ['value' => '"onclick="bad'], \craft\web\View::TEMPLATE_MODE_SITE, true))->toBe('<div class="&quot;onclick=&quot;bad"></div>');
});

it('merges Tailwind 4 conflicts without losing later duplicates or unrelated classes', function() {
    expect(CssClasses::tailwindMerge('p-2 p-4 p-2'))->toBe('p-2');
    expect(CssClasses::tailwindMerge('p-2', ['p-4'], ['p-8' => true]))->toBe('p-8');
    expect(CssClasses::tailwindMerge('px-4 py-2', 'p-1'))->toBe('p-1');
    expect(CssClasses::tailwindMerge('p-1', 'px-4'))->toBe('p-1 px-4');
    expect(CssClasses::tailwindMerge('hover:p-2 p-2', 'hover:p-4'))->toBe('p-2 hover:p-4');
    expect(CssClasses::tailwindMerge('p-2! p-4! p-8'))->toBe('p-4! p-8');
    expect(CssClasses::tailwindMerge('w-[10px] w-[20px]'))->toBe('w-[20px]');
    expect(CssClasses::tailwindMerge('card custom-widget p-2', 'p-4'))->toBe('card custom-widget p-4');
    expect(CssClasses::tailwindMerge(null, false, ''))->toBe('');
    expect(CssClasses::compose('p-2 p-4 p-2'))->toBe('p-2 p-4');
    expect(fn() => CssClasses::tailwindMerge(new stdClass()))->toThrow(InvalidArgumentException::class);
});

it('keeps independent Tailwind 3 and 4 engines with consistent composed inputs', function() {
    expect(CssClasses::tailwindMergeV3('p-2', ['hover:p-3','p-4']))->toBe('hover:p-3 p-4');
    expect(CssClasses::tailwindMergeV3('!p-2 !p-4 px-2 px-6'))->toBe('!p-4 px-6');
    expect(CssClasses::tailwindMergeV3('text-sm/6 text-lg/7 custom'))->toBe('text-lg/7 custom');
    expect(CssClasses::tailwindMergeV3(null,'p-2',false,'p-4'))->toBe('p-4');
    expect(CssClasses::tailwindMerge('p-2','p-4'))->toBe('p-4');
});
