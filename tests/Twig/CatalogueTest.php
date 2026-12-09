<?php

use Tests\Support\Examples;

it('executes every published catalogue example through all declared Twig forms', function() {
    $twig = Craft::$app->getView()->createTwig();
    $context = ['infinity' => INF, 'notANumber' => NAN];
    $examples = require __DIR__ . '/../Fixtures/catalogue-examples.php';
    $seen = [];
    foreach (Examples::definitions() as $definition) {
        expect($examples)->toHaveKey($definition->name);
        $seen[$definition->name] = true;
        $arguments = $examples[$definition->name];
        $all = implode(', ', $arguments);
        $input = array_shift($arguments);
        $rest = implode(', ', $arguments);
        $expression = match ($definition->type) {
            'function' => "{$definition->name}({$all})",
            'filter' => "({$input})|{$definition->name}({$rest})",
            'test' => "({$input}) is {$definition->name}",
        };
        $values = match ($definition->name) {
            'infinite' => [INF],
            'nan' => [NAN],
            default => json_decode($twig->createTemplate('{{ [' . $all . ']|json_encode|raw }}')->render($context), true, 512, JSON_THROW_ON_ERROR),
        };
        $expected = json_encode($definition->invoke($twig, $values), JSON_THROW_ON_ERROR);
        expect($twig->createTemplate('{{ (' . $expression . ')|json_encode|raw }}')->render($context))->toBe($expected);
        if ($definition->canQualify()) {
            expect($twig->createTemplate('{{ forest.' . $definition->name . '(' . $all . ')|json_encode|raw }}')->render($context))->toBe($expected);
            expect($twig->createTemplate('{{ craft.forest.' . $definition->name . '(' . $all . ')|json_encode|raw }}')->render($context))->toBe($expected);
        }
    }
    expect(array_keys($seen))->toEqualCanonicalizing(array_keys($examples));
});
