<?php

// Helpers shared by more than one test file.

function withLanguage(string $language, Closure $callback): mixed
{
    $original = Craft::$app->language;
    Craft::$app->language = $language;
    try {
        return $callback();
    } finally {
        Craft::$app->language = $original;
    }
}

function withTimeZone(string $timeZone, Closure $callback): mixed
{
    $original = Craft::$app->getTimeZone();
    Craft::$app->setTimeZone($timeZone);
    try {
        return $callback();
    } finally {
        Craft::$app->setTimeZone($original);
    }
}

/**
 * A sandbox that applies only to templates named "untrusted…", so the same template can be rendered both ways.
 */
function sourceSandbox(string $template, array $functions = ['get', 'has', 'has_any', 'difference_by'], array $methods = ['get', 'has', 'has_any', 'difference_by']): \Twig\Environment
{
    $twig = new \Twig\Environment(new \Twig\Loader\ArrayLoader(['untrusted' => $template, 'trusted' => $template]));
    $policy = new \Twig\Sandbox\SecurityPolicy(['set'], ['escape', 'get', 'length'], [\verbb\forest\variables\ForestVariable::class => $methods], [], $functions);
    $policy->setStrict(true);
    $sourcePolicy = new class implements \Twig\Sandbox\SourcePolicyInterface {
        public function enableSandbox(\Twig\Source $source): bool { return str_starts_with($source->getName(), 'untrusted'); }
    };
    // Deprecated by Twig, but still supported and must retain its permissions.
    $twig->addExtension(@new \Twig\Extension\SandboxExtension($policy, false, $sourcePolicy));
    $twig->addExtension(new \verbb\forest\web\twig\Extension($twig));
    return $twig;
}
