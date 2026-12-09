# Media URLs

Editors paste video links in many shapes, such as a short `youtu.be` link with a start time, a YouTube Shorts URL, or a private Vimeo link. Before you can show a watch link, an embed or a thumbnail, you need to recognise the provider and pull out the video's ID. Forest's media helpers do that for YouTube and Vimeo URLs entirely from the URL text. They make no network requests, so they can't tell you whether a video exists, is playable or allows embedding. Every media helper works as a function and as a filter.

## Recognise a Video URL

`media_url(url)` returns a map describing a supported video URL, or `null` when it doesn't recognise one. The map has a `provider` (`youtube` or `vimeo`), the video `id`, a `watchUrl`, an `embedUrl` and a `canonicalUrl`.

```twig
{% set video = media_url('https://youtu.be/dQw4w9WgXcQ?t=30') %}
{% set providerNames = {youtube: 'YouTube', vimeo: 'Vimeo'} %}

{% if video %}
    <a href="{{ video.watchUrl }}">Watch on {{ providerNames[video.provider] }}</a>
{% endif %}
```

This prints a link to `https://www.youtube.com/watch?v=dQw4w9WgXcQ` labelled “Watch on YouTube”. The `provider` value is a lowercase key, so the template maps it to the name visitors expect. Checking `video` first means an unsupported URL renders nothing instead of a broken link. Use `video.provider` to decide how to present a video and `video.id` when you need the ID itself.

The ID is always a string. Generated URLs always use the provider's HTTPS hosts. The canonical URL is the same as the normalised watch URL, with tracking parameters, fragments and playback options such as the start time removed. YouTube embed URLs use the privacy-enhanced `www.youtube-nocookie.com` host. A Vimeo unlisted video's access hash is kept in its watch and embed URLs, so anyone you show those links to can view the video.

### Supported URLs

| Provider | URL forms |
| --- | --- |
| YouTube | `youtube.com/watch?v=ID` (or `vi=ID`), `/embed/ID`, `/shorts/ID`, `/live/ID`, `/v/ID` and `/vi/ID` on `youtube.com` with an optional `www`, `m` or `music` subdomain, plus `youtu.be/ID` and `youtube-nocookie.com/embed/ID`. |
| Vimeo | `vimeo.com/ID`, `vimeo.com/ID/HASH`, `player.vimeo.com/video/ID`, channel, group, showcase and album video paths, and unlisted `h=HASH` parameters. |

URLs can include `http://` or `https://`, start with `//`, or leave out the scheme when they begin with a recognised host, such as `youtu.be/ID`. A provider name inside some other hostname is never accepted. URLs from other providers or on unsupported routes return `null`, as do malformed IDs, URLs with credentials or a non-standard port, control characters, and conflicting or repeated identifying parameters. Playlist, channel, showcase and live-event listing URLs without a video ID aren't supported. An empty value returns `null`, while an array or object raises a template error.

## Embed a Video

`media_embed(url, privacy=true)` returns an embed URL for an iframe, or `null` for an unrecognised URL. With privacy enabled, YouTube uses the `youtube-nocookie.com` host and Vimeo adds `dnt=1` (Do Not Track). Pass `false` to use the ordinary YouTube host and leave Vimeo's parameter off. Unlisted Vimeo hashes are kept.

```twig
{% set embed = media_embed('https://vimeo.com/123456789/abcdef1234') %}

{% if embed %}
    <iframe src="{{ embed }}" title="Spring planting day video" allowfullscreen loading="lazy"></iframe>
{% endif %}
```

The iframe's source is `https://player.vimeo.com/video/123456789?h=abcdef1234&dnt=1`. Give each iframe a `title` that names the video, such as the entry title, so screen-reader users can tell several videos apart.

## Show a Thumbnail

A video card usually shows a still image before anyone presses play. `media_thumbnail(url, size='hqdefault')` returns a YouTube thumbnail image URL. The size is one of `default`, `mqdefault`, `hqdefault`, `sddefault` and `maxresdefault`, and any other value is an error. Vimeo and unrecognised URLs return `null`, because Vimeo thumbnails can't be derived from the URL alone.

```twig
{{ media_thumbnail('https://youtu.be/dQw4w9WgXcQ') }}
{# https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg #}

<img src="{{ media_thumbnail('https://vimeo.com/123456789') ?? '/images/video-placeholder.jpg' }}" alt="">
```

The Vimeo link has no thumbnail URL, so the `img` tag falls back to a placeholder image of your own. The empty `alt` suits a thumbnail that sits beside text naming the video. When the thumbnail is the only content of a link, give it alt text that names the video. YouTube doesn't provide every size for every video, and the larger sizes are the most likely to be missing. Forest doesn't check whether an image exists or proxy it, so choose a size you can rely on or provide a fallback image.

## Embed YouTube Live Chat

`youtube_chat(url, domain)` returns the URL for a YouTube live stream's chat, for showing beside the stream on your own site. YouTube requires the hostname of the page that embeds the chat, so pass your public site hostname without a scheme, port or path.

```twig
{% set chat = youtube_chat('https://youtu.be/dQw4w9WgXcQ', 'example.com') %}
{# https://www.youtube.com/live_chat?v=dQw4w9WgXcQ&embed_domain=example.com #}
```

A Vimeo or unrecognised URL returns `null`, and an invalid hostname raises an error.

The URLs these helpers return are ordinary strings, so Twig's normal escaping applies when you print them, including inside `href` and `src` attributes.
