<?php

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

it('returns scalar URI components and applies immutable normalized component changes', function() {
    expect(Urls::parts('https://user:pass@EXAMPLE.com:8443/a%2Fb?q=1#part'))->toBe(['scheme' => 'https', 'user' => 'user', 'password' => 'pass', 'host' => 'example.com', 'port' => 8443, 'path' => '/a%2Fb', 'query' => 'q=1', 'fragment' => 'part']);
    expect(Urls::parts('../relative?')['query'])->toBe('');
    expect(Urls::parts('../relative')['query'])->toBeNull();
    expect(Urls::parts('')['path'])->toBe('');
    expect(Urls::parts('https://münich.example/')['host'])->toBe('xn--mnich-kva.example');
    expect(Urls::with('https://example.com/a%2Fb?q=1#part', ['query' => null, 'fragment' => 'new']))->toBe('https://example.com/a%2Fb#new');
    expect(Urls::with('https://example.com/a', ['scheme' => null, 'host' => null, 'path' => 'relative']))->toBe('relative');
    expect(Urls::with('/a', ['path' => null]))->toBe('');
    expect(Urls::with('/a', ['query' => '']))->toBe('/a?');
    expect(fn() => Urls::with('/a', ['unknown' => 'x']))->toThrow(InvalidArgumentException::class, 'unknown');
    expect(fn() => Urls::with('/a', ['port' => '80']))->toThrow(InvalidArgumentException::class, 'port');
    expect(fn() => Urls::parts('http://[broken'))->toThrow(InvalidArgumentException::class, 'uri');
});

it('resolves relative references against absolute bases with shared Twig forms', function() {
    expect(Urls::resolve('https://example.com/a/b?old=1', '../c?new=1'))->toBe('https://example.com/c?new=1');
    expect(Urls::resolve('https://example.com/a/', '//other.example/b'))->toBe('https://other.example/b');
    expect(Urls::resolve('https://example.com/a%2Fb', '#c'))->toBe('https://example.com/a%2Fb#c');
    expect(fn() => Urls::resolve('/relative', 'child'))->toThrow(InvalidArgumentException::class, 'absolute');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ uri_parts(uri).host }}|{{ uri|uri_with({fragment: "x"}) }}|{{ forest.uri_resolve(uri, "/b") }}')->render(['uri' => 'https://example.com/a']))->toBe('example.com|https://example.com/a#x|https://example.com/b');
    expect(fn() => $twig->createTemplate('{{ uri_parts(uri) }}')->render(['uri' => []]))->toThrow(RuntimeError::class, 'Forest uri_parts');
});

it('preserves ordered query pairs including repeated bracket and empty keys', function() {
    $pairs = [['a', '1'], ['a', '2'], ['x[]', ''], ['', 'v'], ['plus', '+ x']];
    expect(Urls::queryPairs('a=1&a=2&x%5B%5D=&=v&plus=+%20x'))->toBe($pairs);
    expect(Urls::queryString($pairs))->toBe('a=1&a=2&x%5B%5D=&=v&plus=%2B%20x');
    expect(Urls::queryPairs('flag&x='))->toBe([['flag', ''], ['x', '']]);
    expect(Urls::queryPairs(''))->toBe([]);
    expect(Urls::queryString([]))->toBe('');
    expect(Urls::query('/p?a=1&b=2&a=3&c=4#end', ['a' => ['x', 'y'], 'b' => null, 'd' => 5]))->toBe('/p?a=x&a=y&c=4&d=5#end');
    expect(Urls::query('/p?', []))->toBe('/p?');
    expect(Urls::query('/p?a=1', ['a' => []]))->toBe('/p');
    expect(Urls::query('/p?0=a&b=c&0=d', [0 => 'e']))->toBe('/p?0=e&b=c');
    expect(fn() => Urls::queryPairs('x=%XY'))->toThrow(InvalidArgumentException::class, 'percent');
    expect(fn() => Urls::queryString([['x']]))->toThrow(InvalidArgumentException::class, 'two-item');
    expect(fn() => Urls::query('/p', ['a' => [['nested']]]))->toThrow(InvalidArgumentException::class, 'scalars');
});

