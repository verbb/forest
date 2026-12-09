<?php

use verbb\forest\helpers\Predicates as Predicates;

it('checks syntactic identifiers without coercion or network lookups', function(string $name, array $valid, array $invalid) {
    $twig = Craft::$app->getView()->createTwig();
    foreach ($valid as $value) {
        expect(Predicates::$name($value))->toBeTrue();
        expect($twig->createTemplate('{{ value is ' . $name . ' ? "yes" : "no" }}')->render(compact('value')))->toBe('yes');
    }
    foreach ([...$invalid, null, 12, true, [], new stdClass()] as $value) {
        expect(Predicates::$name($value))->toBeFalse();
    }
    expect(\verbb\forest\Forest::$plugin->getExtensions()->getDeclarations('function'))->not->toHaveKey($name);
})->with([
    'email' => ['email', ['hello@example.com'], ['bad@', 'a b@example.com']],
    'url' => ['url', ['https://example.com/path', 'https://münich.example/'], ['/relative', 'ftp://example.com', 'https://', 'https://example.com/a b']],
    'uri' => ['uri', ['', '../relative?x=1', 'mailto:a@example.com'], ['http://[bad', 'a b', '/a%XX', "a\nb", 'a\\b']],
    'json' => ['json', ['null', '123', 'false', '"hello"', '{}', '[]'], ['', '{bad', "\xFF"]],
    'uuid' => ['uuid', ['550e8400-e29b-41d4-a716-446655440000', '00000000-0000-0000-0000-000000000000'], ['550e8400e29b41d4a716446655440000', 'g50e8400-e29b-41d4-a716-446655440000']],
    'ulid' => ['ulid', ['01ARZ3NDEKTSV4RRFFQ69G5FAV'], ['81ARZ3NDEKTSV4RRFFQ69G5FAV', '01arz3ndektsv4rrffq69g5fav', '01IRZ3NDEKTSV4RRFFQ69G5FAV']],
    'utf8' => ['utf8', ['', 'é👨‍👩‍👧‍👦'], ["\xFF", "\xC0\xAF"]],
    'hexadecimal' => ['hexadecimal', ['0', 'abcdef012345', 'ABCDEF'], ['', '0xff', 'gg']],
    'base32' => ['base32', ['', 'MY======', 'MZXQ====', 'MZXW6===', 'MZXW6YQ=', 'MZXW6YTB'], ['MZ======', 'MZXR====', 'MZXW7===', 'MZXW6YR=', 'my======', 'MY', 'MY======\n']],
    'base64' => ['base64', ['', 'Zg==', 'Zm8=', 'Zm9v', '/w=='], ['Zh==', 'Zg', 'Zg==\n', '_w==']],
    'ip' => ['ip', ['127.0.0.1', '::1'], ['999.0.0.1', 'example.com']],
    'ipv4' => ['ipv4', ['192.0.2.1'], ['::1', '192.0.2.999']],
    'ipv6' => ['ipv6', ['2001:db8::1'], ['192.0.2.1', '2001:bad::zz']],
    'domain' => ['domain', ['example.com', 'münich.example', 'example.com.'], ['localhost', '_service.example', '-a.example', 'a..example']],
    'hostname' => ['hostname', ['localhost', 'example.com', 'münich.example'], ['_host', '-host', 'a..b', str_repeat('a', 64) . '.com']],
]);

it('leaves list and map checks to the native sequence and mapping tests', function() {
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ [] is sequence ? "sequence" }}|{{ {x: 1} is mapping ? "mapping" }}')->render())->toBe('sequence|mapping');
    expect(array_keys($twig->getTests()))->not->toContain('list', 'map');
});

