<?php

use verbb\forest\helpers\Html;
use verbb\forest\helpers\Obfuscation;
use verbb\forest\helpers\Regex;
use verbb\forest\helpers\Svg;
use verbb\forest\helpers\Typography;
use verbb\forest\helpers\Urls;
use verbb\forest\web\twig\Extension;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

it('generates deterministic links for every approved calendar provider without mutating dates', function(string $provider, string $prefix) {
    $start = new DateTimeImmutable('2026-10-11 09:00:00', new DateTimeZone('Australia/Melbourne'));
    $end = new DateTime('2026-10-10T23:00:00Z');
    $event = ['title' => 'Meeting & notes', 'start' => $start, 'end' => $end, 'description' => 'Bring notes', 'location' => 'Room 1'];
    $link = Urls::calendarLink($event, $provider);
    expect($link)->toStartWith($prefix);
    expect(Urls::calendarLink($event, $provider))->toBe($link);
    expect($start->format('c'))->toBe('2026-10-11T09:00:00+11:00');
    expect($end->format('c'))->toBe('2026-10-10T23:00:00+00:00');
    if ($provider === 'ics') {
        $ics = base64_decode(explode(',', $link, 2)[1]);
        expect($ics)->toContain('DTSTART:20261010T220000Z', 'DTEND:20261010T230000Z', 'SUMMARY:Meeting & notes');
    }
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ calendar_link(event, provider)|raw }}|{{ forest.calendar_link(event, provider)|raw }}')->render(compact('event', 'provider')))->toBe($link . '|' . $link);
})->with([
    ['google', 'https://calendar.google.com/'], ['yahoo', 'https://calendar.yahoo.com/'],
    ['ics', 'data:text/calendar;'], ['webOutlook', 'https://outlook.live.com/'], ['webOffice', 'https://outlook.office.com/'],
]);

it('uses exclusive all-day ends and explicit timezone-aware instants', function() {
    $event = ['title' => 'Day', 'start' => '2026-10-11', 'end' => '2026-10-12', 'allDay' => true];
    expect(Urls::calendarLink($event))->toContain('dates=20261011/20261012');
    expect(Urls::calendarLink($event, 'yahoo'))->toContain('ST=20261011', 'ET=20261012', 'DUR=allday');
    expect(Urls::calendarLink($event, 'webOutlook'))->toContain('startdt=2026-10-11', 'enddt=2026-10-12', 'allday=true');
    expect(base64_decode(explode(',', Urls::calendarLink($event, 'ics'), 2)[1]))->toContain('DURATION:P1D');
    $event = ['title' => 'Timed', 'start' => '2026-10-11T09:00:00+11:00', 'end' => '2026-10-11T10:00:00+11:00'];
    expect(Urls::calendarLink($event))->toContain('dates=20261010T220000/20261010T230000', 'ctz=UTC');
});

it('rejects implicit dates invalid intervals unknown event fields and unsupported providers', function() {
    $event = ['title' => 'Test', 'start' => '2026-10-11T09:00:00Z', 'end' => '2026-10-11T10:00:00Z'];
    foreach (['today', '2026-10-11T09:00:00', '2026-02-30T09:00:00Z', '2026-10-11T25:00:00Z'] as $start) {
        expect(fn() => Urls::calendarLink(array_replace($event, ['start' => $start])))->toThrow(InvalidArgumentException::class, 'event.start');
    }
    expect(Urls::calendarLink(array_replace($event, ['end' => $event['start']])))->toContain('dates=20261011T090000/20261011T090000');
    expect(fn() => Urls::calendarLink(array_replace($event, ['end' => '2026-10-11T08:00:00Z'])))->toThrow(InvalidArgumentException::class, 'event.end');
    expect(fn() => Urls::calendarLink($event, 'unknown'))->toThrow(InvalidArgumentException::class, 'provider');
    expect(fn() => Urls::calendarLink($event + ['formatter' => 'x']))->toThrow(InvalidArgumentException::class, 'event');
    expect(fn() => Urls::calendarLink(['title' => 'Missing']))->toThrow(InvalidArgumentException::class, 'event.start');
    expect(fn() => Urls::calendarLink($event + ['allDay' => true]))->toThrow(InvalidArgumentException::class, 'midnight');
    expect(fn() => Urls::calendarLink($event + ['allDay' => null]))->toThrow(InvalidArgumentException::class, 'allDay');
});

