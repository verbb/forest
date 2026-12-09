<?php
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use verbb\forest\helpers\BusinessCalendar;
use verbb\forest\helpers\Dates;
use verbb\forest\Forest;
use verbb\forest\models\Settings;

// Carbon 2 keeps macros in static properties of each date class. Carbon 3 keeps them in the settings of one
// shared factory. These read and restore whichever this install has.
function carbonMacroState(): array
{
    if (!property_exists(CarbonImmutable::class, 'globalMacros')) {
        return ['factory' => \Carbon\FactoryImmutable::getDefaultInstance()->getSettings()];
    }

    $state = [];

    foreach ([Carbon::class, CarbonImmutable::class] as $class) {
        $reflection = new ReflectionClass($class);

        foreach (['globalMacros', 'globalGenericMacros', 'macroContextStack'] as $property) {
            $state[$class][$property] = $reflection->getStaticPropertyValue($property);
        }
    }

    return $state;
}

function restoreCarbonMacroState(array $state): void
{
    if (isset($state['factory'])) {
        \Carbon\FactoryImmutable::getDefaultInstance()->setSettings($state['factory']);

        return;
    }

    foreach ($state as $class => $properties) {
        $reflection = new ReflectionClass($class);

        foreach ($properties as $property => $value) {
            $reflection->setStaticPropertyValue($property, $value);
        }
    }
}

it('discovers canonical calendars and normalizes explicit country aliases', function() {
    $regions = Dates::businessRegions();
    $sorted = $regions;
    sort($sorted);
    expect($regions)->toBe($sorted)->toContain('au-vic', 'au-nsw', 'us-national', 'fr-national', 'cn-national');
    expect(Dates::businessHolidays(2026, 'FR'))->toBe(Dates::businessHolidays(2026, 'fr-national'));
    expect(Dates::businessHolidays(2026, 'AU_VIC'))->toBe(Dates::businessHolidays(2026, 'au-vic'));
});

it('calculates regional movable and substitute holidays with signed arithmetic', function() {
    $vic = ['region' => 'au-vic','timezone' => 'Australia/Melbourne'];
    expect(Dates::businessIsDay('2026-03-09', $vic))->toBeFalse();
    expect(Dates::businessIsDay('2026-03-09', ['region' => 'au-nsw']))->toBeTrue();
    expect(Dates::businessAdd('2026-03-06T09:15', 1, $vic))->toBe('2026-03-10T09:15:00.000000+11:00');
    expect(Dates::businessAdd('2026-03-10T09:15', -1, $vic))->toBe('2026-03-06T09:15:00.000000+11:00');
    expect(Dates::businessDiff('2026-03-06', '2026-03-11', $vic))->toBe(2);
    expect(Dates::businessDiff('2026-03-11', '2026-03-06', $vic))->toBe(-2);
    expect(Dates::businessAdd('2026-04-02T09:00', 1, $vic))->toBe('2026-04-07T09:00:00.000000+10:00');
    expect(Dates::businessIsDay('2026-07-03', ['region' => 'us']))->toBeFalse();
    expect(Dates::businessIsDay('2021-12-31', ['region' => 'us']))->toBeFalse();
    expect(Dates::businessHolidaysOn('2021-12-31', 'us')[0]['id'])->toBe('new-year-previous-day');
    expect(Dates::businessAdd('2021-12-30', 1, ['region' => 'us']))->toBe('2022-01-03T00:00:00.000000+00:00');
});

it('localizes names separately from the calendar and preserves holiday collisions', function() {
    expect(Dates::businessHolidaysOn('2026-07-14', 'fr', 'fr-FR'))->toBe([['id' => 'national-day','date' => '2026-07-14','name' => 'Fête nationale']]);
    expect(Dates::businessHolidaysOn('2026-07-14', 'fr', 'fr_FR'))->toBe(Dates::businessHolidaysOn('2026-07-14', 'fr', 'fr'));
    expect(Dates::businessHolidays(2026, 'fr', 'zz-XX'))->toBe(Dates::businessHolidays(2026, 'fr', 'en'));
    expect(Dates::businessHolidaysOn('2026-07-15', 'fr'))->toBe([]);
    expect(array_column(Dates::businessHolidaysOn('2026-12-25', 'au-vic'), 'id'))->toBe(['12-25-and','substitutes-12-25']);
    expect(Dates::businessHolidaysOn('2026-03-09', 'au-vic')[0]['name'])->toBe('2nd-monday-of-march');
    expect(array_column(Dates::businessHolidaysOn('2026-02-17', 'cn'), 'id'))->toContain('chinese-01-0-01');
});