it('joins and inspects lexical POSIX paths without filesystem access', function() {
    expect(Urls::pathParts('/a/archive.tar.gz'))->toBe(['basename' => 'archive.tar.gz', 'dirname' => '/a', 'extension' => 'gz', 'stem' => 'archive.tar']);
    expect(Urls::pathParts('file')['dirname'])->toBe('.');
    expect(Urls::pathParts('file')['extension'])->toBe('');
    expect(Urls::pathJoin('/a/', './b', '../c'))->toBe('/a/c');
    expect(Urls::pathJoin('a', '../../b'))->toBe('../b');
    expect(Urls::pathJoin('..', '..', 'a'))->toBe('../../a');
    expect(Urls::pathJoin('a', '..'))->toBe('.');
    expect(Urls::pathJoin('/', 'a', '..'))->toBe('/');
    expect(Urls::pathJoin('', ''))->toBe('');
    expect(Urls::pathJoin('a', '/b/'))->toBe('a/b');
    expect(fn() => Urls::pathJoin('/', '..'))->toThrow(InvalidArgumentException::class, 'absolute root');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ path_join("a", "b", "../c") }}|{{ forest.path_join("a", "b") }}|{{ "/p?a=1"|uri_query({a: 2}) }}|{{ query_string([["x", "a b"]]) }}')->render())->toBe('a/c|a/b|/p?a=2|x=a%20b');
});

it('keeps untouched query pairs byte for byte', function(string $uri, array $changes, string $expected) {
    expect(Urls::query($uri, $changes))->toBe($expected);
})->with([
    ['https://x.test/?q=a+b', ['page' => 2], 'https://x.test/?q=a+b&page=2'],
    ['https://x.test/?flag&x=1', ['y' => 1], 'https://x.test/?flag&x=1&y=1'],
    ['https://x.test/?a[]=1&b=2', ['b' => 3], 'https://x.test/?a[]=1&b=3'],
    ['https://x.test/?a=1&b=2&a=3', ['a' => 9], 'https://x.test/?a=9&b=2'],
    ['https://x.test/?a=1&b=2', ['a' => null], 'https://x.test/?b=2'],
    ['https://x.test/?a=1', ['a' => null], 'https://x.test/'],
    ['https://x.test/?q=a%20b', ['r' => 'c d'], 'https://x.test/?q=a%20b&r=c%20d'],
    ['https://x.test/?a=1#top', ['b' => 2], 'https://x.test/?a=1&b=2#top'],
    ['/path', ['b' => 2], '/path?b=2'],
]);

it('edits URL paths without losing authority or query and parses PHP query structures', function() {
    expect(Urls::pathEdit('https://user:pass@example.com:8443/a/photo.jpg?x=1#caption', ['extension' => 'webp', 'directory' => '/b', 'suffix' => '-small']))->toBe('https://user:pass@example.com:8443/b/photo-small.webp?x=1#caption');
    expect(Urls::pathEdit('photo.jpg', ['extension' => '']))->toBe('photo');
    expect(Urls::pathEdit('/photo', ['suffix' => '-small']))->toBe('/photo-small');
    expect(Urls::queryParse('a[]=1&a[]=2&person[name]=Ada+Lovelace&x=first&x=last&a.b=c'))->toBe(['a' => ['1', '2'], 'person' => ['name' => 'Ada Lovelace'], 'x' => 'last', 'a_b' => 'c']);
    expect(fn() => Urls::pathEdit('/a.jpg', ['suffix' => '?override']))->toThrow(InvalidArgumentException::class);
});

