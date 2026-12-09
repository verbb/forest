<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;


use PhpUnitsOfMeasure\Exception\UnknownUnitOfMeasure;
use PhpUnitsOfMeasure\PhysicalQuantity;

class Units
{
    // Static Methods
    // =========================================================================

    public static function convert(mixed $value, mixed $from, mixed $to, mixed $quantity = null): float
    {
        $value = Values::number($value, 'value', -PHP_FLOAT_MAX, PHP_FLOAT_MAX);
        $classes = $quantity === null ? self::QUANTITIES : [self::_quantity($quantity)];
        $from = Values::string($from, 'from');
        $to = Values::string($to, 'to');
        $result = null;

        // Without a quantity, the first one that knows both units decides. Both supported versions
        // of the units package resolve names and aliases during conversion.
        foreach ($classes as $class) {
            try {
                $result = (float)(new $class($value, $from))->toUnit($to);

                break;
            } catch (UnknownUnitOfMeasure) {
                continue;
            }
        }

        if ($result === null) {
            throw new InvalidArgumentException("parameters 'from' and 'to' must be units of the same quantity; see unit_quantities() and units().");
        }

        if (!is_finite($result)) {
            throw new InvalidArgumentException('The unit conversion exceeds the finite number range.');
        }

        return $result;
    }

    public static function quantities(): array
    {
        return array_keys(self::QUANTITIES);
    }

    public static function units(mixed $quantity, mixed $aliases = false): array
    {
        $class = self::_quantity($quantity);

        if (!is_bool($aliases)) {
            throw new InvalidArgumentException("parameter 'aliases' must be boolean.");
        }

        $units = [];

        foreach ($class::getUnitDefinitions() as $unit) {
            $units[$unit->getName()] = $aliases ? $unit->getAliases() : ($unit->getAliases()[0] ?? $unit->getName());
        }

        return $units;
    }

    public static function fraction(mixed $value, mixed $maxDenominator = 1000000): string
    {
        $value = Values::number($value, 'value', -1e12, 1e12);
        $maxDenominator = Values::integer($maxDenominator, 'maxDenominator', 1, 1000000);
        $absolute = abs($value);
        $whole = (int)floor($absolute);
        $fraction = $absolute - $whole;
        [$p0, $q0, $p1, $q1] = [0, 1, 1, 0];
        $remainder = $fraction;

        // Continued fractions converge quickly; the denominator and iteration caps
        // also bound work for tiny residuals and floating-point roundoff.
        for ($iteration = 0; $iteration < 64; $iteration++) {
            $a = floor($remainder);

            if ($q1 !== 0 && $a > intdiv($maxDenominator - $q0, $q1)) {
                break;
            }

            $a = (int)$a;
            [$p0, $q0, $p1, $q1] = [$p1, $q1, $p0 + $a * $p1, $q0 + $a * $q1];
            $residual = $remainder - $a;

            if ($residual <= PHP_FLOAT_EPSILON) {
                break;
            }

            $remainder = 1 / $residual;
        }

        $k = intdiv($maxDenominator - $q0, $q1);
        $alternateP = $p0 + $k * $p1;
        $alternateQ = $q0 + $k * $q1;

        if ($alternateQ > 0 && abs($alternateP / $alternateQ - $fraction) < abs($p1 / $q1 - $fraction)) {
            [$p1, $q1] = [$alternateP, $alternateQ];
        }

        if ($p1 === $q1) {
            $whole++;
            $p1 = 0;
        }

        $result = $p1 === 0 ? (string)$whole : ($whole ? $whole . ' ' : '') . $p1 . '/' . $q1;

        return $value < 0 && $result !== '0' ? '-' . $result : $result;
    }

    private static function _quantity(mixed $quantity): string
    {
        $quantity = Values::string($quantity, 'quantity');

        return self::QUANTITIES[$quantity] ?? throw new InvalidArgumentException("parameter 'quantity' must be a supported physical quantity.");
    }


    // Constants
    // =========================================================================

    private const QUANTITIES = [
        'acceleration' => PhysicalQuantity\Acceleration::class,
        'angle' => PhysicalQuantity\Angle::class,
        'area' => PhysicalQuantity\Area::class,
        'electricCurrent' => PhysicalQuantity\ElectricCurrent::class,
        'energy' => PhysicalQuantity\Energy::class,
        'length' => PhysicalQuantity\Length::class,
        'luminousIntensity' => PhysicalQuantity\LuminousIntensity::class,
        'mass' => PhysicalQuantity\Mass::class,
        'pressure' => PhysicalQuantity\Pressure::class,
        'quantity' => PhysicalQuantity\Quantity::class,
        'solidAngle' => PhysicalQuantity\SolidAngle::class,
        'temperature' => PhysicalQuantity\Temperature::class,
        'time' => PhysicalQuantity\Time::class,
        'velocity' => PhysicalQuantity\Velocity::class,
        'volume' => PhysicalQuantity\Volume::class,
    ];
}