it('detects meaningful visible HTML or media without interpreting it as sanitized content', function() {
    foreach (['', '  ', '<!-- comment -->', '<script>text</script><style>text</style>', '<p>&nbsp;</p>', '<broken'] as $value) {
        expect(Predicates::meaningfulHtml($value))->toBeFalse();
    }
    foreach (['<p>Text</p>', '<img src="x">', '<svg><path d="M0 0"/></svg>', '<video></video>', '<audio></audio>', '<iframe></iframe>', '<input>', '<select></select>', '<textarea></textarea>', '<button></button>', new \Twig\Markup('<b>Text</b>', 'UTF-8')] as $value) {
        expect(Predicates::meaningfulHtml($value))->toBeTrue();
    }
    expect(Predicates::meaningfulHtml(null))->toBeFalse();
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ "<img>" is meaningful_html ? "yes" }}')->render())->toBe('yes');
});

it('checks pattern compilation without leaking warnings and keeps numeric predicates type-strict', function() {
    $warnings = [];
    set_error_handler(function($severity, $message) use (&$warnings) { $warnings[] = $message; return true; });
    try {
        expect(Predicates::regex('/[a-z]+/u'))->toBeTrue();
        expect(Predicates::regex('/(?R)/'))->toBeTrue();
        expect(Predicates::regex('/[/'))->toBeFalse();
        expect(Predicates::regex(''))->toBeFalse();
        trigger_error('handler restored', E_USER_WARNING);
    } finally {
        restore_error_handler();
    }
    expect($warnings)->toBe(['handler restored']);
    expect(Predicates::finite(0))->toBeTrue();
    expect(Predicates::finite(1.5))->toBeTrue();
    expect(Predicates::finite(INF))->toBeFalse();
    expect(Predicates::infinite(-INF))->toBeTrue();
    expect(Predicates::nan(NAN))->toBeTrue();
    foreach (['1', null, true] as $value) {
        expect(Predicates::finite($value))->toBeFalse();
        expect(Predicates::infinite($value))->toBeFalse();
        expect(Predicates::nan($value))->toBeFalse();
    }
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ value is nan ? "nan" }}|{{ 2 is finite ? "finite" }}|{{ "/x/" is regex ? "regex" }}')->render(['value' => NAN]))->toBe('nan|finite|regex');
});

it('checks whether a URL goes to a host other than the sites or a given base', function() {
    expect(Predicates::externalUrl('https://craftcms.com'))->toBeTrue();
    expect(Predicates::externalUrl('//cdn.example.net/app.js'))->toBeTrue();
    expect(Predicates::externalUrl('/about'))->toBeFalse();
    expect(Predicates::externalUrl('mailto:a@b.io'))->toBeFalse();
    expect(Predicates::externalUrl('tel:+61400000000'))->toBeFalse();
    expect(Predicates::externalUrl(null))->toBeFalse();
    expect(Predicates::externalUrl(['https://craftcms.com']))->toBeFalse();
    $site = Craft::$app->getSites()->getPrimarySite()->getBaseUrl();
    expect(Predicates::externalUrl(rtrim($site, '/') . '/about'))->toBeFalse();
    expect(Predicates::externalUrl('https://Example.com./x', 'https://example.com'))->toBeFalse();
    expect(Predicates::externalUrl('http://example.com:8080/x', 'https://example.com'))->toBeFalse();
    expect(Predicates::externalUrl('https://shop.example.com', 'https://example.com'))->toBeTrue();
    expect(Predicates::externalUrl('//example.com/x', '//example.com'))->toBeFalse();
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate("{{ 'https://a.com' is external_url ? 'ext' : 'int' }} {{ 'https://a.com' is external_url('https://a.com') ? 'ext' : 'int' }} {{ '/x' is not external_url ? 'int' : 'ext' }}")->render())->toBe('ext int int');
    expect(fn() => Predicates::externalUrl('https://a.com', '/relative'))->toThrow(InvalidArgumentException::class, 'base');
    expect(fn() => Predicates::externalUrl('https://a.com', 5))->toThrow(InvalidArgumentException::class, 'base');
});
