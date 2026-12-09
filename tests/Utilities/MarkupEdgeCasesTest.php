<?php

use verbb\forest\errors\InvalidArgumentException;
use verbb\forest\helpers\Html;
use verbb\forest\helpers\Minification;
use verbb\forest\helpers\Obfuscation;
use verbb\forest\helpers\Profanity;
use verbb\forest\helpers\Svg;
use verbb\forest\helpers\Typography;
use Twig\Markup;

// Markup that browsers read one way and an HTML transform could read another. Each case came from the launch
// readiness bug hunts in December 2026.

function edgeMarkup(string $html): Markup
{
    return new Markup($html, 'UTF-8');
}

it('matches position selectors against top-level elements', function() {
    $body = edgeMarkup('<p>Intro</p><p>Second</p><ul><li>a</li><li>b</li></ul>');

    expect((string)Html::classes($body, 'p:first-child', 'lead'))->toBe('<p class="lead">Intro</p><p>Second</p><ul><li>a</li><li>b</li></ul>');
    expect((string)Html::classes($body, 'p:first-of-type', 'lead'))->toStartWith('<p class="lead">Intro</p>');
    expect(Html::select($body, 'p:nth-child(2)'))->toBe(['<p>Second</p>']);
    expect((string)Html::remove($body, 'ul:last-child'))->toBe('<p>Intro</p><p>Second</p>');
    expect((string)Html::classes($body, 'li:first-child', 'lead'))->toContain('<li class="lead">a</li>');
    expect(Html::select($body, 'p + p'))->toBe(['<p>Second</p>']);
    expect(count(Html::select($body, 'p, li')))->toBe(4);
});

it('keeps framework attribute names through transforms and minification', function() {
    $button = '<button @click="open = !open" @keyup.escape="open = false" [disabled]="busy" (click)="go()" *ngif="ready" #btn :class="{ on: open }">Menu</button>';

    expect((string)Html::classes(edgeMarkup($button), 'button', 'btn'))->toBe('<button @click="open = !open" @keyup.escape="open = false" [disabled]="busy" (click)="go()" *ngif="ready" #btn :class="{ on: open }" class="btn">Menu</button>');
    expect((string)Minification::minify(edgeMarkup('<div>' . $button . '</div>')))->toBe('<div>' . $button . '</div>');
});

it('keeps a less-than sign that does not start a tag', function() {
    $text = edgeMarkup('<p>Sale: all items < $5, I <3 it</p>');

    expect(Html::text($text))->toBe('Sale: all items < $5, I <3 it');
    expect((string)Html::stripComments($text))->toBe('<p>Sale: all items &lt; $5, I &lt;3 it</p>');
    expect((string)Html::inlineCss(edgeMarkup('<p>Sale: all items < $5 today</p>'), 'p{color:red}'))->toBe('<p style="color: red;">Sale: all items &lt; $5 today</p>');
    expect(Html::toMarkdown(edgeMarkup('<p>Sale: all items < $5 today</p>')))->toBe('Sale: all items &lt; $5 today');
});

it('decodes legacy named references written without a semicolon', function() {
    $text = edgeMarkup('<p>&copy 2026 Acme&nbspPty AT&T</p>');

    expect((string)Html::stripComments($text))->toBe('<p>© 2026 Acme&nbsp;Pty AT&amp;T</p>');
    expect(Html::text($text))->toBe('© 2026 Acme Pty AT&T');
    expect((string)Html::stripComments(edgeMarkup('<a href="?a=1&copy=2">x</a>')))->toBe('<a href="?a=1&amp;copy=2">x</a>');
});

it('keeps images, figures and definition lists as their own Markdown blocks', function() {
    expect(Html::toMarkdown(edgeMarkup('<p>Before</p><figure class="image"><img src="a.png" alt="x"></figure><h2>Heading</h2><p>After</p>')))->toBe("Before\n\n![x](a.png)\n\n## Heading\n\nAfter");
    expect(Html::toMarkdown(edgeMarkup('<figure><img src="a.png" alt="x"><figcaption>Caption</figcaption></figure><p>After</p>')))->toBe("![x](a.png)\n\nCaption\n\nAfter");
    expect(Html::toMarkdown(edgeMarkup('<dl><dt>Term</dt><dd>Definition</dd></dl><p>After</p>')))->toBe("Term\n\nDefinition\n\nAfter");
});

