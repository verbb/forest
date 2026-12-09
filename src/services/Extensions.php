<?php
namespace verbb\forest\services;

use verbb\forest\Forest;
use verbb\forest\enums\ExtensionOwner;
use verbb\forest\enums\RegistrationStatus;
use verbb\forest\errors\ExtensionCollisionException;
use verbb\forest\errors\InvalidExtensionException;
use verbb\forest\models\Settings;
use verbb\forest\web\twig\Extension;

use Craft;
use craft\base\Component;

use Closure;
use LogicException;
use ReflectionFunction;
use WeakMap;

use Twig\Environment;
use Twig\ExpressionParser\InfixExpressionParserInterface;
use Twig\Extension\ExtensionInterface;
use Twig\Extension\GlobalsInterface;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

/**
 * Works out who owns each Forest name in a Twig environment. Another extension always keeps a name
 * it declares, so Forest only registers what's left, and the outcome is readable for diagnostics.
 */
class Extensions extends Component
{
    // Properties
    // =========================================================================

    public ?Settings $settings = null;

    private WeakMap $_outcomes;
    private WeakMap $_peers;
    private WeakMap $_peerWildcards;
    private WeakMap $_peerGlobals;
    private WeakMap $_resolving;
    private ?array $_declarations = null;
    private array $_logged = [];


    // Public Methods
    // =========================================================================

    public function init(): void
    {
        parent::init();

        $this->_outcomes = new WeakMap();
        $this->_peers = new WeakMap();
        $this->_peerWildcards = new WeakMap();
        $this->_peerGlobals = new WeakMap();
        $this->_resolving = new WeakMap();
    }

    public function getSettings(): Settings
    {
        return $this->settings ?? Forest::$plugin->getSettings();
    }

    /**
     * Every function, filter and test Forest declares, built in or from the project, including names
     * another extension owns: `forest.name()` can still reach those.
     */
    public function getDeclarations(string $type): array
    {
        if ($this->_declarations === null) {
            $settings = $this->getSettings();

            if (!$settings->validate()) {
                throw new InvalidExtensionException(implode(' ', $settings->getErrorSummary(true)));
            }

            if ($this->settings === null) {
                $this->_warnUnknownKeys($settings);
            }

            $this->_declarations = [
                'function' => $this->_declare(Extension::builtInFunctions(), $settings->functions, TwigFunction::class),
                'filter' => $this->_declare(Extension::builtInFilters(), $settings->filters, TwigFilter::class),
                'test' => $this->_declare(Extension::builtInTests(), $settings->tests, TwigTest::class),
            ];
        }

        return $this->_declarations[$type];
    }

    public function getQualifiedFunction(string $name): ?TwigFunction
    {
        $function = $this->getDeclarations('function')[$name] ?? null;

        return $function && !$function->needsContext() ? $function : null;
    }

    public function getActiveDeclarations(Environment $environment, string $type): array
    {
        $this->_resolve($environment);
        $outcomes = $this->_outcomes[$environment];

        return array_values(array_filter($this->getDeclarations($type), function($descriptor) use ($outcomes, $type) {
            return $outcomes[$type . ':' . $descriptor->getName()]['status'] === RegistrationStatus::Active->value;
        }));
    }

    public function isOperatorActive(Environment $environment): bool
    {
        $this->_resolve($environment);

        return $this->_outcomes[$environment]['operator:???']['status'] === RegistrationStatus::Active->value;
    }

    public function getActiveGlobals(Environment $environment): array
    {
        $this->_resolve($environment);
        $this->_resolveGlobals($environment);
        $outcomes = $this->_outcomes[$environment];

        return array_filter($this->getSettings()->globals, function($name) use ($outcomes) {
            return $outcomes['global:' . $name]['status'] === RegistrationStatus::Active->value;
        }, ARRAY_FILTER_USE_KEY);
    }

    public function isForestGlobalAvailable(Environment $environment): bool
    {
        $this->_resolveGlobals($environment);

        return !isset($this->_peerGlobals[$environment]['forest']);
    }

