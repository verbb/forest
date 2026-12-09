# Video Cards and Display Fallbacks

A card that links to a video should still read well when an editor leaves the title empty or pastes a link Forest can't recognise. You'll build a small card that links to a YouTube or Vimeo video, shows a short view count such as “1.2K views”, and falls back to sensible text for empty values. It uses `media_url` to recognise the video link, `number_compact` to shorten the view count, `tailwind_merge` to combine the card's default classes with an override, and the `???` operator to supply a fallback for empty values.

## What the Card Needs

You'll need Forest installed and access to your site's `templates` folder. The card's styling uses Tailwind utility class names, but the template works whether or not your site loads Tailwind. Without it, the classes have no visual effect.

The example uses fixed data written into the template, so you don't need to create fields first. A later section shows how to connect it to an entry. Craft serves a template in the `templates` folder at a URL matching its path, so the template below opens at `/video-card`.

## Build the Card

Create a file called `templates/video-card.twig` and paste in this template:

```twig
{% set item = {title: '', url: 'https://youtu.be/dQw4w9WgXcQ?t=30', views: 1234} %}
{% set extraClasses = 'p-4' %}
{% set providers = {youtube: 'YouTube', vimeo: 'Vimeo'} %}
{% set video = media_url(item.url) %}

{% if video %}
    <article class="{{ tailwind_merge('p-2 rounded border', extraClasses) }}">
        <h2>{{ item.title ??? 'Watch this video' }}</h2>
        <a href="{{ video.watchUrl }}">Watch on {{ providers[video.provider] }}</a>
        <p>{{ item.views | number_compact }} views</p>
    </article>
{% endif %}
```

The `item` map stands in for your content. It has an empty title, a short YouTube link with a start time, and a view count. `extraClasses` stands in for classes a page might pass when it includes the card, and `providers` maps Forest's provider names to the way each brand writes its name. Here's how the template uses them:

- `media_url(item.url)` reads the link and returns details about the video, including its `provider` (`youtube`) and a clean `watchUrl`. For a link it doesn't recognise, it returns `null`, so the `{% if video %}` check skips the whole card instead of rendering a broken one.
- `tailwind_merge('p-2 rounded border', extraClasses)` combines the card's default classes with the override. Both `p-2` and `p-4` set padding, so the later `p-4` wins and `p-2` is removed, while `rounded` and `border` stay.
- `item.title ??? 'Watch this video'` prints the title when it has content and the fallback text when it's empty. Twig's own `??` operator wouldn't help here, because it only falls back for missing or `null` values, and an empty string is neither. The [Empty Coalescing](../template-guides/empty-coalescing.md) guide lists which values count as empty.
- `providers[video.provider]` turns `youtube` into “YouTube” for the link label.
- `item.views | number_compact` turns `1234` into a short label.

## Check the Card Markup

Visit `/video-card` on your site and view the page source. The card should look like this:

```html
<article class="rounded border p-4">
    <h2>Watch this video</h2>
    <a href="https://www.youtube.com/watch?v=dQw4w9WgXcQ">Watch on YouTube</a>
    <p>1.2K views</p>
</article>
```

The class list is `rounded border p-4`, with the conflicting `p-2` removed. The heading uses the fallback because the title is empty. The link points to the standard watch address, without the `?t=30` start time from the original link. The view count reads `1.2K views`. `number_compact` formats for your site's language, so a French site would show `1,2 k` instead.

Now try a few changes to see the fallbacks at work:

- Set `title` to `'Launch recap'`. The heading shows the title instead of the fallback.
- Set `views` to `0`. The card shows `0 views`, because `???` and `number_compact` both treat zero as a real value.
- Set `url` to `'https://example.com/video'`. `media_url` doesn't recognise it, so nothing renders at all.

## Fill the Card From an Entry

To show an entry's video, replace the `item` map with values from the entry. This example assumes fields with the handles `videoUrl` (a Plain Text field holding the video link) and `videoViews` (a Number field), and goes in the entry template where Craft provides the `entry` variable. Adapt the handles to match your own fields:

```twig
{% set item = {title: entry.title, url: entry.videoUrl, views: entry.videoViews ?? 0} %}
```

`number_compact` only accepts numbers, so store the view count in a Number field. If the count comes from text, such as `'1200'`, convert it to a number first, for example with `item.views + 0`. The `?? 0` covers an empty Number field, which returns `null`.

If your entry template starts with `{% extends %}`, put the card inside the block your layout prints, such as `{% block content %}`, because a template that extends a layout can only output content from inside its blocks. Open an entry with a YouTube or Vimeo link and check the card in the page source again. An entry whose link field is empty or holds another kind of address should show no card.

## Embed the Video Instead

If you'd rather play the video on the page, use `video.embedUrl` as the source of an iframe. It uses YouTube's privacy-enhanced `youtube-nocookie.com` host. Give the iframe a `title` that describes the video for screen-reader users:

```twig
<iframe src="{{ video.embedUrl }}" title="{{ item.title ??? 'Product launch video' }}" allowfullscreen></iframe>
```

`media_url` works from the address alone and makes no request to the provider, so it can't confirm that a video exists, allows embedding or has a particular thumbnail size. Check a new link by opening it in the card once before you publish.
