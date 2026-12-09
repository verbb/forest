<?php
namespace verbb\forest\helpers;

use verbb\forest\Forest;
use verbb\forest\errors\InvalidArgumentException;

use Craft;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Cron\CronExpression;
use League\Period\Bounds;
use League\Period\Period;

class Dates
{
    // Static Methods
    // =========================================================================

    public static function range(mixed $start, mixed $end, mixed $bounds = '[)', mixed $timezone = null): array
    {
        $zone = self::_zone($timezone);

        return self::_export(self::_create(self::_date($start, $zone), self::_date($end, $zone), self::_bounds($bounds)));
    }

    public static function contains(mixed $range, mixed $date): bool
    {
        $period = self::_period($range);

        return $period->contains(self::_date($date, $period->startDate->getTimezone()));
    }

    public static function overlaps(mixed $left, mixed $right): bool
    {
        return self::_period($left)->overlaps(self::_period($right));
    }

    public static function intersection(mixed $left, mixed $right): ?array
    {
        $a = self::_period($left);
        $b = self::_period($right);

        if (!$a->overlaps($b)) {
            return null;
        }

        $result = $a->intersect($b);
        // Equal endpoints need both inclusions, independently of operand order.
        $start = $a->startDate == $b->startDate ? $a->bounds->isStartIncluded() && $b->bounds->isStartIncluded() : $result->bounds->isStartIncluded();
        $end = $a->endDate == $b->endDate ? $a->bounds->isEndIncluded() && $b->bounds->isEndIncluded() : $result->bounds->isEndIncluded();

        return self::_export($result->boundedBy(self::_flags($start, $end)), $a->startDate->getTimezone());
    }

    public static function merge(mixed $left, mixed $right): ?array
    {
        $a = self::_period($left);
        $b = self::_period($right);
        // Both excluded at a touching endpoint leave a one-instant gap.
        $connected = $a->overlaps($b)
            || ($a->endDate == $b->startDate && ($a->bounds->isEndIncluded() || $b->bounds->isStartIncluded()))
            || ($b->endDate == $a->startDate && ($b->bounds->isEndIncluded() || $a->bounds->isStartIncluded()));

        if (!$connected) {
            return null;
        }

        $result = $a->merge($b);
        $start = $a->startDate == $b->startDate ? $a->bounds->isStartIncluded() || $b->bounds->isStartIncluded() : $result->bounds->isStartIncluded();
        $end = $a->endDate == $b->endDate ? $a->bounds->isEndIncluded() || $b->bounds->isEndIncluded() : $result->bounds->isEndIncluded();

        return self::_export($result->boundedBy(self::_flags($start, $end)), $a->startDate->getTimezone());
    }

    public static function gap(mixed $left, mixed $right): ?array
    {
        $a = self::_period($left);
        $b = self::_period($right);
        $zone = $a->startDate->getTimezone();

        if ($a->overlaps($b)) {
            return null;
        }

        if ($b->startDate < $a->startDate) {
            [$a, $b] = [$b, $a];
        }

        $gap = $a->gap($b);

        if ($gap->startDate == $gap->endDate && $gap->bounds !== Bounds::IncludeAll) {
            return null;
        }

        return self::_export($gap, $zone);
    }

    public static function duration(mixed $range): float
    {
        $period = self::_period($range);

        // Epoch arithmetic measures elapsed time, including DST. Seconds and microseconds are subtracted separately,
        // because a float timestamp can't hold microseconds exactly.
        $seconds = $period->endDate->getTimestamp() - $period->startDate->getTimestamp();

        return $seconds + ((int)$period->endDate->format('u') - (int)$period->startDate->format('u')) / 1e6;
    }

