<?php
use verbb\forest\models\Settings;
use verbb\forest\services\Extensions;
use verbb\forest\web\twig\Extension;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

function projectEnvironment(array $configuration): Environment
{
    $extensions = new Extensions(['settings' => new Settings($configuration)]);
    // Invalid configuration surfaces here rather than on the first render.
    $extensions->getDeclarations('function');
    $environment = new Environment(new ArrayLoader());
    $environment->addExtension(new Extension($environment, $extensions));
    return $environment;
}

function forestOutcome(Environment $environment, string $type, string $name): array
{
    $extensions = $environment->getExtension(Extension::class)->getExtensions();
    foreach ($extensions->getDiagnostics($environment) as $entry) {
        if ($entry['type'] === $type && $entry['name'] === $name) { return $entry; }
    }
    throw new RuntimeException("No outcome for {$type} {$name}.");
}
