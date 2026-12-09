<?php

use Tests\Support\Examples;
use verbb\forest\web\twig\Extension;
use Twig\Markup;

// FD-01: HTML that's already safe stays safe through a transform, and only a short list of operations that build
// their own escaped markup may turn plain text into Markup.

function safetyArguments(string $name): array
{
    $expressions = (require __DIR__ . '/../Fixtures/catalogue-examples.php')[$name];
    $twig = Craft::$app->getView()->createTwig();

    return array_map(static fn($expression) => json_decode($twig->createTemplate('{{ (' . $expression . ')|json_encode|raw }}')->render(), true, 512, JSON_THROW_ON_ERROR), $expressions);
}

function safetyDefinitions(): array
{
    $definitions = [];

    foreach (Examples::definitions() as $definition) {
        if ($definition->type !== 'test' && str_contains($definition->output, 'Markup')) {
            $definitions[$definition->type . ':' . $definition->name] = $definition;
        }
    }

    return $definitions;
}

it('returns Markup from every HTML-preserving filter when its input is Markup', function() {
    $twig = Craft::$app->getView()->createTwig();
    $checked = [];

    foreach (Extension::builtInFilters() as $filter) {
        if ($filter->getPreservesSafety() !== ['html']) {
            continue;
        }

        $name = $filter->getName();
        $definition = safetyDefinitions()['filter:' . $name] ?? null;
        expect($definition, $name . ' declares preserved safety but never returns Markup')->not->toBeNull();

        $arguments = safetyArguments($name);
        $arguments[0] = new Markup((string)$arguments[0], 'UTF-8');
        expect($definition->invoke($twig, $arguments), $name)->toBeInstanceOf(Markup::class);
        $checked[] = $name;
    }

    expect(count($checked))->toBeGreaterThanOrEqual(19);
});

it('turns plain text into Markup only for operations that escape their own output', function() {
    $twig = Craft::$app->getView()->createTwig();
    $alwaysSafe = ['paragraphs', 'obfuscate', 'obfuscate_email', 'phone_link', 'phone_linkify', 'svg_use', 'highlight', 'linkify', 'qr_code'];
    $checked = 0;

    foreach (safetyDefinitions() as $definition) {
        $arguments = safetyArguments($definition->name);

        if ($arguments === [] || !is_string($arguments[0])) {
            continue;
        }

        $result = $definition->invoke($twig, $arguments);

        if (in_array($definition->name, $alwaysSafe, true)) {
            expect($result, $definition->name)->toBeInstanceOf(Markup::class);
        } else {
            expect($result, $definition->name . ' marked plain text as safe HTML')->not->toBeInstanceOf(Markup::class);
        }

        $checked++;
    }

    expect($checked)->toBeGreaterThanOrEqual(25);
});