    public static function split(mixed $range, mixed $step = 'P1D', mixed $limit = 1000): array
    {
        $period = self::_period($range);
        $limit = Values::integer($limit, 'limit', 1, 10000);
        $step = Values::string($step, 'step');

        if (strlen($step) > 64 || !preg_match('/^P(?=\d|T\d)(?:\d+Y)?(?:\d+M)?(?:\d+D)?(?:T(?:\d+H)?(?:\d+M)?(?:\d+S)?)?$/D', $step)) {
            throw new InvalidArgumentException('step must be a positive ISO 8601 calendar duration.');
        }

        $interval = new DateInterval($step);

        if ($period->startDate->add($interval) <= $period->startDate) {
            throw new InvalidArgumentException('step must advance the date.');
        }

        if ($period->startDate == $period->endDate) {
            return [self::_export($period)];
        }

        $result = [];

        foreach ($period->boundedBy(Bounds::IncludeStartExcludeEnd)->splitForward($interval) as $part) {
            if (count($result) >= $limit) {
                throw new InvalidArgumentException('split exceeds limit; use a larger step or smaller range.');
            }

            // Internal cuts belong only to the following chunk; outer bounds survive.
            $bounds = self::_flags($part->startDate == $period->startDate ? $period->bounds->isStartIncluded() : true, $part->endDate == $period->endDate ? $period->bounds->isEndIncluded() : false);
            $result[] = self::_export($part->boundedBy($bounds));
        }

        return $result;
    }

    public static function clamp(mixed $range, mixed $date): ?string
    {
        $period = self::_period($range);
        $date = self::_date($date, $period->startDate->getTimezone());

        if ($period->contains($date)) {
            return self::_iso($date);
        }

        // An open endpoint has no nearest included instant; never invent an epsilon.
        if ($date <= $period->startDate) {
            return $period->bounds->isStartIncluded() ? self::_iso($period->startDate) : null;
        }

        return $period->bounds->isEndIncluded() ? self::_iso($period->endDate) : null;
    }

    public static function compare(mixed $left, mixed $right): array
    {
        $a = self::_period($left);
        $b = self::_period($right);

        return [
            'start' => ($a->startDate <=> $b->startDate) ?: ($b->bounds->isStartIncluded() <=> $a->bounds->isStartIncluded()),
            'end' => ($a->endDate <=> $b->endDate) ?: ($a->bounds->isEndIncluded() <=> $b->bounds->isEndIncluded()),
        ];
    }

    public static function businessIsDay(mixed $date, mixed $options = []): bool
    {
        [$zone, $calendar] = self::_business($options);

        return self::_working(CarbonImmutable::instance(self::_date($date, $zone)), $calendar);
    }

    public static function businessAdd(mixed $date, mixed $days, mixed $options = []): string
    {
        [$zone, $calendar] = self::_business($options);
        $date = CarbonImmutable::instance(self::_date($date, $zone));
        self::_calendarYear($date, $calendar);
        $days = Values::integer($days, 'days', -10000, 10000);
        $remaining = abs($days);
        $start = $date;

        for ($walked = 0; $remaining > 0; $walked++) {
            if ($walked >= 36600) {
                throw new InvalidArgumentException('business-day search exceeds 36600 calendar days.');
            }

            // Count from the start each time, so a time moved by a daylight-saving gap on one day, such as 02:30
            // becoming 03:30, isn't carried into the days after it.
            $date = $start->addDays($days > 0 ? $walked + 1 : -($walked + 1));

            if (self::_working($date, $calendar)) {
                $remaining--;
            }
        }

        return self::_iso($date);
    }

    public static function businessDiff(mixed $start, mixed $end, mixed $options = []): int
    {
        [$zone, $calendar] = self::_business($options);
        $start = CarbonImmutable::instance(self::_date($start, $zone))->startOfDay();
        $end = CarbonImmutable::instance(self::_date($end, $zone))->startOfDay();
        self::_calendarYear($start, $calendar);
        self::_calendarYear($end, $calendar);
        $sign = $start <= $end ? 1 : -1;

        if ($sign < 0) {
            [$start, $end] = [$end, $start];
        }

        $count = 0;

        for ($walked = 0; $start < $end; $walked++, $start = $start->addDay()) {
            if ($walked >= 36600) {
                throw new InvalidArgumentException('business-day range exceeds 36600 calendar days.');
            }

            if (self::_working($start, $calendar)) {
                $count++;
            }
        }

        return $count * $sign;
    }

