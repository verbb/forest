<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use craft\helpers\Html;

use BackedEnum;
use Locale;

use libphonenumber\geocoding\PhoneNumberOfflineGeocoder;
use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumber;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberToCarrierMapper;
use libphonenumber\PhoneNumberToTimeZonesMapper;
use libphonenumber\PhoneNumberUtil;
use Twig\Markup;

class Phone
{
    // Static Methods
    // =========================================================================

    public static function parse(mixed $value, mixed $region = null): ?array
    {
        $number = self::_parse($value, self::_localRegion($region));

        return $number === null ? null : self::_record($number);
    }

    public static function valid(mixed $value, mixed $region = null, mixed $forRegion = null): bool
    {
        $region = self::_localRegion($region);
        $forRegion = self::_region($forRegion);
        $number = self::_parse($value, $region);

        if ($number === null) {
            return false;
        }

        $engine = PhoneNumberUtil::getInstance();

        return $forRegion === null ? $engine->isValidNumber($number) : $engine->isValidNumberForRegion($number, $forRegion);
    }

    public static function possible(mixed $value, mixed $region = null): bool
    {
        $number = self::_parse($value, self::_localRegion($region));

        return $number !== null && PhoneNumberUtil::getInstance()->isPossibleNumber($number);
    }

    public static function format(mixed $value, mixed $format = 'international', mixed $region = null, mixed $fromRegion = null, mixed $withFormatting = true): ?string
    {
        $region = self::_localRegion($region);
        // Outbound formats dial from the site's country unless told otherwise.
        $fromRegion = self::_localRegion($fromRegion);

        if (!in_array($format, ['international', 'national', 'e164', 'rfc3966', 'tel', 'out_of_country', 'mobile'], true)) {
            throw new InvalidArgumentException("parameter 'format' must be international, national, e164, rfc3966, tel, out_of_country or mobile.");
        }

        if (!is_bool($withFormatting)) {
            throw new InvalidArgumentException("parameter 'withFormatting' must be a boolean.");
        }

        if (in_array($format, ['out_of_country', 'mobile'], true) && $fromRegion === null) {
            throw new InvalidArgumentException("parameter 'fromRegion' is required for outbound phone formats when the site language has no country.");
        }

        $number = self::_parse($value, $region);

        if ($number === null) {
            return null;
        }

        $engine = PhoneNumberUtil::getInstance();

        return match ($format) {
            'out_of_country' => $engine->formatOutOfCountryCallingNumber($number, $fromRegion),
            'mobile' => $engine->formatNumberForMobileDialing($number, $fromRegion, $withFormatting),
            default => $engine->format($number, match ($format) {
                'international' => PhoneNumberFormat::INTERNATIONAL,
                'national' => PhoneNumberFormat::NATIONAL,
                'e164' => PhoneNumberFormat::E164,
                default => PhoneNumberFormat::RFC3966,
            }),
        };
    }

    public static function info(mixed $value, mixed $kind = 'description', mixed $region = null, mixed $locale = null, mixed $fromRegion = null): string|array|null
    {
        $region = self::_localRegion($region);
        $fromRegion = self::_region($fromRegion);
        $locale = self::_locale($locale);

        if (!in_array($kind, ['description', 'carrier', 'timezones'], true)) {
            throw new InvalidArgumentException("parameter 'kind' must be description, carrier or timezones.");
        }

        $number = self::_parse($value, $region);

        if ($number === null || !PhoneNumberUtil::getInstance()->isValidNumber($number)) {
            return null;
        }

        // Keep the large offline maps out of ordinary parsing and formatting.
        return match ($kind) {
            'description' => PhoneNumberOfflineGeocoder::getInstance()->getDescriptionForNumber($number, $locale, $fromRegion),
            'carrier' => PhoneNumberToCarrierMapper::getInstance()->getNameForNumber($number, $locale),
            'timezones' => PhoneNumberToTimeZonesMapper::getInstance()->getTimeZonesForNumber($number),
        };
    }

    public static function regions(mixed $locale = null): array
    {
        $locale = self::_locale($locale);
        $engine = PhoneNumberUtil::getInstance();
        $result = [];

        foreach ($engine->getSupportedRegions() as $region) {
            $result[$region] = [
                'region' => $region,
                'callingCode' => $engine->getCountryCodeForRegion($region),
                'countryName' => Locale::getDisplayRegion('und_' . $region, $locale),
            ];
        }

        ksort($result);

        return $result;
    }

    public static function find(mixed $text, mixed $region = null, mixed $limit = 100): array
    {
        $text = self::_text($text);
        $region = self::_localRegion($region);
        $limit = Values::integer($limit, 'limit', 1, 1000);
        $result = [];

        foreach (PhoneNumberUtil::getInstance()->findNumbers($text, $region, null, 10000) as $match) {
            $result[] = [
                'start' => $match->start(),
                'length' => mb_strlen($match->rawString(), 'UTF-8'),
                'raw' => $match->rawString(),
                'phone' => self::_record($match->number()),
            ];

            if (count($result) >= $limit) {
                break;
            }
        }

        return $result;
    }