it('reads dotfiles the way PHP does and refuses file edits on paths without a file name', function() {
    expect(Urls::pathParts('/site/.htaccess'))->toBe(['basename' => '.htaccess', 'dirname' => '/site', 'extension' => 'htaccess', 'stem' => '']);
    expect(Urls::pathEdit('/uploads/.env', ['suffix' => '-x']))->toBe('/uploads/.env-x');
    expect(Urls::pathEdit('/a/.htaccess', ['extension' => 'bak']))->toBe('/a/.htaccess.bak');
    expect(fn() => Urls::pathEdit('https://example.com', ['extension' => 'webp']))->toThrow(InvalidArgumentException::class, 'file name');
    expect(fn() => Urls::pathEdit('https://example.com/blog/', ['extension' => 'html']))->toThrow(InvalidArgumentException::class, 'file name');
});

it('decodes URL text like a query value and replaces invalid bytes', function() {
    expect(Urls::decode('caf%C3%A9%20menu'))->toBe('café menu');
    expect(Urls::decode('red+shoes%2Bsocks'))->toBe('red shoes+socks');
    expect(Urls::decode('%FFa'))->toBe("\u{FFFD}a");
    expect(Urls::decode('100%'))->toBe('100%');
    expect(Urls::decode(null))->toBe('');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate("{{ 'a b&c'|url_encode|url_decode }}|{{ url_decode('%3Cb%3E') }}")->render())->toBe('a b&amp;c|&lt;b&gt;');
    expect(fn() => Urls::decode([]))->toThrow(InvalidArgumentException::class, 'text');
});

it('links web and email addresses in escaped plain text', function() {
    expect((string)Urls::linkify('See https://example.com/a_(b). Or www.verbb.io, mail hi@verbb.io! <b> (https://x.org/p)'))
        ->toBe('See <a href="https://example.com/a_(b)">https://example.com/a_(b)</a>. Or <a href="https://www.verbb.io">www.verbb.io</a>, mail <a href="mailto:hi@verbb.io">hi@verbb.io</a>! &lt;b&gt; (<a href="https://x.org/p">https://x.org/p</a>)');
    expect((string)Urls::linkify('Go to “https://verbb.io/a?b=1&c=2”…'))->toBe('Go to “<a href="https://verbb.io/a?b=1&amp;c=2">https://verbb.io/a?b=1&amp;c=2</a>”…');
    expect((string)Urls::linkify('a https://x.io b', ['rel' => 'nofollow', 'class' => 'link']))->toBe('a <a href="https://x.io" class="link" rel="nofollow">https://x.io</a> b');
    expect((string)Urls::linkify('one.com two@x.io https://a.io https://b.io', [], 2))->toBe('one.com <a href="mailto:two@x.io">two@x.io</a> <a href="https://a.io">https://a.io</a> https://b.io');
    // Only http, https and www addresses are linked, and nothing is linked inside another address.
    expect((string)Urls::linkify('javascript:alert(1) ftp://x.io user@www.example.com https://user@example.com'))
        ->toBe('javascript:alert(1) ftp://x.io <a href="mailto:user@www.example.com">user@www.example.com</a> <a href="https://user@example.com">https://user@example.com</a>');
    expect((string)Urls::linkify('https:// www. @x.io'))->toBe('https:// www. @x.io');
    expect(Urls::linkify(null))->toBeInstanceOf(Markup::class);
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate("{{ 'mail me@x.io'|linkify }}|{{ linkify('<i>www.a.io</i>') }}")->render())->toBe('mail <a href="mailto:me@x.io">me@x.io</a>|&lt;i&gt;<a href="https://www.a.io">www.a.io</a>&lt;/i&gt;');
    expect(fn() => Urls::linkify('x', ['onclick' => 'x']))->toThrow(InvalidArgumentException::class, 'onclick');
    expect(fn() => Urls::linkify('x', ['href' => 'x']))->toThrow(InvalidArgumentException::class, 'href');
    expect(fn() => Urls::linkify('x', [], 0))->toThrow(InvalidArgumentException::class, 'limit');
    expect(fn() => Urls::linkify(str_repeat('a', 65537)))->toThrow(InvalidArgumentException::class, '65536');
});