    /**
     * Checks business-day options the way a call would, so a bad `businessDays` setting is reported when the
     * configuration loads. Loading the holiday data costs every request a couple of milliseconds, so by default a
     * region and its observed holidays are checked for form only. Calls and `forest/extensions` check them fully.
     */
    public static function checkBusinessOptions(mixed $options, bool $regions = false): void
    {
        self::_business($options, false, $regions);
    }

    public static function businessRegions(): array
    {
        return BusinessCalendar::regions();
    }

    public static function businessHolidays(mixed $year, mixed $region = null, mixed $locale = null): array
    {
        return BusinessCalendar::holidays(BusinessCalendar::year($year), BusinessCalendar::region(self::_holidayRegion($region)), $locale);
    }

    public static function businessHolidaysOn(mixed $date, mixed $region = null, mixed $locale = null, mixed $timezone = null): array
    {
        $date = self::_date($date, self::_zone($timezone));

        return array_values(array_filter(self::businessHolidays((int)$date->format('Y'), $region, $locale), fn($holiday) => $holiday['date'] === $date->format('Y-m-d')));
    }

    public static function cronValid(mixed $expression): bool
    {
        if (!is_string($expression) || strlen($expression) > 256 || !mb_check_encoding($expression, 'UTF-8')) {
            return false;
        }

        return CronExpression::isValidExpression($expression);
    }

    public static function cronNext(mixed $expression, mixed $from, mixed $timezone = null, mixed $inclusive = false): string
    {
        return self::_cronDate($expression, $from, $timezone, $inclusive, false);
    }

    public static function cronPrevious(mixed $expression, mixed $from, mixed $timezone = null, mixed $inclusive = false): string
    {
        return self::_cronDate($expression, $from, $timezone, $inclusive, true);
    }

    public static function cronDue(mixed $expression, mixed $at, mixed $timezone = null): bool
    {
        $zone = self::_zone($timezone);

        return self::_cron($expression)->isDue(self::_date($at, $zone), $zone->getName());
    }

    public static function relative(mixed $date, mixed $from = null, mixed $locale = null): string
    {
        $zone = self::_zone(null);
        $date = CarbonImmutable::instance(self::_date($date, $zone));
        $from = $from === null ? CarbonImmutable::now($zone) : CarbonImmutable::instance(self::_date($from, $zone));
        $locale = Values::string($locale ?? Values::language(), 'locale');

        if (!preg_match('/^[a-zA-Z]{2,3}(?:[_-][a-zA-Z0-9]{2,8})*$/D', $locale)) {
            throw new InvalidArgumentException("parameter 'locale' must be a language or language-region locale.");
        }

        // Carbon writes a bare "ago" for a language it has no wording for, so fall back to the language, then English.
        $locale = str_replace('-', '_', $locale);
        $locale = array_values(array_filter([$locale, strtok($locale, '_'), 'en'], CarbonImmutable::localeHasDiffSyntax(...)))[0];

        // Relative to `from` rather than "before" or "after" it, so a fixed `from` reads like the present, and
        // the same moment reads as "just now" rather than "0 seconds ago".
        return $date->locale($locale)->diffForHumans($from, CarbonInterface::DIFF_RELATIVE_TO_NOW, false, 1, CarbonInterface::JUST_NOW);
    }

    private static function _period(mixed $range): Period
    {
        if (!is_array($range) || !isset($range['start'], $range['end']) || array_diff(array_keys($range), ['start', 'end', 'bounds', 'timezone'])) {
            throw new InvalidArgumentException('range must be a map with start, end and optional bounds/timezone.');
        }

        $zone = self::_zone($range['timezone'] ?? null);

        return self::_create(self::_date($range['start'], $zone), self::_date($range['end'], $zone), self::_bounds($range['bounds'] ?? '[)'));
    }

    private static function _create(DateTimeImmutable $start, DateTimeImmutable $end, Bounds $bounds): Period
    {
        if ($start > $end || ($start == $end && $bounds !== Bounds::IncludeAll)) {
            throw new InvalidArgumentException('range must be nonempty and ordered; a single instant requires [] bounds.');
        }

        return Period::fromDate($start, $end, $bounds);
    }