    /**
     * Records registrations made directly on the environment, which no extension list shows.
     */
    public function verify(Environment $environment, bool $operatorOwned = true): void
    {
        $this->_resolve($environment);

        foreach (['function' => 'getFunctions', 'filter' => 'getFilters', 'test' => 'getTests'] as $type => $getter) {
            $effective = $environment->$getter();

            foreach ($this->getActiveDeclarations($environment, $type) as $descriptor) {
                if (($effective[$descriptor->getName()] ?? null) !== $descriptor) {
                    $this->_collide($environment, $type, $descriptor->getName(), ExtensionOwner::Unknown->value, 'direct Twig registration');
                }
            }
        }

        if (!$operatorOwned) {
            $this->_collide($environment, 'operator', '???', ExtensionOwner::Unknown->value, 'direct Twig expression registration');
        }

        $effective = $environment->getGlobals();

        foreach ($this->getActiveGlobals($environment) as $name => $value) {
            if (!array_key_exists($name, $effective) || $effective[$name] !== $value) {
                $this->_collide($environment, 'global', $name, ExtensionOwner::Unknown->value, 'direct Twig global');
            }
        }

        $this->_enforce($environment);
    }

    /**
     * Every Forest name and its outcome, followed by the names native to this environment.
     */
    public function getDiagnostics(Environment $environment): array
    {
        // Diagnostics exist to list clashes, so they never stop at the first one, whatever the policy.
        $this->_resolve($environment, false);
        $this->_resolveGlobals($environment, false);
        $outcomes = $this->_outcomes[$environment];
        $entries = array_values($outcomes);

        // Giving up this name isn't a clash to log or enforce, but it should still be visible.
        if (isset($this->_peerGlobals[$environment]['forest'])) {
            [$owner, $provider] = $this->_peerGlobals[$environment]['forest'];
            $entries[] = ['name' => 'forest', 'type' => 'global', 'owner' => $owner, 'provider' => $provider, 'status' => RegistrationStatus::SkippedCollision->value, 'qualified' => false];
        }

        foreach ($this->_peers[$environment] as $type => $declarations) {
            foreach ($declarations as $name => [$owner, $provider]) {
                if (!isset($outcomes[$type . ':' . $name])) {
                    $entries[] = ['name' => $name, 'type' => $type, 'owner' => $owner, 'provider' => $provider, 'status' => RegistrationStatus::Native->value, 'qualified' => false];
                }
            }
        }

        return $entries;
    }


    // Private Methods
    // =========================================================================

    private function _declare(array $builtIn, array $project, string $class): array
    {
        $declarations = [];

        foreach ($builtIn as $descriptor) {
            $declarations[$descriptor->getName()] = $descriptor;
        }

        foreach ($project as $name => $entry) {
            if (isset($declarations[$name])) {
                throw new InvalidExtensionException("Duplicate Forest name '{$name}': project names must not reuse Forest's own names.");
            }

            $isDefinition = is_array($entry) && isset($entry['callable']);
            $declarations[$name] = new $class($name, $this->_copyArguments($isDefinition ? $entry['callable'] : $entry), $isDefinition ? ($entry['options'] ?? []) : []);
        }

        return $declarations;
    }

    /**
     * A compiled template can't pass an expression to a reference parameter. Passing copies gives
     * these callables a local variable to change, without changing the template's own value.
     */
    private function _copyArguments(mixed $callable): mixed
    {
        foreach ((new ReflectionFunction(Closure::fromCallable($callable)))->getParameters() as $parameter) {
            if ($parameter->isPassedByReference()) {
                return static fn(mixed ...$arguments) => $callable(...$arguments);
            }
        }

        return $callable;
    }

