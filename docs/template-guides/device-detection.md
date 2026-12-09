# Device Detection

Sometimes a page can be more helpful when it knows what kind of device a visitor is using, for example by suggesting the mobile app download on a phone or showing iOS-specific installation steps first. Forest's device helpers read a browser's user-agent string, and some request headers, to recognise phones, tablets, operating systems and browsers, while responsive CSS remains the right tool for layout. `device_is`, `device_version` and `device_data` are functions only, and `device_info` works as a function or a filter.

::: warning
Use these results only for optional presentation choices. User agents and headers can be missing or forged, so never base access control on them, and keep every important option available to every visitor.
:::

```twig
{% if device_is('phone') %}
    <p>Get the app for your phone.</p>
{% endif %}

{% set iosVersion = device_is('iPhone') or device_is('iPad') ? device_version('iOS') : null %}

{% if iosVersion %}
    <p>These steps are for iOS {{ iosVersion | replace({'_': '.'}) }}.</p>
{% endif %}
```

With no user agent, each helper reads the current visitor's user agent and device headers from the request. A browser that sends no user agent is treated as having an empty one, so checks return `false` unless a device header says otherwise. A console command or queue job has no request, so every check returns `false` there.

`device_version('iOS')` returns `null` on a Mac. Mobile Detect's `iOS` version pattern also matches the “OS X” in a Mac browser's user agent, and Forest ignores that match rather than returning `X`.

To check a user agent you already have, such as one stored with an order, pass it after the rule:

```twig
{% set ua = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)' %}
{{ device_is('phone', ua) ? 'Phone' : 'Other device' }}
{{ device_version('iOS', ua) }} {# 17_0 #}
```

This iPhone user agent prints “Phone” followed by the iOS version `17_0`. A user agent you pass is checked on its own, so the current request's headers never change its result.

## Check the Device Type

Most device choices come down to whether the visitor is on a phone, a tablet or a particular platform. `device_is(rule, userAgent=null, headers=null)` checks a single rule and returns a boolean. The rule is `mobile`, `tablet` or `phone`, or any detection rule name such as `iOS`, `iPadOS`, `iPad`, `AndroidOS`, `Chrome` or `Safari`. `mobile` is true for phones and tablets, `tablet` for tablets only, and `phone` for a mobile device that isn't a tablet. `mobile`, `tablet` and `phone` must be written in lower case, other rule names match in any case, and an unknown rule returns `false`. The browser rules such as `Chrome` and `Safari` recognise mobile browsers only, so `device_is('Safari')` is `false` for Safari on a Mac. `device_data('rules')` lists every rule available. For a pattern the rules don't cover, use Forest's regex helpers instead, for example `regex_match(device_info().userAgent, '/iPhone/i')`, which returns a match record or `null`.

`device_info(userAgent=null, headers=null)` returns the three flags together as a map, which is handy when a template checks more than one. The map also includes the effective `userAgent`, the normalised `headers` and the `cloudFrontHeaders` names that are recognised.

```twig
{% set device = device_info() %}
<body class="{{ cx({'is-phone': device.phone, 'is-tablet': device.tablet}) }}">
```

On a phone, the body gets the `is-phone` class, and on a tablet `is-tablet`. A desktop browser gets neither.

## Read a Version

`device_version(component, userAgent=null, type='string', headers=null)` returns the version of a component such as `iOS`, `Android` or `Chrome`, or `null` when the user agent doesn't contain one. By default it returns the version as written, keeping separators such as the underscore in `17_0`, which is the better choice when you compare multi-part versions. Set `type` to `'float'` for a number, although floats lose information, such as the difference between 1.10 and 1.1. `device_data('properties')` lists the components you can ask for.

## Request Headers

Some proxies and CDNs identify the device in a request header instead of, or as well as, the user agent. Amazon CloudFront, for example, can send `CloudFront-Is-Mobile-Viewer`. When Forest reads the current visitor, it includes the headers the detection data knows about, CloudFront's among them, so those work without any setup.

When you pass a user agent yourself, you can pass headers too, as a map in the `headers` argument. You can use normal HTTP names or PHP-style `HTTP_` names, and Forest normalises hyphens and case before detection.

```twig
{{ device_is('mobile', 'unknown', {'CloudFront-Is-Mobile-Viewer': 'true'}) ? 'Mobile hint' : 'Standard hint' }}
{# Mobile hint #}
```

CloudFront flags and alternative user-agent headers take precedence over the user agent, which is why this example detects a mobile device even though the user agent is `unknown`.

## Full-Page Caching

A page cached once and shared by everyone, through a static cache or a CDN, shows the first visitor's result to everyone after them. Either vary the cache by device, or render a generic version for the shared cache and leave device-specific content out. Each call uses a fresh detector, so nothing from one visitor is kept for the next.

## Detection Data and Limits

`device_data(kind='rules')` returns the detection data Forest uses, which helps when you're choosing a rule or component name. The kinds are `rules`, `properties`, `phones`, `tablets`, `browsers`, `platforms`, `mobileHeaders`, `uaHeaders` and `cloudFrontHeaders`, each returning an array, and `version`, which returns the version string of the installed detection data. The rules change when that data is updated through Composer, so test against the browsers your audience uses.

The data comes from the Mobile Detect library. Forest uses version 4, or version 2.8 when another plugin on your site needs it, as Agent does. Version 2.8's data is older and has fewer rules, so it can miss newer devices and browsers.

```twig
{{ device_data('rules') | keys | join(', ') }}
```

This prints every rule name `device_is` accepts on your install, including `iOS`, `AndroidOS` and `Chrome`.

The filter form of `device_info` reads a user agent you already have, as in `ua | device_info`. A user agent you pass can be at most 8,192 bytes of UTF-8 text, and headers are a map of at most 64 string values, each at most 8,192 bytes. Invalid types, header names and oversized input raise a template error. A visitor's own user agent or header that breaks these limits is ignored instead, so it can't fail their page. The [Device Download Hints](../user-guides/device-download-hints.md) guide walks through a complete example.
