<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

class Media
{
    // Static Methods
    // =========================================================================

    public static function url(mixed $url): ?array
    {
        $url = Values::text($url, 'url');

        if (str_starts_with($url, '//')) {
            $url = 'https:' . $url;
        } elseif (preg_match('~^(?:www\.|m\.|music\.|player\.)?(?:youtube\.com|youtube-nocookie\.com|youtu\.be|vimeo\.com)/~i', $url)) {
            $url = 'https://' . $url;
        }

        if (preg_match('/[\x00-\x20\x7F\\\\]/', $url) || !preg_match('~^https?://~i', $url)) {
            return null;
        }

        $parts = parse_url($url);

        if (!$parts || isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && $parts['port'] !== (strtolower($parts['scheme']) === 'https' ? 443 : 80))) {
            return null;
        }

        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '/';
        $query = [];

        foreach (explode('&', $parts['query'] ?? '') as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $key = rawurldecode($key);

            if (in_array($key, ['v', 'vi', 'h'], true)) {
                if (isset($query[$key])) {
                    return null;
                }

                $query[$key] = rawurldecode($value);
            }
        }

        $id = null;

        if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com', 'youtu.be', 'www.youtu.be'], true)) {
            if (isset($query['v'], $query['vi']) && $query['v'] !== $query['vi']) {
                return null;
            }

            if (in_array($host, ['youtu.be', 'www.youtu.be'], true)) {
                $id = preg_match('~^/([a-zA-Z0-9_-]{11})/?$~D', $path, $match) ? $match[1] : null;
            } elseif (in_array($path, ['/watch', '/'], true) && !str_contains($host, 'nocookie')) {
                $id = $query['v'] ?? $query['vi'] ?? null;
            } elseif (preg_match('~^/(?:embed|shorts|live|v|vi)/([^/]+)/?$~D', $path, $match)) {
                $id = $match[1];
            }

            // `videoseries` and `live_stream` are YouTube's playlist and channel live embeds, not video IDs.
            if (!is_string($id) || !preg_match('/^[a-zA-Z0-9_-]{11}$/D', $id) || in_array($id, ['videoseries', 'live_stream'], true)) {
                return null;
            }

            $watch = 'https://www.youtube.com/watch?v=' . $id;

            return ['provider' => 'youtube', 'id' => $id, 'watchUrl' => $watch, 'embedUrl' => 'https://www.youtube-nocookie.com/embed/' . $id, 'canonicalUrl' => $watch];
        }

        if (in_array($host, ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'], true)) {
            $pattern = $host === 'player.vimeo.com' ? '~^/video/([1-9][0-9]{0,11})/?$~D' : '~^/(?:channels/[^/]+/|groups/[^/]+/videos/|showcase/[0-9]+/video/|album/[0-9]+/video/)?([1-9][0-9]{0,11})(?:/([a-fA-F0-9]{10}))?/?$~D';

            if (!preg_match($pattern, $path, $match)) {
                return null;
            }

            $id = $match[1];
            $hash = $match[2] ?? $query['h'] ?? null;

            if ($hash !== null && (!preg_match('/^[a-fA-F0-9]{10}$/D', $hash) || (isset($match[2], $query['h']) && $match[2] !== $query['h']))) {
                return null;
            }

            $watch = 'https://vimeo.com/' . $id . ($hash !== null ? '/' . $hash : '');

            return ['provider' => 'vimeo', 'id' => $id, 'watchUrl' => $watch, 'embedUrl' => 'https://player.vimeo.com/video/' . $id . ($hash !== null ? '?h=' . $hash : ''), 'canonicalUrl' => $watch];
        }

        return null;
    }

    public static function embed(mixed $url, mixed $privacy = true): ?string
    {
        if (!is_bool($privacy)) {
            throw new InvalidArgumentException("parameter 'privacy' must be a boolean.");
        }

        $media = self::url($url);

        if ($media === null) {
            return null;
        }

        if ($media['provider'] === 'youtube') {
            return 'https://www.youtube' . ($privacy ? '-nocookie' : '') . '.com/embed/' . $media['id'];
        }

        return $privacy ? Urls::query($media['embedUrl'], ['dnt' => '1']) : $media['embedUrl'];
    }

    public static function liveChat(mixed $url, mixed $domain): ?string
    {
        $domain = Values::string($domain, 'domain');

        if (!preg_match('/^(?:[a-zA-Z0-9](?:[a-zA-Z0-9-]*[a-zA-Z0-9])?\.)*[a-zA-Z0-9](?:[a-zA-Z0-9-]*[a-zA-Z0-9])?$/D', $domain)) {
            throw new InvalidArgumentException("parameter 'domain' must be a hostname without scheme, port or path.");
        }

        $media = self::url($url);

        return ($media['provider'] ?? null) === 'youtube' ? 'https://www.youtube.com/live_chat?v=' . $media['id'] . '&embed_domain=' . strtolower($domain) : null;
    }

    public static function thumbnail(mixed $url, mixed $size = 'hqdefault'): ?string
    {
        if (!in_array($size, ['default', 'mqdefault', 'hqdefault', 'sddefault', 'maxresdefault'], true)) {
            throw new InvalidArgumentException("parameter 'size' must be default, mqdefault, hqdefault, sddefault or maxresdefault.");
        }

        $media = self::url($url);

        return ($media['provider'] ?? null) === 'youtube' ? 'https://i.ytimg.com/vi/' . $media['id'] . '/' . $size . '.jpg' : null;
    }
}
