<?php
namespace verbb\forest\variables;

use verbb\forest\Forest;
use verbb\forest\web\twig\Extension;

use Craft;

use Closure;
use ReflectionFunction;
use ReflectionParameter;
use WeakReference;

use Twig\Environment;
use Twig\Error\RuntimeError;
use Twig\Extension\SandboxExtension;
use Twig\Source;
use Twig\Template;
use Twig\TwigFunction;

class ForestVariable
{
    // Properties
    // =========================================================================

    private ?WeakReference $_environment = null;


    // Public Methods
    // =========================================================================

    public function __construct(?Environment $environment = null)
    {
        if ($environment) {
            $this->_environment = WeakReference::create($environment);
        }
    }

    public function __call(string $name, array $arguments): mixed
    {
        $environment = $this->_environment ? $this->_environment->get() : Craft::$app->getView()->getTwig();

        if (!$environment || !$environment->hasExtension(Extension::class)) {
            throw new RuntimeError('The Forest Twig environment is unavailable.');
        }

        // This finds names another extension owns too, which is the point of the qualified form.
        $function = $environment->getExtension(Extension::class)->getExtensions()->getQualifiedFunction($name);

        if (!$function) {
            throw new RuntimeError("Forest has no qualified function '{$name}'. Context-aware functions must use their unqualified Twig form.");
        }

        $sandbox = $environment->hasExtension(SandboxExtension::class) ? $environment->getExtension(SandboxExtension::class) : null;
        $source = $sandbox && !$sandbox->isSandboxedGlobally() ? $this->_callingSource() : null;
        $sandbox?->checkSecurity([], [], [$name], [], $source);

        $injected = [];

        if ($function->needsEnvironment()) {
            $injected[] = $environment;
        }

        if ($function->needsIsSandboxed()) {
            $injected[] = $sandbox?->isSandboxed($source) ?? false;
        }

        return $function->getCallable()(...$injected, ...$this->_bind($function, count($injected), $arguments));
    }

    public function getPlugin(): Forest
    {
        return Forest::$plugin;
    }


    // Private Methods
    // =========================================================================

    /**
     * A method call on this object doesn't carry the calling template's source the way a compiled
     * function call does. A sandbox that's only on for some sources needs it, so take it from the
     * nearest template on the stack. Macros and arrow functions run on their own template object.
     */
    private function _callingSource(): ?Source
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT, 12) as $frame) {
            if (($frame['object'] ?? null) instanceof Template) {
                return $frame['object']->getSourceContext();
            }
        }

        return null;
    }

    /**
     * Twig binds named arguments when it compiles a call, but a method call on this object arrives
     * unbound. Reflection only runs for calls that need it, so ordinary positional calls stay direct.
     */
    private function _bind(TwigFunction $function, int $injected, array $arguments): array
    {
        if (array_is_list($arguments) && !$function->isVariadic()) {
            return $arguments;
        }

        $parameters = array_slice((new ReflectionFunction(Closure::fromCallable($function->getCallable())))->getParameters(), $injected);
        $byName = [];

        foreach ($parameters as $parameter) {
            if (!$parameter->isVariadic()) {
                $byName[$this->_normalize($parameter->getName())] = $parameter->getName();
            }
        }

        $last = end($parameters);
        $collectsArray = $function->isVariadic() && $last && !$last->isVariadic() && $this->_defaultsToEmptyArray($last);

        if ($collectsArray) {
            unset($byName[$this->_normalize($last->getName())]);
        }

        $positional = [];
        $named = [];
        $extra = [];

        foreach ($arguments as $key => $value) {
            if (is_int($key)) {
                $positional[] = $value;
            } elseif (isset($byName[$this->_normalize($key)])) {
                $named[$byName[$this->_normalize($key)]] = $value;
            } elseif ($function->isVariadic()) {
                $extra[$key] = $value;
            } else {
                $hint = $last && $last->isVariadic() ? ' Named variadic arguments require is_variadic.' : '';

                throw new RuntimeError("Forest {$function->getName()}: unknown parameter '{$key}'.{$hint}");
            }
        }

        if ($collectsArray) {
            $count = count($parameters) - 1;

            return [...array_slice($positional, 0, $count), ...$named, $last->getName() => [...array_slice($positional, $count), ...$extra]];
        }

        return [...$positional, ...$named, ...$extra];
    }

    private function _normalize(string $name): string
    {
        return strtolower(str_replace('_', '', $name));
    }

    private function _defaultsToEmptyArray(ReflectionParameter $parameter): bool
    {
        return $parameter->isDefaultValueAvailable() && $parameter->getDefaultValue() === [];
    }
}
