<?php

use verbb\forest\helpers\Colors;
use Twig\Error\RuntimeError;

it('converts known colour vectors to scalar output in every supported space', function(string $format, string $expected) {
    expect(Colors::color('red', $format))->toBe($expected);
    $twig = Craft::$app->getView()->createTwig();
    $output = $twig->createTemplate('{{ color(value, format) }}|{{ value|color(format) }}|{{ forest.color(value, format) }}')->render(['value' => 'red', 'format' => $format]);
    expect($output)->toBe(implode('|', array_fill(0, 3, $expected)));
})->with([
    ['hex', '#ff0000'], ['hexa', '#ff0000ff'], ['rgb', 'rgb(255,0,0)'], ['rgba', 'rgba(255,0,0,1)'],
    ['hsl', 'hsl(0,100%,50%)'], ['hsla', 'hsla(0,100%,50%,1)'], ['hsv', 'hsv(0,100%,100%)'],
    ['cmyk', 'cmyk(0,100,100,0)'], ['oklch', 'oklch(62.8% 0.2577 29.23)'],
]);

it('exposes named scalar components with documented scales and alpha', function() {
    expect(Colors::colorComponents('#ff000080'))->toBe(['red' => 255, 'green' => 0, 'blue' => 0, 'alpha' => 0.5]);
    expect(Colors::colorComponents('red', 'hex'))->toBe(['red' => 'ff', 'green' => '00', 'blue' => '00']);
    expect(Colors::colorComponents('red', 'hexa'))->toBe(['red' => 'ff', 'green' => '00', 'blue' => '00', 'alpha' => 1.0]);
    expect(Colors::colorComponents('red', 'hsl'))->toBe(['hue' => 0.0, 'saturation' => 100.0, 'lightness' => 50.0]);
    expect(Colors::colorComponents('red', 'cmyk'))->toBe(['cyan' => 0.0, 'magenta' => 100.0, 'yellow' => 100.0, 'black' => 0.0]);
    expect(Colors::colorComponents('red', 'oklch'))->toBe(['lightness' => 62.8, 'chroma' => 0.2577, 'hue' => 29.23]);
    expect(Colors::color('rgba(255,0,0,0.5)', 'hexa'))->toBe('#ff000080');
    expect(Colors::color('hsla(0,100%,50%,0.5)', 'rgba'))->toBe('rgba(255,0,0,0.5)');
    expect(Colors::color('oklch(62.8% 0.2577 29.23)'))->toBe('#ff0000');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ color_components(value).alpha }}|{{ value|color_components|json_encode|raw }}|{{ forest.color_components(value).red }}')->render(['value' => '#ff000080']))->toBe('0.5|{"red":255,"green":0,"blue":0,"alpha":0.5}|255');
});

it('rejects unsupported colour syntax categories and output formats contextually', function() {
    $twig = Craft::$app->getView()->createTwig();
    foreach (['lab(50% 20 30)', 'oklch(50% 0.2 30 / 0.5)', 'not-a-colour', null, 'rgb(300,0,0)', 'oklch(1..2 0.2 30)'] as $input) {
        expect(fn() => $twig->createTemplate('{{ color(value) }}')->render(['value' => $input]))->toThrow(RuntimeError::class, "Forest color: parameter 'value'");
    }
    expect(fn() => Colors::color('red', 'vendor-object'))->toThrow(InvalidArgumentException::class, 'format');
});

it('applies bounded colour manipulations and corrected fractional hue complement', function() {
    expect(Colors::lighten('#000000', 10))->toBe('#1a1a1a');
    expect(Colors::darken('#ffffff', 10))->toBe('#e6e6e6');
    expect(Colors::saturate('hsl(0,50%,50%)', 10))->toBe('hsl(0,60%,50%)');
    expect(Colors::desaturate('hsl(0,50%,50%)', 10))->toBe('hsl(0,40%,50%)');
    expect(Colors::brighten('#000000', 10))->toBe('#1a1a1a');
    expect(Colors::grayscale('red'))->toBe('#808080');
    expect(Colors::mix('red', 'blue'))->toBe('#800080');
    expect(Colors::tint('red'))->toBe('#ff8080');
    expect(Colors::shade('red'))->toBe('#800000');
    expect(Colors::complement('blue'))->toBe('#ffff00');
    expect(Colors::complement('hsla(300.5,100%,50%,0.5)'))->toBe('hsla(120.5,100%,50%,0.5)');
    expect(fn() => Colors::lighten('red', 101))->toThrow(InvalidArgumentException::class, 'amount');
    expect(fn() => Colors::mix('red', 'blue', '50'))->toThrow(InvalidArgumentException::class, 'amount');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ "red"|mix("blue") }}|{{ forest.complement("blue") }}|{{ lighten("black") }}')->render())->toBe('#800080|#ffff00|#1a1a1a');
});

it('uses normalized alpha for fades and clamps relative changes', function() {
    expect(Colors::fade('red', 0.5))->toBe('rgba(255,0,0,0.5)');
    expect(Colors::fadeIn('rgba(255,0,0,0.5)', 0.8))->toBe('rgba(255,0,0,1)');
    expect(Colors::fadeOut('rgba(255,0,0,0.5)', 0.8))->toBe('rgba(255,0,0,0)');
    expect(Colors::fadeOut('hsl(0,100%,50%)', 0.2))->toBe('hsla(0,100%,50%,0.8)');
    expect(fn() => Colors::fade('red', 50))->toThrow(InvalidArgumentException::class, 'alpha');
    expect(fn() => Colors::fadeIn('red', -0.1))->toThrow(InvalidArgumentException::class, 'amount');
});

