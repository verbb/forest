# Device Download Hints

A download page can be friendlier when it notices what kind of device a visitor is using. This page shows a short hint for phone visitors, and the iOS version on iPhones, while keeping every download link visible to everyone. The hint is a convenience, so nobody is blocked if the detection gets it wrong.

## What a User Agent Tells You

You'll need Forest installed and access to your site's `templates` folder. The example uses a fixed iPhone user agent, so the result is the same whichever browser you use to view it. You don't need any sections, fields or entries. Craft serves a template in the `templates` folder at a URL matching its path, so the template below opens at `/download-hints`.

A user agent is a line of text that a browser sends with every request to describe itself, such as “Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)…”. Forest reads that text to recognise phones, tablets and operating systems. Browsers write user agents in many ways, and anyone can change theirs, so treat the result as a helpful guess.

## Build the Download Hints

Create a file called `templates/download-hints.twig` and paste in this template:

```twig
{% set ua = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1' %}
{% set device = device_info(ua) %}

<p>{{ device.phone ? 'Phone download suggested' : 'Choose a download' }}</p>

{% if device_is('iOS', ua) %}
    <p>iOS version: {{ device_version('iOS', ua) }}</p>
{% endif %}

<a href="/downloads/mobile">Mobile instructions</a>
<a href="/downloads/desktop">Desktop instructions</a>
```

Here's what each part does:

- `ua` holds a sample iPhone user agent. Later you'll remove it so Forest reads the visitor's real one.
- `device_info(ua)` returns a map of flags. `device.mobile` is true for phones and tablets, `device.tablet` for tablets only, and `device.phone` for mobile devices that aren't tablets.
- The first paragraph shows the phone hint when `device.phone` is true, and a neutral prompt otherwise.
- `device_is('iOS', ua)` checks for Apple's iOS, and `device_version('iOS', ua)` reads its version.
- Both links always appear. The paths are placeholders for your own download pages.

## Check the iPhone Result

Visit `/download-hints` on your site. You should see:

```text
Phone download suggested
iOS version: 17_0
Mobile instructions Desktop instructions
```

The version is `17_0` rather than `17.0` because that's how the user agent writes it. Forest returns the version as written, which keeps multi-part versions such as `17_4_1` intact. If you need a number for comparison, `device_version('iOS', ua, 'float')` returns one, although floats can't tell `1.10` from `1.1`.

## Check Other Devices

Before relying on the hint, try a couple of other user agents by changing the first line.

Set `ua` to an empty string, `''`. Every flag is false, so the page shows “Choose a download” and no iOS version. This is what happens when a browser or bot sends no user agent.

Then try an iPad user agent, such as `'Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1'`. A tablet doesn't count as a phone, so the page shows “Choose a download”. The iOS version line can still appear, because that check doesn't depend on the phone flag. If tablets deserve their own hint, add a branch that checks `device.tablet`.

Test with the real browsers your audience uses too. Device detection is a set of patterns, and new devices sometimes appear before the patterns recognise them. The [Device Detection](../template-guides/device-detection.md) template guide lists the rules `device_is` accepts, such as `AndroidOS` and `Chrome`, and explains how Forest reads request headers.

## Use the Current Visitor

When the results look right, delete the first line and leave `ua` out of each call, so Forest reads the visitor's own user agent:

```twig
{% set device = device_info() %}
<p>{{ device.phone ? 'Phone download suggested' : 'Choose a download' }}</p>

{% if device_is('iOS') %}
    <p>iOS version: {{ device_version('iOS') }}</p>
{% endif %}

<a href="/downloads/mobile">Mobile instructions</a>
<a href="/downloads/desktop">Desktop instructions</a>
```

A browser that sends no user agent gets the generic prompt. Forest also reads the device headers that CDNs such as CloudFront add, so they work without any setup. Because visitors can change their user agent, keep every important choice available on the page. Use CSS for responsive layout, and use logins and permissions, never device detection, for access decisions.

If the page is cached, a hint rendered for the first visitor would be shown to everyone after them. Either vary the cache by device, or render a generic version for the shared cache and leave the hint out. Open the page on a phone and on a desktop browser to confirm each one sees its own hint.