    /**
     * Reads peers' individual declarations rather than the environment's merged lists, because the
     * merged lists aren't complete until every extension, Forest included, has answered.
     */
    private function _resolve(Environment $environment, bool $enforce = true): void
    {
        if (isset($this->_outcomes[$environment])) {
            // A long-running process can ask again after a refusal, and it must get the same answer.
            if ($enforce && $this->getSettings()->collisionPolicy === 'error' && !isset($this->_resolving[$environment])) {
                $this->_enforce($environment);
            }

            return;
        }

        if (isset($this->_resolving[$environment])) {
            throw new LogicException('Forest detected recursive Twig metadata. Extension getters must not initialise the environment.');
        }

        $this->_resolving[$environment] = true;

        try {
            $this->_peers[$environment] = $this->_inspectPeers($environment);
            // Few peers declare dynamic names, so collect them once rather than scanning every name per lookup.
            $this->_peerWildcards[$environment] = array_map(static fn(array $declarations) => array_filter($declarations, static fn($pattern) => str_contains((string)$pattern, '*'), ARRAY_FILTER_USE_KEY), $this->_peers[$environment]);
            $settings = $this->getSettings();
            $project = ['function' => $settings->functions, 'filter' => $settings->filters, 'test' => $settings->tests];
            $outcomes = [];

            foreach ($project as $type => $entries) {
                foreach ($this->getDeclarations($type) as $name => $descriptor) {
                    $owner = isset($entries[$name]) ? ExtensionOwner::Project : ExtensionOwner::Forest;
                    $outcomes[$type . ':' . $name] = ['name' => $name, 'type' => $type, 'owner' => $owner->value, 'status' => RegistrationStatus::Active->value, 'qualified' => $type === 'function' && !$descriptor->needsContext()];
                }
            }

            $outcomes['operator:???'] = ['name' => '???', 'type' => 'operator', 'owner' => ExtensionOwner::Forest->value, 'status' => RegistrationStatus::Active->value, 'qualified' => false];

            foreach ($settings->globals as $name => $value) {
                $outcomes['global:' . $name] = ['name' => $name, 'type' => 'global', 'owner' => ExtensionOwner::Project->value, 'status' => RegistrationStatus::Active->value, 'qualified' => false];
            }

            $this->_outcomes[$environment] = $outcomes;

            foreach (array_keys($outcomes) as $key) {
                [$type, $name] = explode(':', $key, 2);

                if ($type !== 'global') {
                    $this->_resolveName($environment, $type, $name);
                }
            }

            if ($enforce) {
                $this->_enforce($environment);
            }
        } finally {
            unset($this->_resolving[$environment]);
        }
    }

    private function _resolveName(Environment $environment, string $type, string $name): void
    {
        $peer = $this->_findPeer($this->_peers[$environment][$type] ?? [], $this->_peerWildcards[$environment][$type] ?? [], $name);

        if ($peer) {
            $this->_collide($environment, $type, $name, $peer[0], $peer[1]);

            return;
        }

        foreach ($this->getSettings()->reservedNames[$type] ?? [] as $pattern) {
            if ($this->_matches($pattern, $name)) {
                $this->_collide($environment, $type, $name, ExtensionOwner::Reserved->value, $pattern, RegistrationStatus::ReservedExternal);

                return;
            }
        }
    }

    /**
     * Peer globals are read separately from their functions and filters: a peer's getGlobals() can touch
     * the environment or query the database (Craft's Global Sets do). Forest needs them to give up the
     * `forest` global to anything else that declares it, and to find clashes with project globals.
     */
    private function _resolveGlobals(Environment $environment, bool $enforce = true): void
    {
        if (isset($this->_peerGlobals[$environment])) {
            return;
        }

        $this->_resolve($environment, $enforce);

        // A peer's getGlobals() reading the environment's globals lands back here.
        $this->_peerGlobals[$environment] = [];
        $globals = [];

        foreach ($this->_peerExtensions($environment) as $extension) {
            if ($extension instanceof GlobalsInterface) {
                foreach ($extension->getGlobals() as $name => $value) {
                    $globals[$name] = [$this->_ownerOf($extension), $extension::class];
                }
            }
        }

        $this->_peerGlobals[$environment] = $globals;

        foreach (array_keys($this->getSettings()->globals) as $name) {
            if (isset($globals[$name])) {
                $this->_collide($environment, 'global', $name, $globals[$name][0], $globals[$name][1]);

                continue;
            }

            foreach ($this->getSettings()->reservedNames['global'] ?? [] as $pattern) {
                if ($this->_matches($pattern, $name)) {
                    $this->_collide($environment, 'global', $name, ExtensionOwner::Reserved->value, $pattern, RegistrationStatus::ReservedExternal);

                    break;
                }
            }
        }

        if ($enforce) {
            $this->_enforce($environment);
        }
    }