it('emits typed all-day dates and correctly escaped folded ICS text', function() {
    $event = ['title' => str_repeat('🌲é', 30) . "\\notes, a;b\r\nNEXT:field", 'start' => '2026-10-11', 'end' => '2026-10-13', 'allDay' => true, 'location' => 'Room\\north'];
    $ics = base64_decode(explode(',', Urls::calendarLink($event, 'ics'), 2)[1], true);
    expect($ics)->toEndWith("END:VCALENDAR\r\n");
    foreach (explode("\r\n", $ics) as $line) {
        expect(strlen($line))->toBeLessThanOrEqual(75);
        expect(mb_check_encoding($line, 'UTF-8'))->toBeTrue();
    }
    $unfolded = str_replace("\r\n ", '', $ics);
    expect($unfolded)->toContain('DTSTART;VALUE=DATE:20261011', 'DTSTAMP:20261011T000000Z', 'DURATION:P2D', 'LOCATION:Room\\\\north');
    expect($unfolded)->toContain(str_repeat('🌲é', 30) . '\\\\notes\, a\;b\nNEXT:field');
    expect($unfolded)->not->toContain("\r\nNEXT:", 'DTEND:');
});

it('applies calendar provider options and returns equivalent raw folded ICS output', function() {
    $event = ['title' => 'Launch', 'start' => '2026-10-11', 'end' => '2026-10-12', 'allDay' => true];
    expect(Urls::calendarLink($event, 'google', ['color' => 'blue']))->toContain('color=blue');
    $options = ['uid' => 'launch@example.com', 'url' => 'https://example.com/event', 'reminder' => ['time' => '2026-10-10T22:00:00Z', 'description' => "Bring, notes\r\nX-FAKE:yes"], 'format' => 'file'];
    $ics = Urls::calendarLink($event, 'ics', $options);
    expect($ics)->toContain('UID:launch@example.com', 'URL;VALUE=URI:https://example.com/event', 'BEGIN:VALARM', 'TRIGGER;VALUE=DATE-TIME:20261010T220000Z', 'DESCRIPTION:Bring\, notes\nX-FAKE:yes', 'DTSTART;VALUE=DATE:20261011');
    expect($ics)->not->toContain("\r\nX-FAKE:");
    expect($ics)->toEndWith("END:VCALENDAR\r\n");
    $uri = Urls::calendarLink($event, 'ics', array_replace($options, ['format' => 'uri']));
    expect(base64_decode(explode(',', $uri, 2)[1], true))->toBe($ics);
    expect(Urls::calendarLink($event, fn($data, $options) => $data['title'] . ':' . $options['suffix'], ['suffix' => 'custom']))->toBe('Launch:custom');
    foreach ([['uid' => "safe\r\nBAD:yes"], ['url' => "https://example.com\nBAD:yes"], ['format' => 'other'], ['reminder' => ['unknown' => true]]] as $bad) {
        expect(fn() => Urls::calendarLink($event, 'ics', $bad))->toThrow(InvalidArgumentException::class);
    }
});

it('escapes calendar links and keeps all-day ends exclusive in Twig', function() {
    $twig = Craft::$app->getView()->createTwig();
    $template = "{% set event = {title: 'Launch day', start: '2026-10-11', end: '2026-10-12', allDay: true, description: 'Meet the team', location: 'Melbourne'} %}{{ forest.calendar_link(event, 'google') }}|{{ forest.calendar_link(event, 'ics') }}";
    $output = $twig->createTemplate($template)->render();
    expect($output)->toContain('dates=20261011/20261012', 'text=Launch+day', '&amp;dates=', 'Melbourne', 'data:text/calendar;');
    expect(base64_decode(explode('base64,', $output)[1]))->toContain('DURATION:P1D', 'SUMMARY:Launch day', 'LOCATION:Melbourne');
});

it('sends Google a UTC zone for timed events written with Z', function() {
    foreach (['2026-10-11T10:00:00Z', '2026-10-11T10:00:00+00:00'] as $start) {
        $link = Urls::calendarLink(['title' => 'x', 'start' => $start, 'end' => '2026-10-11T11:00:00Z'], 'google');
        expect($link)->toContain('ctz=UTC')->toContain('dates=20261011T100000/20261011T110000');
    }
});