it('uses opaque WCAG luminance and contrast with natural light and dark tests', function() {
    expect(Colors::luminance('black'))->toBe(0.0);
    expect(Colors::luminance('white'))->toBe(1.0);
    expect(Colors::luminance('red'))->toBe(0.2126);
    expect(Colors::contrast('black', 'white'))->toBe(21.0);
    expect(Colors::darkColor('#757575'))->toBeTrue();
    expect(Colors::lightColor('#767676'))->toBeTrue();
    foreach (['rgba(0,0,0,0.999)', '#000000fe'] as $value) {
        expect(fn() => Colors::luminance($value))->toThrow(InvalidArgumentException::class, 'opaque');
        expect(Colors::lightColor($value))->toBeFalse();
        expect(Colors::darkColor($value))->toBeFalse();
    }
    expect(Colors::lightColor(null))->toBeFalse();
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ "white" is light_color ? "light" : "wrong" }}|{{ "black" is dark_color ? "dark" : "wrong" }}|{{ forest.contrast("black", "white") }}')->render())->toBe('light|dark|21');
});

it('updates colour components and flattens transparency against an explicit background', function() {
    expect(Colors::with('#ff0000', ['green' => 255], 'rgb'))->toBe('rgb(255,255,0)');
    expect(Colors::with('#ff0000', ['green' => 'ff'], 'hex'))->toBe('#ffff00');
    expect(Colors::with('hsla(0,100%,50%,0.5)', ['hue' => 180], 'hsla'))->toBe('hsla(180,100%,50%,0.5)');
    expect(Colors::flatten('rgba(255,0,0,0.5)', '#000000'))->toBe('rgb(127,0,0)');
    expect(fn() => Colors::with('#000000', ['red' => 256], 'rgb'))->toThrow(InvalidArgumentException::class);
    expect(fn() => Colors::with('#000000', ['unknown' => 0]))->toThrow(InvalidArgumentException::class);
    expect(fn() => Colors::flatten('#ff0000', 'rgba(0,0,0,0.5)'))->toThrow(InvalidArgumentException::class);
});

it('composites hex alpha against white like rgba, as the colours docs describe', function() {
    expect(Colors::color('#ff000080', 'rgb'))->toBe('rgb(255,127,127)');
    expect(Colors::color('rgba(255,0,0,0.5)', 'rgb'))->toBe('rgb(255,127,127)');
    expect(Colors::color('#ff000080', 'hex'))->toBe('#ff7f7f');
    expect(Colors::colorComponents('#ff000080', 'rgb'))->toBe(['red' => 255, 'green' => 127, 'blue' => 127]);
    // Formats with alpha keep the transparency.
    expect(Colors::color('#ff000080', 'hexa'))->toBe('#ff000080');
    expect(Colors::color('#ff000080', 'rgba'))->toBe('rgba(255,0,0,0.5)');
    expect(Colors::color('#ff000080', 'hsla'))->toBe('hsla(0,100%,50%,0.5)');
    // Adjustments composite first, then return eight-digit hex for an eight-digit hex input.
    expect(Colors::lighten('#ff000080', 10))->toBe('#ffb2b2ff');
    expect(Colors::lighten('rgba(255,0,0,0.5)', 10))->toBe('rgba(255,178,178,1)');
    expect(Colors::lighten('#ff0000', 10))->toBe('#ff3333');
    expect(Colors::lighten('#ff0000ff', 10))->toBe('#ff3333ff');
    expect(Colors::grayscale('#ff000080'))->toBe('#bfbfbfff');
    expect(Colors::tint('#ff000080', 50))->toBe('#ffbfbfff');
    expect(Colors::shade('#ff000080', 50))->toBe('#804040ff');
    expect(Colors::mix('#ff000080', 'blue'))->toBe('#8040bfff');
    expect(Colors::mix('red', '#0000ff80'))->toBe('#bf4080');
});

it('reads OKLCH lightness written as a CSS number from 0 to 1', function() {
    expect(Colors::color('oklch(0.6 0.1 250)'))->toBe(Colors::color('oklch(60% 0.1 250)'));
    expect(Colors::contrast('oklch(0.6 0.1 250)', '#ffffff'))->toBe(Colors::contrast('oklch(60% 0.1 250)', '#ffffff'));
    // A larger bare number is still a percentage.
    expect(Colors::color('oklch(60, 0.2, 300)'))->toBe('#955be3');
});

it('changes red, green and blue in the default rgba format', function() {
    expect(Colors::with('red', ['green' => 255]))->toBe('rgba(255,255,0,1)');
    expect(Colors::with('red', ['green' => 128]))->toBe('rgba(255,128,0,1)');
    expect(Colors::with('red', ['green' => 5]))->toBe('rgba(255,5,0,1)');
    expect(Colors::with('red', ['green' => 0]))->toBe('rgba(255,0,0,1)');
    expect(Colors::with('#336699', ['red' => 200, 'alpha' => 0.5]))->toBe('rgba(200,102,153,0.5)');
    expect(Colors::with('rgba(51,102,153,0.25)', ['blue' => 10]))->toBe('rgba(51,102,10,0.25)');
});

it('keeps exact saturation and lightness when complementing hsl input', function() {
    expect(Colors::complement('hsl(200,50%,50%)'))->toBe('hsl(20,50%,50%)');
    expect(Colors::complement('hsl(10.5,60%,50%)'))->toBe('hsl(190.5,60%,50%)');
    expect(Colors::complement('hsl(120,100%,25%)'))->toBe('hsl(300,100%,25%)');
});
