<?php

use verbb\forest\helpers\CssClasses;
use verbb\forest\helpers\Dates;
use verbb\forest\helpers\Html;
use verbb\forest\helpers\Hyphenation;
use verbb\forest\helpers\Media;
use verbb\forest\helpers\Minification;
use verbb\forest\helpers\Numbers;
use verbb\forest\helpers\Obfuscation;
use verbb\forest\helpers\Phone;
use verbb\forest\helpers\Regex;
use verbb\forest\helpers\Strings;
use verbb\forest\helpers\Svg;
use verbb\forest\helpers\TextAnalysis;
use verbb\forest\helpers\Typography;
use verbb\forest\helpers\Units;
use verbb\forest\helpers\Urls;
use Twig\Error\RuntimeError;
use Twig\Markup;
use yii\web\View as YiiView;

it('does not read a YouTube user path as a video', function() {
    expect(Media::url('https://www.youtube.com/user/abcdefghijk'))->toBeNull();
    expect(Media::url('https://www.youtube.com/embed/abcdefghijk')['id'])->toBe('abcdefghijk');
});

it('recognises supported video URL forms and emits fixed HTTPS hosts', function(string $url, string $id) {
    $media = Media::url($url);
    expect($media)->toMatchArray(['provider' => 'youtube', 'id' => $id, 'watchUrl' => 'https://www.youtube.com/watch?v=' . $id, 'embedUrl' => 'https://www.youtube-nocookie.com/embed/' . $id]);
    expect($media['canonicalUrl'])->toBe($media['watchUrl']);
    expect(Media::thumbnail($url))->toBe('https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg');
})->with([
    ['https://youtu.be/dQw4w9WgXcQ?si=tracking', 'dQw4w9WgXcQ'],
    ['http://WWW.YOUTUBE.COM:80/watch?v=dQw4w9WgXcQ&list=ignored#position', 'dQw4w9WgXcQ'],
    ['https://m.youtube.com/shorts/dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
    ['https://youtube.com/live/dQw4w9WgXcQ/', 'dQw4w9WgXcQ'],
    ['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
    ['https://music.youtube.com/watch?v=dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
]);

it('preserves Vimeo unlisted hashes without pretending to know thumbnail URLs', function() {
    $expected = ['provider' => 'vimeo', 'id' => '123456789', 'watchUrl' => 'https://vimeo.com/123456789/abcdef0123', 'embedUrl' => 'https://player.vimeo.com/video/123456789?h=abcdef0123', 'canonicalUrl' => 'https://vimeo.com/123456789/abcdef0123'];
    expect(Media::url('https://vimeo.com/123456789/abcdef0123?share=copy'))->toBe($expected);
    expect(Media::url($expected['embedUrl']))->toBe($expected);
    expect(Media::url('https://vimeo.com/123456789')['embedUrl'])->toBe('https://player.vimeo.com/video/123456789');
    expect(Media::thumbnail($expected['watchUrl']))->toBeNull();
    expect(Media::thumbnail('https://youtu.be/dQw4w9WgXcQ', 'maxresdefault'))->toEndWith('/maxresdefault.jpg');
    expect(fn() => Media::thumbnail('https://vimeo.com/1', 'bad'))->toThrow(InvalidArgumentException::class);
});

it('rejects ambiguous hostile or unsupported media URLs', function(string $url) {
    expect(Media::url($url))->toBeNull();
    expect(Media::thumbnail($url))->toBeNull();
})->with([
    '', 'dQw4w9WgXcQ', 'javascript:alert(1)',
    'https://youtube.com.evil.test/watch?v=dQw4w9WgXcQ',
    'https://youtube.com@evil.test/watch?v=dQw4w9WgXcQ',
    'https://evil@youtube.com/watch?v=dQw4w9WgXcQ',
    'https://youtube.com:4430/watch?v=dQw4w9WgXcQ',
    "https://youtube.com\n/watch?v=dQw4w9WgXcQ",
    'https://youtube.com\\@evil.test/watch?v=dQw4w9WgXcQ',
    'https://youtu.be/short', 'https://youtu.be/dQw4w9WgXcQ/extra',
    'https://youtube.com/watch?v=dQw4w9WgXcQ&v=aaaaaaaaaaa',
    'https://youtube.com/watch?v=%3Cscript%3E',
    'https://youtube.com/playlist?list=anything', 'https://vimeo.com/123abc',
    'https://vimeo.com/123456789/badhash', 'https://player.vimeo.com/video/1?h=bad',
    'https://vimeo.com/123456789/abcdef0123?h=0123456789',
    'https://player.vimeo.com/video/1?h=abcdef0123&h=abcdef0123',
]);

it('recognises older YouTube URL forms and preserves Vimeo privacy hashes', function() {
    foreach (['youtube.com/watch?vi=dQw4w9WgXcQ', '//youtu.be/dQw4w9WgXcQ', 'https://www.youtube.com/v/dQw4w9WgXcQ', 'https://m.youtube.com/?v=dQw4w9WgXcQ'] as $url) {
        expect(\verbb\forest\helpers\Media::url($url)['id'])->toBe('dQw4w9WgXcQ');
    }
    expect(\verbb\forest\helpers\Media::embed('https://vimeo.com/123456789/abcdef1234'))->toBe('https://player.vimeo.com/video/123456789?h=abcdef1234&dnt=1');
    expect(\verbb\forest\helpers\Media::url('https://vimeo.com/showcase/999/video/123456789')['id'])->toBe('123456789');
    expect(\verbb\forest\helpers\Media::url('https://youtube.com.attacker.example/watch?v=dQw4w9WgXcQ'))->toBeNull();
    expect(\verbb\forest\helpers\Media::liveChat('https://youtu.be/dQw4w9WgXcQ', 'EXAMPLE.com'))->toContain('embed_domain=example.com');
    expect(fn() => \verbb\forest\helpers\Media::liveChat('https://youtu.be/dQw4w9WgXcQ', 'example.com&x=y'))->toThrow(InvalidArgumentException::class);
});

it('rejects YouTube playlist and channel live embeds that carry no video ID', function() {
    expect(Media::url('https://www.youtube.com/embed/videoseries?list=PLx0sYbCqOb8TBPRdmBHs5Iftvv9TPboYG'))->toBeNull();
    expect(Media::url('https://www.youtube.com/embed/live_stream?channel=UC4R8DWoMoI7CAwX8_LjQHig'))->toBeNull();
});