it('does not start a word match after an apostrophe', function() {
    foreach (["Isn't it great", "It's hit the charts", "Let's hit the road", "Isn’t it great"] as $text) {
        expect(Profanity::has($text), $text)->toBeFalse();
        expect(Profanity::mask($text), $text)->toBe($text);
    }

    expect(Profanity::has("'shit'"))->toBeTrue();
});

it('obfuscates internationalised addresses', function() {
    expect((string)Obfuscation::email('info@müller.de'))->toContain('<a ');
    expect((string)Obfuscation::html(edgeMarkup('<p>info@müller.de</p>')))->not->toContain('info@müller.de');
    expect(fn() => Obfuscation::email('not an address'))->toThrow(InvalidArgumentException::class, 'email');
});

it('keeps embed scripts and custom elements when removing empty elements', function() {
    $embed = '<p>Watch</p><blockquote class="twitter-tweet"><a href="x">Post</a></blockquote><script async src="https://platform.twitter.com/widgets.js"></script><lite-youtube videoid="abc"></lite-youtube><p></p>';

    expect((string)Html::removeEmpty(edgeMarkup($embed)))->toBe('<p>Watch</p><blockquote class="twitter-tweet"><a href="x">Post</a></blockquote><script async src="https://platform.twitter.com/widgets.js"></script><lite-youtube videoid="abc"></lite-youtube>');
});

it('counts visible text for excerpts, not source whitespace', function() {
    expect((string)Html::excerpt(edgeMarkup("<p>Hello world</p>\n"), 11))->toBe("<p>Hello world</p>\n");
    expect((string)Html::excerpt(edgeMarkup("<div>\n    <p>Hello world</p>\n</div>"), 14))->toBe("<div>\n    <p>Hello world</p>\n</div>");
    expect((string)Html::excerpt(edgeMarkup("<div>\n    <p>Hello there world</p>\n</div>"), 11))->toBe("<div>\n    <p>Hello there…</p></div>");
});

it('keeps the spaces around an inline image when preventing widows', function() {
    expect((string)Typography::widont(edgeMarkup('<p>Download the report <img src="pdf.svg" alt="PDF"> here</p>')))->toBe('<p>Download the report&nbsp;<img src="pdf.svg" alt="PDF">&nbsp;here</p>');
});

it('keeps Unicode spaces when minifying', function() {
    expect((string)Minification::minify("<p>東京\u{3000}\u{3000}大阪</p><p>a\u{2003}\u{2003}b</p><p>a  \n b</p>"))->toBe("<p>東京\u{3000}\u{3000}大阪</p><p>a\u{2003}\u{2003}b</p><p>a b</p>");
});

it('keeps backslashes in smart punctuation', function() {
    expect((string)Typography::smartPunctuation(edgeMarkup('<p>Copy it to \\\\server\\share "now"</p>')))->toBe('<p>Copy it to \\\\server\\share &#8220;now&#8221;</p>');
});

it('writes end tags for empty HTML elements inside SVG', function() {
    $svg = edgeMarkup('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><foreignObject width="10" height="10"><div xmlns="http://www.w3.org/1999/xhtml"><span class="label"></span><br/><p>Text</p></div></foreignObject><path d="M0 0"/></svg>');

    expect((string)Svg::attributes($svg, ['class' => 'chart']))->toContain('<span class="label"></span><br/><p>Text</p>')->toContain('<path d="M0 0"/>');
});

it('writes ARIA booleans as words', function() {
    expect((string)Html::attributes(edgeMarkup('<img src="a.png"><button>x</button>'), 'img, button', ['aria-hidden' => true, 'aria-expanded' => false]))->toBe('<img src="a.png" aria-hidden="true" aria-expanded="false"><button aria-hidden="true" aria-expanded="false">x</button>');
    expect((string)Svg::attributes(edgeMarkup('<svg xmlns="http://www.w3.org/2000/svg"/>'), ['aria-hidden' => true, 'focusable' => false]))->toBe('<svg xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false"/>');
    expect((string)Html::attributes(edgeMarkup('<input>'), 'input', ['disabled' => true]))->toBe('<input disabled>');
});

it('names the link for a blank label', function() {
    expect((string)Obfuscation::email('jane@example.com', ' '))->not->toMatch('/<a [^>]*><\/a>/');
    expect((string)\verbb\forest\helpers\Phone::link('(02) 9374 4000', 'AU', ''))->toBe('<a href="tel:+61-2-9374-4000">(02) 9374 4000</a>');
});