    private static function _bounds(mixed $bounds): Bounds
    {
        return match ($bounds) {
            '[)' => Bounds::IncludeStartExcludeEnd,
            '[]' => Bounds::IncludeAll,
            '(]' => Bounds::ExcludeStartIncludeEnd,
            '()' => Bounds::ExcludeAll,
            default => throw new InvalidArgumentException('bounds must be [), [], (] or ().'),
        };
    }

    private static function _flags(bool $start, bool $end): Bounds
    {
        return self::_bounds(($start ? '[' : '(') . ($end ? ']' : ')'));
    }

    private static function _export(Period $period, ?DateTimeZone $zone = null): array
    {
        $zone ??= $period->startDate->getTimezone();

        return ['start' => self::_iso($period->startDate->setTimezone($zone)), 'end' => self::_iso($period->endDate->setTimezone($zone)), 'bounds' => ($period->bounds->isStartIncluded() ? '[' : '(') . ($period->bounds->isEndIncluded() ? ']' : ')'), 'timezone' => $zone->getName()];
    }

    private static function _iso(DateTimeInterface $date): string
    {
        if ((int)$date->format('Y') < 1 || (int)$date->format('Y') > 9999) {
            throw new InvalidArgumentException('dates must be within years 0001–9999.');
        }

        return $date->format('Y-m-d\TH:i:s.uP');
    }

    private static function _zone(mixed $timezone): DateTimeZone
    {
        $name = Values::string($timezone ?? Craft::$app->getTimeZone(), 'timezone');

        if (strlen($name) > 100 || $name === '') {
            throw new InvalidArgumentException('timezone must be a valid timezone name.');
        }

        try {
            return new DateTimeZone($name);
        } catch (Throwable $e) {
            throw new InvalidArgumentException('timezone must be a valid timezone name.', 0, $e);
        }
    }

    private static function _date(mixed $value, DateTimeZone $zone): DateTimeImmutable
    {
        if ($value instanceof DateTimeInterface) {
            $date = DateTimeImmutable::createFromInterface($value)->setTimezone($zone);
            self::_iso($date);

            return $date;
        }

        $text = Values::string($value, 'date');

        if (!preg_match('/^\d{4}-\d{2}-\d{2}(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d{1,6})?)?(?:Z|[+-]\d{2}:\d{2})?)?$/D', $text)) {
            throw new InvalidArgumentException('date must be a DateTimeInterface or ISO date/date-time; relative dates are not accepted.');
        }

        try {
            $date = new DateTimeImmutable($text, $zone);
            $errors = DateTimeImmutable::getLastErrors();

            if ($errors !== false && ($errors['warning_count'] || $errors['error_count'])) {
                throw new InvalidArgumentException('date contains invalid calendar components.');
            }

            // PHP silently moves nonexistent local wall times across DST gaps.
            $local = substr(str_replace(' ', 'T', $text), 0, 16);

            if ($date->format(strlen($local) === 16 ? 'Y-m-d\TH:i' : 'Y-m-d') !== $local) {
                throw new InvalidArgumentException('date is not a valid local wall time; provide an explicit offset.');
            }

            self::_iso($date);

            return $date->setTimezone($zone);
        } catch (Throwable $e) {
            throw new InvalidArgumentException('date must contain valid calendar components.', 0, $e);
        }
    }

    private static function _holidayRegion(mixed $region): mixed
    {
        // Like the other business-day functions, the holiday lists use the site's configured region by default.
        $region ??= Forest::$plugin?->getSettings()->businessDays['region'] ?? null;

        if ($region === null) {
            throw new InvalidArgumentException('region is required when businessDays.region is not configured.');
        }

        return $region;
    }

