<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use Throwable;

use OzdemirBurak\Iris\BaseColor;
use OzdemirBurak\Iris\Color\Factory;
use OzdemirBurak\Iris\Color\Oklch;
use OzdemirBurak\Iris\Color\Hexa;
use OzdemirBurak\Iris\Color\Rgb;
use OzdemirBurak\Iris\Color\Rgba;
use OzdemirBurak\Iris\Color\Hsl;
use OzdemirBurak\Iris\Color\Hsla;

class Colors
{
    // Static Methods
    // =========================================================================

    public static function color(mixed $value, mixed $format = 'hex'): string
    {
        return (string)self::_convert(self::_forFormat($value, $format), $format);
    }

    public static function colorComponents(mixed $value, mixed $format = 'rgba'): array
    {
        $color = self::_convert(self::_forFormat($value, $format), $format);
        $names = match ($format) {
            'hex', 'rgb' => ['red', 'green', 'blue'],
            'hexa', 'rgba' => ['red', 'green', 'blue', 'alpha'],
            'hsl' => ['hue', 'saturation', 'lightness'],
            'hsla' => ['hue', 'saturation', 'lightness', 'alpha'],
            'hsv' => ['hue', 'saturation', 'value'],
            'cmyk' => ['cyan', 'magenta', 'yellow', 'black'],
            'oklch' => ['lightness', 'chroma', 'hue'],
        };
        $result = [];

        foreach ($names as $name) {
            $result[$name] = $color->$name();
        }

        return $result;
    }

    public static function with(mixed $value, mixed $components, mixed $format = 'rgba'): string
    {
        $color = self::_convert(self::_parse($value), $format);
        $current = self::colorComponents($value, $format);

        // The engine reads channels set on an RGBA colour as hexadecimal digits, so set them on an RGB colour and
        // restore the alpha afterwards.
        $channels = $format === 'rgba' ? new Rgb('rgb(' . $current['red'] . ',' . $current['green'] . ',' . $current['blue'] . ')') : null;
        $alpha = $format === 'rgba' ? $current['alpha'] : null;

        if (!is_array($components) || array_diff(array_keys($components), array_keys($current))) {
            throw new InvalidArgumentException("parameter 'components' contains an unknown component for this format.");
        }

        foreach ($components as $name => $component) {
            if (in_array($format, ['hex', 'hexa'], true) && in_array($name, ['red', 'green', 'blue'], true)) {
                if (!is_string($component) || !preg_match('/^[a-fA-F0-9]{1,2}$/D', $component)) {
                    throw new InvalidArgumentException('hex components must contain one or two hexadecimal digits.');
                }
            } else {
                $maximum = match ($name) {
                    'alpha' => 1,
                    'red', 'green', 'blue' => 255,
                    'hue' => 360,
                    'chroma' => 0.5,
                    default => 100,
                };
                $component = Values::number($component, $name, 0, $maximum);
            }

            if ($channels !== null && $name === 'alpha') {
                $alpha = $component;
            } elseif ($channels !== null) {
                $channels->$name($component);
            } else {
                $color->$name($component);
            }
        }

        if ($channels !== null) {
            $color = $channels->toRgba()->alpha($alpha);
        }

        return (string)$color;
    }

    public static function flatten(mixed $value, mixed $background = '#ffffff', mixed $format = 'rgb'): string
    {
        $color = self::_parse($value)->toRgba();
        $back = self::_parse($background, 'background');

        if (self::_alpha($background, $back) !== 1.0) {
            throw new InvalidArgumentException("parameter 'background' must be opaque.");
        }

        return (string)self::_convert($color->background($back->toRgb())->toRgb(), $format);
    }

    public static function lighten(mixed $value, mixed $amount = 10): string
    {
        return self::_adjust($value, $amount, 'lighten');
    }

    public static function darken(mixed $value, mixed $amount = 10): string
    {
        return self::_adjust($value, $amount, 'darken');
    }

    public static function saturate(mixed $value, mixed $amount = 10): string
    {
        return self::_adjust($value, $amount, 'saturate');
    }