it('names heading anchors from image alt text and skips empty headings', function() {
    expect((string)Html::headingAnchors(edgeMarkup('<h2><img src="a.png" alt="Acme logo"></h2><h2></h2>')))->toBe('<h2 id="acme-logo"><img src="a.png" alt="Acme logo"></h2><a href="#acme-logo" class="heading-anchor" aria-label="Link to Acme logo">#</a><h2 id="heading"></h2>');
});

it('places heading anchors after the heading by default, inside on request, and only once', function() {
    $after = '<h2 id="one">One</h2><a href="#one" class="heading-anchor" aria-label="Link to One">#</a>';
    expect((string)Html::headingAnchors('<h2>One</h2>'))->toBe($after);
    expect((string)Html::headingAnchors('<h2>One</h2>', ['position' => 'after']))->toBe($after);
    expect((string)Html::headingAnchors($after))->toBe($after);
    expect((string)Html::headingAnchors("<h2>One</h2>\n<a href=\"#one\">#</a>"))->toBe("<h2 id=\"one\">One</h2>\n<a href=\"#one\">#</a>");
    expect((string)Html::headingAnchors('<h2>One</h2>', ['position' => 'inside']))->toBe('<h2 id="one">One<a href="#one" class="heading-anchor" aria-label="Link to One">#</a></h2>');
    expect(fn() => Html::headingAnchors('<h2>One</h2>', ['position' => 'below']))->toThrow(InvalidArgumentException::class, 'heading position must be after, before, inside or inside-start.');
    expect(fn() => Html::headingAnchors('<h2>One</h2>', ['anchorLabel' => ' ']))->toThrow(InvalidArgumentException::class, 'heading anchorLabel must not be empty.');
});

it('keeps framework attribute values as values when inlining CSS or converting to Markdown', function() {
    $title = 'x href=https://evil.example/login onmouseover=p(1) y';
    $card = edgeMarkup('<a @click.prevent="track(\'' . htmlspecialchars($title, ENT_QUOTES) . '\')" href="/account" class="btn">Open</a>');
    $inlined = (string)Html::inlineCss($card, '.btn{color:#fff}');

    $value = '@click.prevent="track(\'' . $title . '\')"';

    // The handler text stays inside the framework attribute's value and nowhere else.
    expect($inlined)->toContain($value)->toContain('href="/account"');
    expect(str_replace($value, '', $inlined))->not->toContain('evil.example')->not->toContain('onmouseover');
    expect(str_replace($value, '', Html::toMarkdown($card, ['stripTags' => false])))->not->toContain('evil.example')->not->toContain('onmouseover');
});

it('reports parse errors in linear time for text dense with ampersands', function() {
    $text = str_repeat('&x; ', 30000);
    $started = microtime(true);
    Html::text($text);

    expect(microtime(true) - $started)->toBeLessThan(2.0);
})->group('perf');

it('numbers repeated heading IDs around an authored one', function() {
    expect((string)Html::headingAnchors(edgeMarkup('<h2 id="same-2">Other</h2><h2>Same</h2><h2>Same</h2><h2>Same</h2>'), ['links' => false]))->toBe('<h2 id="same-2">Other</h2><h2 id="same">Same</h2><h2 id="same-3">Same</h2><h2 id="same-4">Same</h2>');
});

it('squishes and links many matches in one text node', function() {
    expect((string)Typography::widont(edgeMarkup("<p>a \t b  <em>c</em> \n d   e</p>"), ['squish' => true]))->toBe('<p>a b <em>c</em> d&nbsp;e</p>');
    expect((string)Obfuscation::html(edgeMarkup('<p>a@b.co and c@d.co then e@f.co</p>')))->not->toContain('@b.co')->not->toContain('@d.co')->not->toContain('@f.co')->toContain(' and ')->toContain(' then ');
});

it('handles repeated headings, addresses and spaces in linear time', function() {
    $cases = [
        fn() => Html::headingAnchors(edgeMarkup(str_repeat('<h2>Same</h2>', 16000))),
        fn() => Obfuscation::html(edgeMarkup('<p>' . str_repeat('a@b.co ', 60000) . '</p>')),
        fn() => Typography::widont(edgeMarkup('<p>' . str_repeat("a \t", 140000) . '</p>'), ['squish' => true]),
    ];

    foreach ($cases as $index => $case) {
        $started = microtime(true);
        $case();

        expect(microtime(true) - $started, "case {$index}")->toBeLessThan(3.0);
    }
})->group('perf');
