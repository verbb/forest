<?php
namespace verbb\forest\models;

use verbb\forest\errors\InvalidArgumentException;
use verbb\forest\helpers\Dates;
use verbb\forest\variables\ForestVariable;

use craft\base\Model;

use Closure;

class Settings extends Model
{
    // Properties
    // =========================================================================

    public array $functions = [];
    public array $filters = [];
    public array $tests = [];
    public array $globals = [];
    public array $collectionMacros = [];
    // `warn` is accepted as an older name for `skip`.
    public string $collisionPolicy = 'skip';
    public array $reservedNames = [];
    // Default options for business_add, business_diff and business_is_day. Options passed to a call replace these.
    public array $businessDays = [];


    // Public Methods
    // =========================================================================

    public function fields(): array
    {
        // Code-defined configuration may contain callables and request-specific values.
        return [];
    }

    public function validateCallables(string $attribute): void
    {
        $reserved = array_map('strtolower', [...get_class_methods(ForestVariable::class), 'plugin']);
        $allowed = match ($attribute) {
            'tests' => ['is_variadic'],
            'filters' => ['needs_environment', 'needs_context', 'is_variadic', 'is_safe', 'pre_escape'],
            default => ['needs_environment', 'needs_context', 'is_variadic', 'is_safe'],
        };

        foreach ($this->$attribute as $name => $entry) {
            if (is_int($name)) {
                $this->addError($attribute, "Forest {$attribute} must be keyed by name; entry {$name} has no name.");

                continue;
            }

            if (!$this->_isIdentifier($name) || ($attribute === 'functions' && in_array(strtolower($name), $reserved, true))) {
                $this->addError($attribute, "Forest {$attribute} contains an invalid or reserved name: {$name}.");

                continue;
            }

            $shorthand = is_callable($entry);
            $callable = $shorthand ? $entry : ($entry['callable'] ?? null);
            $options = !$shorthand && is_array($entry) && array_key_exists('options', $entry) ? $entry['options'] : [];

            if (!is_callable($callable) || (!$shorthand && (!is_array($entry) || array_diff(array_keys($entry), ['callable', 'options']))) || !is_array($options)) {
                $this->addError($attribute, "Forest {$attribute}.{$name} must be a callable or a callable/options definition.");

                continue;
            }

            foreach ($options as $option => $value) {
                if (!in_array($option, $allowed, true) || !$this->_isValidOption($option, $value)) {
                    $this->addError($attribute, "Forest {$attribute}.{$name} has an unsupported option or value: {$option}.");
                }
            }
        }
    }

    public function validateGlobals(string $attribute): void
    {
        foreach ($this->globals as $name => $value) {
            if ($name === 'forest') {
                $this->addError($attribute, 'Forest globals can\'t define forest, which Forest provides.');
            } elseif (!$this->_isIdentifier($name)) {
                $this->addError($attribute, "Forest globals contains an invalid name: {$name}.");
            }
        }
    }

    public function validateCollectionMacros(string $attribute): void
    {
        foreach ($this->collectionMacros as $name => $macro) {
            if (!is_string($name)) {
                $this->addError($attribute, "Forest collectionMacros must be keyed by name; entry {$name} has no name.");
            } elseif (!$macro instanceof Closure) {
                $this->addError($attribute, "Forest collectionMacros.{$name} must be a Closure.");
            }
        }
    }

    public function validateBusinessDays(string $attribute): void
    {
        try {
            Dates::checkBusinessOptions($this->businessDays);
        } catch (InvalidArgumentException $exception) {
            $this->addError($attribute, 'Forest businessDays: ' . $exception->getMessage());
        }
    }

    public function validateReservedNames(string $attribute): void
    {
        foreach ($this->reservedNames as $type => $patterns) {
            if (!in_array($type, ['function', 'filter', 'test', 'global', 'operator'], true) || !is_array($patterns)) {
                $this->addError($attribute, "Forest reservedNames.{$type} isn't supported; use function, filter, test, global or operator lists.");

                continue;
            }

            foreach ($patterns as $pattern) {
                $shown = is_string($pattern) ? $pattern : get_debug_type($pattern);

                if (!is_string($pattern) || ($type === 'operator' ? $pattern !== '???' : !preg_match('/^[A-Za-z_*][A-Za-z0-9_*]*$/D', $pattern))) {
                    $this->addError($attribute, "Forest reservedNames.{$type} contains an invalid name or wildcard: {$shown}.");
                } elseif ($type === 'global' && preg_match('/^' . str_replace('\\*', '.*', preg_quote($pattern, '/')) . '$/D', 'forest')) {
                    // Forest always provides its own global, so reserving it would have no effect.
                    $this->addError($attribute, "Forest reservedNames.global can't reserve forest: {$pattern}.");
                }
            }
        }
    }


    // Protected Methods
    // =========================================================================

    protected function defineRules(): array
    {
        $rules = parent::defineRules();

        $rules[] = [['functions', 'filters', 'tests'], 'validateCallables'];
        $rules[] = [['globals'], 'validateGlobals'];
        $rules[] = [['collectionMacros'], 'validateCollectionMacros'];
        $rules[] = [['reservedNames'], 'validateReservedNames'];
        $rules[] = [['businessDays'], 'validateBusinessDays'];
        $rules[] = [['collisionPolicy'], 'in', 'range' => ['skip', 'warn', 'error'], 'message' => 'Forest collisionPolicy must be skip or error.'];

        return $rules;
    }


    // Private Methods
    // =========================================================================

    private function _isIdentifier(mixed $name): bool
    {
        return is_string($name) && preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $name) === 1;
    }

    private function _isValidOption(string $option, mixed $value): bool
    {
        return match ($option) {
            'is_safe' => is_array($value) && array_is_list($value) && !array_filter($value, static fn($strategy) => !is_string($strategy) || $strategy === ''),
            'pre_escape' => $value === null || (is_string($value) && $value !== ''),
            default => is_bool($value),
        };
    }
}