    public static function desaturate(mixed $value, mixed $amount = 10): string
    {
        return self::_adjust($value, $amount, 'desaturate');
    }

    public static function brighten(mixed $value, mixed $amount = 10): string
    {
        return self::_adjust($value, $amount, 'brighten');
    }

    public static function grayscale(mixed $value): string
    {
        return self::_operate($value, 'value', static fn(BaseColor $color) => $color->grayscale());
    }

    public static function mix(mixed $left, mixed $right, mixed $amount = 50): string
    {
        $amount = Values::number($amount, 'amount', 0, 100);

        $other = self::_translucentHex(self::_parse($right, 'right'), Values::string($right, 'right'));

        return self::_operate($left, 'left', static fn(BaseColor $color) => $color->mix($other, $amount));
    }

    public static function tint(mixed $value, mixed $amount = 50): string
    {
        $amount = Values::number($amount, 'amount', 0, 100);

        return self::_operate($value, 'value', static fn(BaseColor $color) => $color->tint($amount));
    }

    public static function shade(mixed $value, mixed $amount = 50): string
    {
        $amount = Values::number($amount, 'amount', 0, 100);

        return self::_operate($value, 'value', static fn(BaseColor $color) => $color->shade($amount));
    }

    public static function fade(mixed $value, mixed $alpha): string
    {
        $alpha = Values::number($alpha, 'alpha', 0, 1);

        return (string)self::_parse($value)->fade($alpha * 100);
    }

    public static function fadeIn(mixed $value, mixed $amount): string
    {
        return self::_fade($value, $amount, false);
    }

    public static function fadeOut(mixed $value, mixed $amount): string
    {
        return self::_fade($value, $amount, true);
    }

    public static function complement(mixed $value): string
    {
        $original = self::_parse($value);

        // HSL input keeps its exact saturation and lightness, since a round trip through RGB would round them.
        if ($original instanceof Hsl || $original instanceof Hsla) {
            $original->hue(fmod($original->hue() + 180, 360));

            return (string)$original;
        }

        $color = $original->toHsla();
        $color->hue(fmod($color->hue() + 180, 360));

        return (string)$color->back($original);
    }

    public static function luminance(mixed $value): float
    {
        return self::_luminance($value);
    }

    public static function contrast(mixed $left, mixed $right): float
    {
        $first = self::_luminance($left, 'left');
        $second = self::_luminance($right, 'right');

        return (max($first, $second) + 0.05) / (min($first, $second) + 0.05);
    }

    public static function lightColor(mixed $value): bool
    {
        try {
            return self::_luminance($value) > 0.179;
        } catch (Throwable) {
            return false;
        }
    }

    public static function darkColor(mixed $value): bool
    {
        try {
            return self::_luminance($value) <= 0.179;
        } catch (Throwable) {
            return false;
        }
    }

    private static function _adjust(mixed $value, mixed $amount, string $operation): string
    {
        $amount = Values::number($amount, 'amount', -100, 100);

        return self::_operate($value, 'value', static fn(BaseColor $color) => $color->$operation($amount));
    }

    /**
     * Runs an operation that works on an opaque colour, giving translucent hex the same treatment as `rgba()`
     * and returning the result in the input's hex format.
     */
    private static function _operate(mixed $value, string $parameter, callable $operation): string
    {
        $original = self::_parse($value, $parameter);
        $result = $operation(self::_translucentHex($original, Values::string($value, $parameter)));

        return (string)($original instanceof Hexa && !$result instanceof Hexa ? $result->toHexa() : $result);
    }

    private static function _forFormat(mixed $value, mixed $format): BaseColor
    {
        $color = self::_parse($value);

        // A format with alpha keeps a hex colour's encoded alpha byte exactly.
        return in_array($format, ['hexa', 'rgba', 'hsla'], true) ? $color : self::_translucentHex($color, Values::string($value));
    }