    private function _inspectPeers(Environment $environment): array
    {
        $peers = ['function' => [], 'filter' => [], 'test' => [], 'operator' => []];

        foreach ($this->_peerExtensions($environment) as $extension) {
            $declaration = [$this->_ownerOf($extension), $extension::class];

            foreach (['function' => 'getFunctions', 'filter' => 'getFilters', 'test' => 'getTests'] as $type => $getter) {
                foreach ($extension->$getter() as $descriptor) {
                    $peers[$type][$descriptor->getName()] = $declaration;
                }
            }

            // Only the operator Forest supplies needs checking.
            foreach ((method_exists($extension, 'getExpressionParsers') ? $extension->getExpressionParsers() : []) as $parser) {
                if ($parser instanceof InfixExpressionParserInterface && in_array('???', [$parser->getName(), ...$parser->getAliases()], true)) {
                    $peers['operator']['???'] = $declaration;
                }
            }

            foreach (($extension->getOperators()[1] ?? []) as $name => $operator) {
                if ($name === '???' || in_array('???', $operator['aliases'] ?? [], true)) {
                    $peers['operator']['???'] = $declaration;
                }
            }
        }

        return $peers;
    }

    private function _peerExtensions(Environment $environment): array
    {
        return array_filter($environment->getExtensions(), static fn(ExtensionInterface $extension) => !$extension instanceof Extension);
    }

    private function _ownerOf(ExtensionInterface $extension): string
    {
        $class = $extension::class;

        return match (true) {
            str_contains($class, '@anonymous') => ExtensionOwner::Peer->value,
            str_starts_with($class, 'Twig\\Extra\\') => ExtensionOwner::TwigExtra->value,
            str_starts_with($class, 'Twig\\Extension\\') => ExtensionOwner::Twig->value,
            str_starts_with($class, 'craft\\web\\twig\\') => ExtensionOwner::Craft->value,
            default => ExtensionOwner::Peer->value,
        };
    }

    private function _findPeer(array $declarations, array $wildcards, string $name): ?array
    {
        if (isset($declarations[$name])) {
            return $declarations[$name];
        }

        // Twig allows dynamic names such as `peer_*`.
        foreach ($wildcards as $pattern => $declaration) {
            if ($this->_matches((string)$pattern, $name)) {
                return $declaration;
            }
        }

        return null;
    }

    private function _matches(string $pattern, string $name): bool
    {
        return preg_match('/^' . str_replace('\\*', '.*', preg_quote($pattern, '/')) . '$/D', $name) === 1;
    }

    private function _collide(Environment $environment, string $type, string $name, string $owner, ?string $provider, RegistrationStatus $status = RegistrationStatus::SkippedCollision): void
    {
        $key = $type . ':' . $name;

        $this->_outcomes[$environment][$key] = [...$this->_outcomes[$environment][$key], 'owner' => $owner, 'provider' => $provider, 'status' => $status->value];
    }

    private function _enforce(Environment $environment): void
    {
        foreach ($this->_outcomes[$environment] as $key => $entry) {
            // A reserved name is the site asking Forest to stand aside, so it never counts as a clash.
            if ($entry['status'] === RegistrationStatus::Active->value || $entry['status'] === RegistrationStatus::ReservedExternal->value) {
                continue;
            }

            $message = "Forest skipped {$entry['type']} '{$entry['name']}' because it belongs to {$entry['owner']}" . (isset($entry['provider']) ? " ({$entry['provider']})" : '') . '. Run `craft forest/extensions` to review' . ($entry['qualified'] ? ", or use forest.{$entry['name']}()." : '.');

            if ($this->getSettings()->collisionPolicy === 'error') {
                throw new ExtensionCollisionException($message);
            }

            if (!isset($this->_logged[$key])) {
                // Having both plugins installed is normal, so this is information rather than a warning.
                Forest::info($message);

                $this->_logged[$key] = true;
            }
        }
    }

    /**
     * Craft drops keys in `config/forest.php` that aren't settings, so a misspelt key would otherwise do nothing
     * without a trace.
     */
    private function _warnUnknownKeys(Settings $settings): void
    {
        $unknown = array_diff(array_map('strval', array_keys(Craft::$app->getConfig()->getConfigFromFile('forest'))), $settings->attributes());

        if ($unknown) {
            Forest::warning('Forest ignored unknown keys in config/forest.php: ' . implode(', ', $unknown) . '.');
        }
    }
}
