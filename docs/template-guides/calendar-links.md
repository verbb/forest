# Calendar Links

When a page announces an event, visitors often want to add it to their own calendar. `calendar_link(event, provider='google', options=[])` builds an “add to calendar” link for Google, Yahoo, Outlook.com and Microsoft 365, or a downloadable ICS file that most calendar applications can import. Forest builds each link locally from the event details you supply. It doesn't contact any provider or create the event anywhere. The visitor reviews the event and saves it in their own calendar. `calendar_link` is a function only, and returns a URL string, or an ICS data URI when the provider is `ics`.

## Describe the Event

The event is a map with a required `title`, `start` and `end`. You can also add a boolean `allDay`, a `description` string and a `location` string. Any other key is an error. Here's a one-day launch event with links for Google Calendar and an ICS download:

```twig
{% set event = {
    title: 'Launch day',
    start: '2026-10-11',
    end: '2026-10-12',
    allDay: true,
    location: 'Melbourne'
} %}

<a href="{{ calendar_link(event) }}">Add to Google Calendar</a>
<a href="{{ calendar_link(event, 'ics') }}" download="launch.ics">Download calendar event</a>
```

The first link opens Google Calendar with the event filled in, and its URL contains `dates=20261011/20261012` and `text=Launch+day`. The second link's address is a `data:text/calendar` URI containing the event as an ICS file.

### All-Day Events

For an all-day event, set `allDay: true` and give the boundaries as dates. The end is exclusive, so a one-day event on 11 October ends on 12 October, and Forest doesn't add another day. Use `YYYY-MM-DD` strings, or date objects and timestamps set to midnight. Calendar dates are read as dates, so any time-of-day offset is ignored. An all-day end must come after the start.

### Timed Events

For a timed event, give each boundary as a date object or a strict ISO 8601 timestamp with seconds and an explicit `Z` or `±HH:MM` offset, such as `2026-10-11T10:00:00+11:00`. Up to six digits of fractional seconds are accepted, although provider formats use whole seconds. Dates and times must be valid, and there's no relative input or implicit `now` or `today`. A timed event's end may equal its start.

A named timezone on a date object is kept. A start given as a fixed offset is converted to UTC so providers receive a valid timezone, and the end is converted to the start's timezone without changing the instant it represents. Date objects you pass are copied rather than modified.

## Choose a Provider

The provider argument is one of `google`, `yahoo`, `ics`, `webOutlook` (Outlook.com) and `webOffice` (Microsoft 365). An unknown provider is an error. Offering a few providers alongside an ICS download covers most visitors, because provider interfaces and browser handling of data URIs vary.

For Google, Yahoo, Outlook.com and Microsoft 365, `options` is a map of extra query parameters passed to the provider. Each key and value must be a scalar, and a value can also be `null`.

## ICS Downloads

The `ics` provider accepts these options:

- `uid`, a stable identifier for the event, so calendars can recognise the same event when it's imported again.
- `url`, an absolute URL for the event's page.
- `reminder`, a map with a `time` and `description`. The time uses the same strict timestamp format as a timed event.
- `format`, either `uri` (the default), which returns a base64 data URI for an `href`, or `file`, which returns the raw ICS text with CRLF line endings.

`uid` and `url` can't contain whitespace or control characters. In both formats, text is escaped for ICS and long lines are folded at 75 octets without splitting a UTF-8 character.

```twig
{% set download = calendar_link(event, 'ics', {
    uid: 'launch@example.com',
    url: 'https://example.com/events/launch',
    reminder: {time: '2026-10-10T22:00:00Z', description: 'Join the launch'},
    format: 'uri'
}) %}

<a href="{{ download }}" download="launch.ics">Download event</a>
```

The `download` attribute suggests `launch.ics` as the filename when the visitor saves the event.

To serve the ICS file from its own URL instead, use `format: 'file'` in a template that returns nothing else, such as `templates/events/launch.ics.twig`. That template sets the same `event` map as above, then sets the content type with Craft's `header` tag and prints the result with `raw`:

```twig
{% header "Content-Type: text/calendar; charset=utf-8" %}

{{ calendar_link(event, 'ics', {format: 'file'}) | raw }}
```

`raw` is right here because the whole response is the calendar file. Without it, Twig's HTML escaping would turn characters such as `&` and apostrophes in the title into HTML entities and corrupt the file. Don't print the `file` format inside an HTML page.

## Custom Providers

If you need a calendar format Forest doesn't build, the provider argument also accepts a PHP Closure. Forest validates the event first, then calls the Closure with the event map (`title`, `start`, `end`, `allDay`, `description` and `location`, with `start` and `end` as copied `DateTime` objects) and the `options` you passed. The Closure returns the link as a string.

Only an actual Closure is accepted, so Forest never turns a callable name or string from a template into a provider. Define the Closure in trusted PHP configuration, such as a project global in `config/forest.php`, which [Project Extensions](../developers/project-extensions.md#registering-functions-filters-and-tests) explains. A Closure global stays a Closure, so you can pass it straight to `calendar_link`:

```php
<?php
return [
    'globals' => [
        'project_calendar' => static function(array $event, array $options): string {
            return 'https://calendar.example.com/new?' . http_build_query([
                'title' => $event['title'],
                'start' => $event['start']->format('c'),
                'end' => $event['end']->format('c'),
            ]);
        },
    ],
];
```

```twig
<a href="{{ calendar_link(event, project_calendar) }}">Add to our calendar</a>
```

The `calendar.example.com` address is a placeholder for your own calendar service.