    /**
     * The colour engine drops a hex colour's alpha when it converts or adjusts it, but composites `rgba()` against
     * white. Read translucent hex as `rgba()` so both are composited the same way.
     */
    private static function _translucentHex(BaseColor $color, string $value): BaseColor
    {
        if (!$color instanceof Hexa || ($alpha = self::_alpha($value, $color)) === 1.0) {
            return $color;
        }

        $rgb = $color->toRgb();

        return new Rgba('rgba(' . $rgb->red() . ',' . $rgb->green() . ',' . $rgb->blue() . ',' . round($alpha, 4) . ')');
    }

    private static function _fade(mixed $value, mixed $amount, bool $subtract): string
    {
        $amount = Values::number($amount, 'amount', 0, 1);
        $color = self::_parse($value);
        $alpha = max(0, min(1, self::_alpha($value, $color) + ($subtract ? -$amount : $amount)));

        return (string)$color->fade($alpha * 100);
    }

    private static function _alpha(string $value, BaseColor $color): float
    {
        if ($color instanceof Hexa) {
            return hexdec(substr((string)$color, -2)) / 255;
        }

        if (($color instanceof Rgba || $color instanceof Hsla) && substr_count($value, ',') >= 3) {
            // Iris's public alpha getter rounds to two places. Use the already-validated
            // input alpha so 0.999 cannot be mistaken for opaque during contrast checks.
            $parts = explode(',', str_replace([' ', ')', '%'], '', $value));

            return (float)end($parts);
        }

        return 1.0;
    }

    private static function _luminance(mixed $value, string $parameter = 'value'): float
    {
        $color = self::_parse($value, $parameter);

        if (self::_alpha($value, $color) !== 1.0) {
            throw new InvalidArgumentException("parameter '{$parameter}' must be opaque for luminance and contrast.");
        }

        $rgb = $color->toRgb();
        $channels = [];

        foreach (['red', 'green', 'blue'] as $channel) {
            $number = $rgb->$channel() / 255;
            $channels[] = $number <= 0.04045 ? $number / 12.92 : (($number + 0.055) / 1.055) ** 2.4;
        }

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    private static function _convert(BaseColor $color, mixed $format): BaseColor
    {
        if (!is_string($format) || !in_array($format, ['hex', 'hexa', 'rgb', 'rgba', 'hsl', 'hsla', 'hsv', 'cmyk', 'oklch'], true)) {
            throw new InvalidArgumentException("parameter 'format' must be hex, hexa, rgb, rgba, hsl, hsla, hsv, cmyk or oklch.");
        }

        return $color->{'to' . ucfirst($format)}();
    }

    private static function _parse(mixed $value, string $parameter = 'value'): BaseColor
    {
        $value = Values::string($value, $parameter);

        try {
            if (preg_match('/^oklch\(/i', $value)) {
                // Iris's factory removes separating spaces and its OKLCH parser drops alpha.
                // Use the dedicated parser without silently accepting an unsupported alpha channel.
                if (!preg_match('/^oklch\(\s*([0-9]*\.?[0-9]+)(%?)[\s,]+([0-9]*\.?[0-9]+)[\s,]+([0-9]*\.?[0-9]+)\s*\)$/iD', $value, $parts)) {
                    throw new InvalidArgumentException('Unsupported OKLCH syntax or alpha channel.');
                }

                // CSS writes lightness as a percentage or a number from 0 to 1, while the engine reads a bare number
                // as a percentage. Scale a bare number up to 1 so `oklch(0.6 0.1 250)` means 60%, as in a browser.
                if ($parts[2] === '' && (float)$parts[1] <= 1) {
                    $value = 'oklch(' . ((float)$parts[1] * 100) . '% ' . $parts[3] . ' ' . $parts[4] . ')';
                }

                return new Oklch($value);
            }

            return Factory::init($value);
        } catch (Throwable $exception) {
            throw new InvalidArgumentException("parameter '{$parameter}' must be a colour in hex, rgb, rgba, hsl, hsla, hsv, cmyk or oklch format, or a named colour; OKLCH alpha isn't accepted.", 0, $exception);
        }
    }
}
