<?php

namespace Tests\Support;

use verbb\forest\web\twig\Extension;
use Twig\Environment;

final class Examples
{
    public static function expected(): array
    {
        $expected = json_decode(file_get_contents(__DIR__ . '/../Fixtures/catalogue-expected.json'), true, 512, JSON_THROW_ON_ERROR);
        // The reviewed country label changed in CLDR; both names occur in supported ICU runtimes.
        $name = \Locale::getDisplayRegion('und_TR', 'en');
        if (!in_array($name, ['Turkey', 'Türkiye'], true)) {
            throw new \RuntimeException('Review the ICU country-label fixture: ' . $name);
        }
        $regions = json_decode($expected['phone_regions'], true, 512, JSON_THROW_ON_ERROR);
        $regions['TR']['countryName'] = $name;
        $expected['phone_regions'] = json_encode($regions, JSON_THROW_ON_ERROR);
        return $expected;
    }

    /**
     * Every built-in form, in catalogue order, with what the tests need to know about it.
     */
    public static function definitions(): array
    {
        // collection_macro needs a configured macro to show.
        \verbb\forest\Forest::$plugin->getSettings()->collectionMacros['catalogue_all'] = static fn($collection) => $collection->all();
        $definitions = [];
        foreach (['function' => Extension::builtInFunctions(), 'filter' => Extension::builtInFilters(), 'test' => Extension::builtInTests()] as $type => $descriptors) {
            foreach ($descriptors as $descriptor) { $definitions[] = new Definition($type, $descriptor); }
        }
        return $definitions;
    }

    public static function render(Environment $twig): array
    {
        $arguments = require __DIR__ . '/../Fixtures/catalogue-examples.php';
        $expected = self::expected();
        $rows = [];
        foreach (self::definitions() as $definition) {
            if (isset($rows[$definition->name])) { continue; }
            $inputs = $arguments[$definition->name];
            $template = self::template($definition, $inputs);
            $actual = trim($twig->createTemplate($template)->render(['infinity' => INF, 'notANumber' => NAN]));
            $rows[$definition->name] = [
                'name' => $definition->name, 'family' => $definition->family,
                'output' => $definition->output, 'template' => $template,
                'expected' => $expected[$definition->name] ?? null, 'actual' => $actual,
            ];
        }
        $template = "{% set title = '' %}\n{{ (title ??? missing.heading ??? 'Untitled')|json_encode|raw }}";
        $rows['empty_coalesce'] = ['name' => 'empty_coalesce', 'family' => 'twig', 'output' => 'mixed', 'template' => $template, 'expected' => $expected['empty_coalesce'] ?? null, 'actual' => trim($twig->createTemplate($template)->render())];
        return $rows;
    }
    public static function template($definition, array $inputs): string
    {
        $names = array_map(fn($index) => 'input' . $index, array_keys($inputs));
        $template = '';
        foreach ($inputs as $index => $input) {
            $template .= '{% set ' . $names[$index] . ' = ' . $input . " %}\n";
        }
        $all = implode(', ', $names);
        $first = array_shift($names);
        $rest = implode(', ', $names);
        $expression = match ($definition->type) {
            'function' => $definition->name . '(' . $all . ')',
            'filter' => '(' . $first . ')|' . $definition->name . '(' . $rest . ')',
            'test' => '(' . $first . ') is ' . $definition->name,
        };
        return $template . '{{ (' . $expression . ')|json_encode|raw }}';
    }

}

final class Definition
{
    public readonly string $name;
    public readonly string $family;
    public readonly string $output;
    public readonly array $parameters;

    public function __construct(public readonly string $type, public readonly object $descriptor)
    {
        $this->name = $descriptor->getName();
        [$class] = $descriptor->getCallable();
        $this->family = strtolower(substr(strrchr($class, '\\'), 1));
        $reflection = new \ReflectionMethod(...$descriptor->getCallable());
        $this->output = (string)$reflection->getReturnType();
        $parameters = array_slice($reflection->getParameters(), ($descriptor->needsEnvironment() ? 1 : 0) + ($descriptor->needsIsSandboxed() ? 1 : 0));
        $this->parameters = array_map(static fn($parameter) => ['name' => $parameter->getName(), 'variadic' => $parameter->isVariadic()], $parameters);
    }

    public function canQualify(): bool
    {
        return $this->type === 'function';
    }

    public function invoke(Environment $environment, array $values): mixed
    {
        $injected = [];
        if ($this->descriptor->needsEnvironment()) { $injected[] = $environment; }
        if ($this->descriptor->needsIsSandboxed()) { $injected[] = false; }
        return $this->descriptor->getCallable()(...$injected, ...$values);
    }
}
