<?php
namespace verbb\forest\helpers;

use DaveChild\TextStatistics\Text;

class ReadabilityText extends Text
{
    // Static Methods
    // =========================================================================

    public static function clearCache(): void
    {
        // TextStatistics has no public reset API. This inherited protected cache
        // otherwise retains every distinct article for the lifetime of a worker.
        self::$clean = [];
    }
}