it('applies exclusions inclusions observed IDs and regional extra workdays predictably', function() {
    expect(Dates::businessIsDay('2026-07-14', ['region' => 'fr','observed' => []]))->toBeTrue();
    expect(Dates::businessIsDay('2026-07-14', ['region' => 'fr','observed' => ['christmas']]))->toBeTrue();
    expect(Dates::businessIsDay('2026-07-14', ['region' => 'fr','observed' => ['national-day']]))->toBeFalse();
    expect(Dates::businessIsDay('2026-07-14', ['region' => 'fr','included' => ['2026-07-14']]))->toBeTrue();
    expect(Dates::businessIsDay('2026-07-14', ['region' => 'fr','included' => ['2026-07-14'],'excluded' => ['2026-07-14']]))->toBeFalse();
    expect(Dates::businessIsDay('2026-07-18', ['included' => ['2026-07-18']]))->toBeTrue();
    expect(Dates::businessIsDay('2021-09-18', ['region' => 'cn']))->toBeTrue();
    expect(Dates::businessIsDay('2021-09-18', ['region' => 'cn','excluded' => ['2021-09-18']]))->toBeFalse();
    expect(Dates::businessIsDay('2026-07-14'))->toBeTrue();
    expect(Dates::businessIsDay('2026-07-19', ['weekdays' => [7]]))->toBeTrue();
    expect(Dates::businessIsDay('1800-01-01'))->toBeTrue();
    expect(Dates::businessAdd('2026-07-14', 0, ['region' => 'fr']))->toBe('2026-07-14T00:00:00.000000+00:00');
});

it('uses local dates without changing inputs or global Carbon settings', function() {
    $input = new DateTime('2026-07-13T22:30:00Z');
    $copy = clone $input;
    expect(Dates::businessIsDay($input, ['region' => 'fr','timezone' => 'Europe/Paris']))->toBeFalse();
    expect(Dates::businessIsDay($input, ['region' => 'fr','timezone' => 'UTC']))->toBeTrue();
    expect(Dates::businessHolidaysOn($input, 'fr', 'fr', 'Europe/Paris')[0]['date'])->toBe('2026-07-14');
    expect($input)->toEqual($copy);
    $macros = carbonMacroState();
    $state = [];

    foreach ([Carbon::class, CarbonImmutable::class] as $class) {
        $state[$class] = ['locale' => $class::getLocale(), 'weekend' => $class::getWeekendDays(), 'now' => $class::getTestNow(), 'mixin' => $class::hasMacro('getHolidays')];
    }

    foreach (['au-vic','fr','us','au-nsw','fr'] as $region) {
        Dates::businessAdd('2026-03-06', 1, ['region' => $region]);
    }

    expect(carbonMacroState())->toBe($macros);

    foreach ($state as $class => $before) {
        expect($class::getLocale())->toBe($before['locale']);
        expect($class::getWeekendDays())->toBe($before['weekend']);
        expect($class::getTestNow())->toBe($before['now']);
        expect($class::hasMacro('getHolidays'))->toBe($before['mixin']);
    }
});

it('returns the same calendar under host timezone changes and bounds cache retention', function() {
    $zone = date_default_timezone_get();
    $expected = Dates::businessHolidays(2026, 'fr');

    try {
        foreach (['Pacific/Kiritimati','Pacific/Pago_Pago'] as $timezone) {
            date_default_timezone_set($timezone);

            foreach (Dates::businessRegions() as $region) {
                Dates::businessHolidays(2026, $region);
            }

            expect(Dates::businessHolidays(2026, 'fr'))->toBe($expected);
        }
    } finally {
        date_default_timezone_set($zone);
    }

    $r = new ReflectionClass(BusinessCalendar::class);
    expect(count($r->getStaticPropertyValue('_calendars')))->toBeLessThanOrEqual(32);
});