    public static function link(mixed $value, mixed $region = null, mixed $label = null, mixed $attributes = []): ?Markup
    {
        $attributes = Values::attributes($attributes);
        $label = $label === null ? null : Values::string($label, 'label');

        // A blank optional label field would otherwise give an invisible link with no name.
        if ($label !== null && trim($label) === '') {
            $label = null;
        }

        $number = self::_parse($value, self::_localRegion($region));

        if ($number === null || !PhoneNumberUtil::getInstance()->isValidNumber($number)) {
            return null;
        }

        $uri = PhoneNumberUtil::getInstance()->format($number, PhoneNumberFormat::RFC3966);

        return new Markup(self::_anchor($uri, $label ?? $value, $attributes), 'UTF-8');
    }

    public static function linkify(mixed $text, mixed $region = null, mixed $attributes = [], mixed $limit = 100): Markup
    {
        $attributes = Values::attributes($attributes);
        $matches = self::find($text, $region, $limit);
        $text = self::_text($text);
        $result = '';
        $offset = 0;

        // Offsets from libphonenumber are Unicode code points, not byte offsets.
        // Input is plain text: escape all unmatched content as well as link labels.
        foreach ($matches as $match) {
            $result .= Html::encode(mb_substr($text, $offset, $match['start'] - $offset, 'UTF-8'));
            $result .= self::_anchor($match['phone']['uri'], $match['raw'], $attributes);
            $offset = $match['start'] + $match['length'];
        }

        $result .= Html::encode(mb_substr($text, $offset, null, 'UTF-8'));

        return new Markup($result, 'UTF-8');
    }

    private static function _parse(mixed $value, ?string $region): ?PhoneNumber
    {
        $value = Values::text($value, 'value');

        if (strlen($value) > 250) {
            throw new InvalidArgumentException("parameter 'value' must not exceed 250 UTF-8 bytes.");
        }

        try {
            return PhoneNumberUtil::getInstance()->parse($value, $region);
        } catch (NumberParseException) {
            return null;
        }
    }

    private static function _record(PhoneNumber $number): array
    {
        $engine = PhoneNumberUtil::getInstance();
        $type = $engine->getNumberType($number);
        $type = $type instanceof BackedEnum ? $type->value : $type;
        $types = ['fixed_line', 'mobile', 'fixed_line_or_mobile', 'toll_free', 'premium_rate', 'shared_cost', 'voip', 'personal_number', 'pager', 'uan', 'unknown'];
        $types[28] = 'voicemail';

        return [
            'callingCode' => $number->getCountryCode(),
            'nationalNumber' => $engine->getNationalSignificantNumber($number),
            'extension' => $number->hasExtension() ? $number->getExtension() : null,
            'region' => $engine->getRegionCodeForNumber($number),
            'type' => $types[$type] ?? 'unknown',
            'valid' => $engine->isValidNumber($number),
            'possible' => $engine->isPossibleNumber($number),
            'e164' => $engine->format($number, PhoneNumberFormat::E164),
            'national' => $engine->format($number, PhoneNumberFormat::NATIONAL),
            'international' => $engine->format($number, PhoneNumberFormat::INTERNATIONAL),
            'uri' => $engine->format($number, PhoneNumberFormat::RFC3966),
        ];
    }

    private static function _region(mixed $region): ?string
    {
        if ($region === null) {
            return null;
        }

        $region = strtoupper(Values::string($region, 'region'));

        if (!preg_match('/^[A-Z]{2}$/D', $region) || !isset(self::_supportedRegions()[$region])) {
            throw new InvalidArgumentException('region must be a supported two-letter country code.');
        }

        return $region;
    }

    /**
     * The region given, or the site's when there isn't one, for numbers written without a country code.
     */
    private static function _localRegion(mixed $region): ?string
    {
        return self::_region($region) ?? self::_siteRegion();
    }

    /**
     * The country of the current site's language, for numbers written without a country code.
     */
    private static function _siteRegion(): ?string
    {
        $region = Locale::getRegion(Values::language());

        return $region && isset(self::_supportedRegions()[$region]) ? $region : null;
    }

    private static function _supportedRegions(): array
    {
        return self::$_supportedRegions ??= array_flip(PhoneNumberUtil::getInstance()->getSupportedRegions());
    }

    private static function _locale(mixed $locale): string
    {
        $locale = Values::string($locale ?? Values::language(), 'locale');

        if (!preg_match('/^[a-zA-Z]{2,3}(?:[_-][a-zA-Z0-9]{2,8})*$/D', $locale)) {
            throw new InvalidArgumentException("parameter 'locale' must be a language or language-region locale.");
        }

        return str_replace('-', '_', $locale);
    }

    private static function _text(mixed $text): string
    {
        $text = Values::text($text);

        if (strlen($text) > 65536) {
            throw new InvalidArgumentException("parameter 'text' must not exceed 65536 UTF-8 bytes.");
        }

        return $text;
    }

    private static function _anchor(string $uri, string $label, array $attributes): string
    {
        return '<a href="' . Html::encode($uri) . '"' . Html::renderTagAttributes($attributes) . '>' . Html::encode($label) . '</a>';
    }


    // Properties
    // =========================================================================

    private static ?array $_supportedRegions = null;
}
