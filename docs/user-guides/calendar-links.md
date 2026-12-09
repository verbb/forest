# Calendar Links

When you announce an event on your site, an “Add to calendar” link saves visitors from copying the date and location by hand. This guide builds a list of links that add a community garden open day to Google Calendar, Yahoo Calendar, Outlook.com or Microsoft 365, plus a download that works with calendar apps such as Apple Calendar. It then connects the same links to an event entry.

Forest builds each link from the event details in your template. It doesn't send anything to a calendar provider or make any network requests. When a visitor clicks a link, their calendar opens with the event filled in, and they review it before saving.

You'll need Forest installed and access to your site's `templates` folder. The first example writes the event details into the template, so you don't need any sections, fields or entries until the last stage. Craft serves a template in the `templates` folder at the matching URL, so a template saved at `templates/examples/forest-calendar.twig` opens at `/examples/forest-calendar`. Create the `examples` folder if it doesn't exist yet.

## Choose the Event's Dates

Calendars treat all-day events and timed events differently, so decide which one you have first.

An all-day event uses dates without times, and its end date is exclusive. That means the end is the day after the event finishes. This guide's open day runs all day on Saturday 17 October, so its start is `2026-10-17` and its end is `2026-10-18`. If you give the same date for both, Forest raises an error, because an all-day event must end after it starts.

A timed event uses full timestamps with seconds and an explicit offset, so there's no doubt about which timezone you mean. A one-hour garden tour in Melbourne would run from `2026-10-17T10:00:00+11:00` to `2026-10-17T11:00:00+11:00`. Relative values such as “tomorrow” aren't accepted.

## Build the Calendar Links

Create `templates/examples/forest-calendar.twig` and paste in this template:

```twig
{% set event = {
    title: 'Garden Open Day',
    start: '2026-10-17',
    end: '2026-10-18',
    allDay: true,
    description: 'Tour the community garden and meet the volunteers.',
    location: 'Carlton Gardens, Melbourne'
} %}

<p id="add-to-calendar">Add this event to your calendar</p>
<ul aria-labelledby="add-to-calendar">
    <li><a href="{{ calendar_link(event, 'google') }}">Google Calendar</a></li>
    <li><a href="{{ calendar_link(event, 'yahoo') }}">Yahoo Calendar</a></li>
    <li><a href="{{ calendar_link(event, 'webOutlook') }}">Outlook.com</a></li>
    <li><a href="{{ calendar_link(event, 'webOffice') }}">Microsoft 365</a></li>
    <li><a href="{{ calendar_link(event, 'ics') }}" download="garden-open-day.ics">Download calendar file (.ics)</a></li>
</ul>
```

The `event` map holds everything a calendar needs. `title`, `start` and `end` are required, `allDay: true` marks it as an all-day event, and `description` and `location` are optional extras that appear in the visitor's calendar.

Each link calls `calendar_link` with the same event and a different provider. `google`, `yahoo`, `webOutlook` and `webOffice` produce web addresses that open each provider's “new event” screen. The paragraph above the list labels it, so screen-reader users hear what every link in it does. `ics` produces an ICS file, the standard calendar file format, packed into a `data:` address so no separate file is needed. The `download` attribute asks the browser to save it as `garden-open-day.ics`.

Twig's normal HTML escaping stays on for every `href`. You don't need the `raw` filter.

## Inspect Each Link

Visit `/examples/forest-calendar` on your site. You should see a list of five links. Use your browser's developer tools, or right-click a link and copy its address, to inspect each destination.

The Google Calendar address starts with `https://calendar.google.com/calendar/render` and contains `dates=20261017/20261018`, the start and exclusive end of the event, along with the title, description and location. The Yahoo, Outlook and Microsoft 365 addresses carry the same details in each provider's own format.

The download link's address starts with `data:text/calendar` followed by the event encoded in base64. When you download and open the file, or decode it, the event contains these lines among others:

```text
SUMMARY:Garden Open Day
DTSTART;VALUE=DATE:20261017
DURATION:P1D
LOCATION:Carlton Gardens\, Melbourne
```

`DTSTART;VALUE=DATE:20261017` marks an all-day event starting on 17 October, and `DURATION:P1D` makes it last one day. The ICS format escapes the comma in the location with a backslash, and calendar apps show it as a normal comma. Opening the file in a calendar app should offer to add the event to 17 October.

Click one of the provider links while signed in to that calendar. The provider shows the event for you to review, and nothing is saved until you confirm. Provider screens and browser handling of downloaded data addresses vary, so offering both kinds of link gives visitors a choice that works for them.

If Forest reports invalid boundaries, check that the end comes after the start, and that an all-day event uses dates while a timed event uses full timestamps.

## Link to an Event Entry

For a real event, build the map from an entry. This stage assumes an Events section whose entries have two Date fields with the handles `eventStart` and `eventEnd`, set to include a time. Adapt the handles to match your own fields. Put this in the Events section's entry template, where Craft provides the `entry` variable:

```twig
{% if entry.eventStart and entry.eventEnd %}
    {% set event = {
        title: entry.title,
        start: entry.eventStart,
        end: entry.eventEnd,
        location: 'Carlton Gardens, Melbourne'
    } %}

    <ul>
        <li><a href="{{ calendar_link(event) }}">Add to Google Calendar</a></li>
        <li><a href="{{ calendar_link(event, 'ics', {uid: 'event-' ~ entry.id ~ '@example.com'}) }}" download="{{ entry.slug }}.ics">Download calendar file (.ics)</a></li>
    </ul>
{% endif %}
```

Date fields return date objects, which Forest accepts directly and copies rather than changing. Without `allDay`, this is a timed event, so each date keeps its time and timezone. The provider argument defaults to `google`, so the first link doesn't name it. Both fields need a value, because an empty date raises an error, which is why the links sit inside the `{% if %}` check.

The ICS link adds a `uid` option built from the entry's ID. A stable identifier lets a calendar recognise the same event if a visitor downloads it again after you change the time, instead of adding a duplicate. The [Calendar Links](../template-guides/calendar-links.md#ics-downloads) template guide describes the other ICS options, such as a reminder.

If your entry template starts with `{% extends %}`, put this code inside the block your layout prints, such as `{% block content %}`, because a template that extends a layout can only output content from inside its blocks.

Open an event entry on your site and check the links the same way as before. The Google address should contain the entry's start and end times, converted for the provider, and the downloaded file should contain the entry's title as its `SUMMARY`. An entry with either date field empty should show no links at all.