it('rejects unknown regions traversal invalid options and unsupported regional years', function(Closure $call) {
    expect($call)->toThrow(InvalidArgumentException::class);
})->with([
    fn() => Dates::businessHolidays(2026, '../fr'), fn() => Dates::businessHolidays(2026, 'fr-unknown'), fn() => Dates::businessHolidays(2026, 'xx'), fn() => Dates::businessHolidays(2026, []),
    fn() => Dates::businessHolidays('2026', 'fr'), fn() => Dates::businessHolidays(1900, 'fr'), fn() => Dates::businessHolidays(2100, 'fr'),
    fn() => Dates::businessHolidays(2026, 'fr', '../../fr'), fn() => Dates::businessHolidays(2026, 'fr', str_repeat('a', 65)),
    fn() => Dates::businessIsDay('2026-01-01', ['observed' => []]), fn() => Dates::businessIsDay('2026-01-01', ['region' => 'fr','observed' => ['unknown']]),
    fn() => Dates::businessIsDay('2026-01-01', ['region' => 'fr','observed' => ['regions']]), fn() => Dates::businessIsDay('2026-01-01', ['region' => 'fr','observed' => [1]]),
    fn() => Dates::businessIsDay('2026-01-01', ['region' => 'fr','observed' => array_fill(0, 367, 'christmas')]), fn() => Dates::businessIsDay('2026-01-01', ['included' => ['2026-02-30']]),
    fn() => Dates::businessIsDay('2026-01-01', ['included' => ['tomorrow']]), fn() => Dates::businessIsDay('2026-01-01', ['included' => array_fill(0, 3661, '2026-01-01')]),
    fn() => Dates::businessAdd('1900-12-31', 0, ['region' => 'fr']), fn() => Dates::businessAdd('2099-12-31', 1, ['region' => 'fr']), fn() => Dates::businessDiff('1900-12-31', '1901-01-01', ['region' => 'fr']),
]);

it('coexists with another plugin already using the same Carbon mixin', function() {
    $saved = carbonMacroState();

    try {
        \Cmixin\BusinessDay::enable(CarbonImmutable::class);
        CarbonImmutable::setHolidaysRegion('us-national');
        CarbonImmutable::macro('forestIsolationSentinel', static fn() => 'retained');
        expect(CarbonImmutable::parse('2026-07-03')->isHoliday())->toBeTrue();
        expect(Dates::businessIsDay('2026-07-03', ['region' => 'fr']))->toBeTrue();
        expect(Dates::businessIsDay('2026-07-14', ['region' => 'fr']))->toBeFalse();
        expect(CarbonImmutable::getHolidaysRegion())->toBe('us-national');
        expect(CarbonImmutable::parse('2026-07-03')->isHoliday())->toBeTrue();
        expect(CarbonImmutable::forestIsolationSentinel())->toBe('retained');
    } finally {
        restoreCarbonMacroState($saved);
    }
});

it('applies the businessDays setting under each call\'s own options', function() {
    $settings = Forest::$plugin->getSettings();
    $original = $settings->businessDays;
    $settings->businessDays = ['region' => 'au-vic', 'timezone' => 'Australia/Melbourne'];

    try {
        expect(Dates::businessIsDay('2026-03-09'))->toBeFalse();
        expect(Dates::businessAdd('2026-03-06T09:15', 1))->toBe('2026-03-10T09:15:00.000000+11:00');
        expect(Dates::businessDiff('2026-03-06', '2026-03-11'))->toBe(2);
        // A call's own key replaces the default, and null opts out of the configured region.
        expect(Dates::businessIsDay('2026-03-09', ['region' => 'au-nsw']))->toBeTrue();
        expect(Dates::businessIsDay('2026-03-09', ['region' => null]))->toBeTrue();
    } finally {
        $settings->businessDays = $original;
    }

    expect(Dates::businessIsDay('2026-03-09'))->toBeTrue();

    foreach ([['bogus' => 1], ['region' => 'nowhere'], ['weekdays' => []]] as $invalid) {
        $model = new Settings(['businessDays' => $invalid]);
        expect($model->validate(['businessDays']))->toBeFalse();
        expect($model->getFirstError('businessDays'))->toStartWith('Forest businessDays: ');
    }

    expect((new Settings(['businessDays' => ['region' => 'au-vic']]))->validate(['businessDays']))->toBeTrue();
});


it('drops configured observed holidays when a call picks its own region', function() {
    $settings = \verbb\forest\Forest::$plugin->getSettings();
    $original = $settings->businessDays;
    $settings->businessDays = ['region' => 'fr', 'observed' => ['national-day']];

    try {
        expect(Dates::businessIsDay('2026-07-14'))->toBeFalse();
        expect(Dates::businessIsDay('2026-07-14', ['region' => null]))->toBeTrue();
        expect(Dates::businessIsDay('2026-03-09', ['region' => 'au-nsw']))->toBeTrue();
        expect(Dates::businessIsDay('2026-07-14', ['region' => 'fr', 'observed' => ['christmas']]))->toBeTrue();
    } finally {
        $settings->businessDays = $original;
    }
});
