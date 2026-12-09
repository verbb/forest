<?php
namespace verbb\forest\helpers;

class Encodings
{
    // Static Methods
    // =========================================================================

    public static function isBase32(mixed $value): bool
    {
        // RFC4648 requires both canonical padding and zero unused bits in the final
        // symbol. Alphabet/padding counts alone accept noncanonical encodings.
        return is_string($value) && preg_match('/^(?:[A-Z2-7]{8})*(?:[A-Z2-7][AEIMQUY4]======|[A-Z2-7]{3}[AQ]====|[A-Z2-7]{4}[ACEGIKMOQSUWY246]===|[A-Z2-7]{6}[AIQY]=)?$/D', $value) === 1;
    }
}
