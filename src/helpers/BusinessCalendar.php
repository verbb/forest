<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use DateTimeImmutable;
use RuntimeException;

use Cmixin\BusinessDay;
use Cmixin\BusinessDay\Calculator\HolidayCalculator;

/**
 * Regional holiday data from cmixin/business-day, read without registering it as a Carbon mixin. Carbon 3 keeps
 * macros on one shared factory, so registering and resetting them would touch every other Carbon user on the site.
 */
class BusinessCalendar
{
    // Static Properties
    // =========================================================================

    private static ?array $_regions = null;
    private static array $_calendars = [];


    // Static Methods
    // =========================================================================

    public static function regions(): array
    {
        if (self::$_regions === null) {
            self::$_regions = (new BusinessDay())->getHolidaysAvailableRegions()();
            sort(self::$_regions, SORT_STRING);
        }

        return self::$_regions;
    }

    /**
     * Normalises a region code. Pass `$known` as false to check only its form, without loading the holiday data.
     */
    public static function region(mixed $region, bool $known = true): string
    {
        $region = strtolower(str_replace('_', '-', Values::string($region, 'region')));

        if (!preg_match('/^[a-z]{2}(?:-[a-z0-9]+)*$/D', $region) || strlen($region) > 64) {
            throw new InvalidArgumentException('region must be a supported holiday calendar code.');
        }

        if (strlen($region) === 2) {
            $region .= '-national';
        }

        if ($known && !in_array($region, self::regions(), true)) {
            throw new InvalidArgumentException('Unknown holiday region; choose a code from business_regions().');
        }

        return $region;
    }

    public static function year(mixed $year): int
    {
        return Values::integer($year, 'holiday calendar year', 1901, 2099);
    }

    public static function observed(mixed $observed, ?string $region, bool $known = true): ?array
    {
        if ($observed === null) {
            return null;
        }

        if ($region === null || !is_array($observed) || !array_is_list($observed) || count($observed) > 366) {
            throw new InvalidArgumentException('observed requires a region and a list of at most 366 holiday IDs.');
        }

        $definitions = null;

        if ($known) {
            $mixin = new BusinessDay();
            $mixin->setHolidaysRegion()($region);
            $definitions = $mixin->getHolidays()();
        }

        foreach ($observed as $id) {
            if (!is_string($id) || $id === 'regions' || ($definitions !== null && !array_key_exists($id, $definitions))) {
                throw new InvalidArgumentException('observed must contain holiday IDs defined by the selected region.');
            }
        }

        return array_fill_keys($observed, true);
    }

    public static function holidays(int $year, string $region, mixed $locale): array
    {
        $locale = strtolower(str_replace('_', '-', Values::string($locale ?? Values::language(), 'locale')));

        if (strlen($locale) > 64 || !preg_match('/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/D', $locale)) {
            throw new InvalidArgumentException('locale must be a language code such as en, fr or pt-BR.');
        }

        $mixin = new BusinessDay();
        $dictionary = $mixin->getHolidayNamesDictionary();
        $names = $dictionary('en');

        // Missing regional translations must not replace the base language with
        // the engine's English fallback. Merge only dictionaries it actually loaded.
        foreach (array_unique([explode('-', $locale)[0], $locale]) as $language) {
            $dictionary($language);
            $names = array_replace($names, $mixin->holidayNames[$language] ?: []);
        }

        $result = [];

        foreach (self::regionalData($year, $region)['holidays'] as $date => $ids) {
            foreach ($ids as $id => $_) {
                $result[] = ['id' => (string)$id, 'date' => $date, 'name' => $names[$id] ?? (string)$id];
            }
        }

        return $result;
    }

    public static function regionalData(int $year, string $region): array
    {
        self::year($year);
        $key = $region . ':' . $year;

        if (isset(self::$_calendars[$key])) {
            return self::$_calendars[$key];
        }

        if (!extension_loaded('calendar')) {
            throw new RuntimeException('Regional business-day calendars require the PHP calendar extension.');
        }

        $calendar = ['holidays' => [], 'workdays' => []];
        $mixin = new BusinessDay();
        $mixin->setHolidaysRegion()($region);
        $rules = ['holidays' => $mixin->getHolidays()(), 'workdays' => $mixin->getExtraWorkdays()()];

        // Substitute dates may fall outside the rule's nominal year. Keep
        // actual dates and all IDs, including collisions on the same date.
        foreach ([$year - 1, $year, $year + 1] as $nominalYear) {
            foreach ($rules as $kind => $definitions) {
                // The calculator walks its own copy of the rules, as the mixin's year crawler does.
                $seen = [];
                $calculator = new HolidayCalculator($nominalYear, DateTimeImmutable::class, $mixin->holidaysRegion, $definitions);
                $calculator->setOutputClass(DateTimeImmutable::class);
                $calculator->setHolidaysList($seen);
                $count = 0;

                while ($record = $calculator->next()) {
                    if (++$count > 1000) {
                        throw new RuntimeException('Regional holiday calendar exceeds 1000 annual rules.');
                    }

                    [$id, $date] = $record;

                    if ((int)$date->format('Y') === $year) {
                        $calendar[$kind][$date->format('Y-m-d')][(string)$id] = true;
                    }
                }
            }
        }

        foreach ($calendar as &$dates) {
            ksort($dates, SORT_STRING);

            foreach ($dates as &$ids) {
                ksort($ids, SORT_STRING);
            }

            unset($ids);
        }

        unset($dates);

        // Cache only immutable package data, never locale or caller overrides.
        if (count(self::$_calendars) >= 32) {
            array_shift(self::$_calendars);
        }

        self::$_calendars[$key] = $calendar;

        return $calendar;
    }
}
