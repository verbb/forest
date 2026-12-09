<?php
namespace verbb\forest\errors;

use verbb\forest\web\twig\Extension;

use Throwable;

/**
 * Names the Forest operation that failed. Twig compiles operations into direct calls, so nothing wraps
 * them to add the name, and shared validators can't know which operation called them. Reading it from
 * the exception's own trace only costs anything when an operation has already failed.
 */
class InvalidArgumentException extends \InvalidArgumentException implements ForestExceptionInterface
{
    // Public Methods
    // =========================================================================

    public function __construct(string $message = '', int $code = 0, ?Throwable $previous = null)
    {
        parent::__construct($this->_prefix() . $message, $code, $previous);
    }


    // Private Methods
    // =========================================================================

    private function _prefix(): string
    {
        $operation = null;

        foreach ($this->getTrace() as $frame) {
            // Frames without a class are PHP internals such as array_map(), part of the same operation.
            if (!isset($frame['class'])) {
                continue;
            }

            if (!str_starts_with($frame['class'], 'verbb\\forest\\helpers\\')) {
                break;
            }

            // The outermost helper is the one a template called.
            $operation = Extension::operationName($frame['class'], $frame['function']) ?? $operation;
        }

        return $operation ? "Forest {$operation}: " : '';
    }
}