    private static function _business(mixed $options, bool $withDefaults = true, bool $regions = true): array
    {
        // The site's defaults apply under the call's own options, key by key, so `region: null` in a call
        // can still opt out of a configured region.
        if ($withDefaults && is_array($options)) {
            $defaults = Forest::$plugin?->getSettings()->businessDays ?? [];

            // Observed holidays belong to the configured region, so a call that picks its own region drops them.
            if (array_key_exists('region', $options) && !array_key_exists('observed', $options)) {
                unset($defaults['observed']);
            }

            $options = [...$defaults, ...$options];
        }

        if (!is_array($options) || array_diff(array_keys($options), ['timezone', 'weekdays', 'excluded', 'included', 'region', 'observed'])) {
            throw new InvalidArgumentException('business options accept timezone, weekdays, excluded, included, region and observed only.');
        }

        $zone = self::_zone($options['timezone'] ?? null);
        $weekdays = $options['weekdays'] ?? [1, 2, 3, 4, 5];

        if (!is_array($weekdays) || !array_is_list($weekdays) || count($weekdays) < 1 || count($weekdays) > 7) {
            throw new InvalidArgumentException('weekdays must be a nonempty list of ISO weekday numbers 1–7.');
        }

        foreach ($weekdays as $day) {
            Values::integer($day, 'weekday', 1, 7);
        }

        $region = isset($options['region']) ? BusinessCalendar::region($options['region'], $regions) : null;
        $calendar = ['weekdays' => array_fill_keys($weekdays, true), 'region' => $region, 'observed' => BusinessCalendar::observed($options['observed'] ?? null, $region, $regions)];

        // Configured dates are merged into every call, so each date is only parsed the first time it's seen.
        static $checked = [];

        foreach (['excluded', 'included'] as $key) {
            $dates = $options[$key] ?? [];

            if (!is_array($dates) || !array_is_list($dates) || count($dates) > 3660) {
                throw new InvalidArgumentException($key . ' must be a list of at most 3660 YYYY-MM-DD dates.');
            }

            foreach ($dates as $date) {
                if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $date)) {
                    throw new InvalidArgumentException($key . ' must contain YYYY-MM-DD dates.');
                }

                $known = $zone->getName() . '|' . $date;

                if (!isset($checked[$known])) {
                    self::_date($date, $zone);

                    if (count($checked) < 10000) {
                        $checked[$known] = true;
                    }
                }
            }

            $calendar[$key] = array_fill_keys($dates, true);
        }

        return [$zone, $calendar];
    }

    private static function _calendarYear(CarbonImmutable $date, array $calendar): void
    {
        if ($calendar['region'] !== null) {
            BusinessCalendar::year($date->year);
        }
    }

    private static function _working(CarbonImmutable $date, array $calendar): bool
    {
        self::_calendarYear($date, $calendar);
        $key = $date->format('Y-m-d');

        if (isset($calendar['excluded'][$key])) {
            return false;
        }

        if (isset($calendar['included'][$key])) {
            return true;
        }

        $regional = $calendar['region'] !== null ? BusinessCalendar::regionalData($date->year, $calendar['region']) : ['holidays' => [], 'workdays' => []];

        if (isset($regional['workdays'][$key])) {
            return true;
        }

        $holidays = $regional['holidays'][$key] ?? [];
        $closed = $calendar['observed'] === null ? (bool)$holidays : (bool)array_intersect_key($holidays, $calendar['observed']);

        return isset($calendar['weekdays'][$date->dayOfWeekIso]) && !$closed;
    }

    private static function _cron(mixed $expression): CronExpression
    {
        if (!self::cronValid($expression)) {
            throw new InvalidArgumentException('expression must be a valid five-field cron expression or supported alias, at most 256 bytes.');
        }

        return (new CronExpression($expression))->setMaxIterationCount(1000);
    }

    private static function _cronDate(mixed $expression, mixed $from, mixed $timezone, mixed $inclusive, bool $previous): string
    {
        if (!is_bool($inclusive)) {
            throw new InvalidArgumentException('inclusive must be a boolean.');
        }

        $zone = self::_zone($timezone);
        $date = self::_date($from, $zone);
        $cron = self::_cron($expression);

        try {
            $result = $previous ? $cron->getPreviousRunDate($date, 0, $inclusive, $zone->getName()) : $cron->getNextRunDate($date, 0, $inclusive, $zone->getName());

            return self::_iso($result);
        } catch (Throwable $e) {
            throw new InvalidArgumentException('No cron occurrence found within the bounded search.', 0, $e);
        }
    }
}
