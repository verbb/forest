<?php

use verbb\forest\helpers\Html;
use verbb\forest\helpers\Obfuscation;
use verbb\forest\helpers\Regex;
use verbb\forest\helpers\Svg;
use verbb\forest\helpers\Typography;
use verbb\forest\helpers\Urls;
use Twig\Markup;

it('delegates HTML-aware smart punctuation while preserving excluded tags and ordinary string safety', function() {
    $input = '<p>"Hello <em>élise</em>" -- it\'s...</p><pre>"code" -- ...</pre><code>"x"</code><script>"s"</script><style>"s"</style>';
    $expected = '<p>&#8220;Hello <em>élise</em>&#8221; &#8212; it&#8217;s&#8230;</p><pre>"code" -- ...</pre><code>"x"</code><script>"s"</script><style>"s"</style>';
    expect(Typography::smartPunctuation($input))->toBe($expected);
    expect(Typography::smartPunctuation(''))->toBe('');
    expect(Typography::smartPunctuation(null))->toBe('');
    expect(fn() => Typography::smartPunctuation([]))->toThrow(InvalidArgumentException::class, 'html');
    $view = Craft::$app->getView();
    $template = '{{ smart_punctuation(html) }}|{{ html|smart_punctuation }}|{{ forest.smart_punctuation(html) }}';
    $forms = '<p>&#8220;x&#8221;</p>|<p>&#8220;x&#8221;</p>|&lt;p&gt;&amp;#8220;x&amp;#8221;&lt;/p&gt;';
    expect($view->renderString($template, ['html' => new Markup('<p>"x"</p>', 'UTF-8')], \craft\web\View::TEMPLATE_MODE_SITE, true))->toBe($forms);
    expect($view->createTwig()->createTemplate('{{ html|smart_punctuation|raw }}')->render(['html' => $input]))->toBe($expected);
});

it('joins only the last two words in each block text flow while preserving inline descendants', function() {
    expect(Typography::widont('<p>One <em>two</em> three.</p><p>Four five</p><p>Solo</p>'))->toBe('<p>One <em>two</em>&nbsp;three.</p><p>Four&nbsp;five</p><p>Solo</p>');
    expect(Typography::widont('<p>One <em> </em> two</p>'))->toBe('<p>One&nbsp;<em></em>two</p>');
    expect(Typography::widont('<div>Outer words<p>Inner words here</p>More outer words</div>'))->toBe('<div>Outer&nbsp;words<p>Inner words&nbsp;here</p>More outer&nbsp;words</div>');
    expect(Typography::widont('<p>One two<br>Three four</p><pre>One two</pre><code>One two</code>'))->toBe('<p>One&nbsp;two<br>Three&nbsp;four</p><pre>One two</pre><code>One two</code>');
    $view = Craft::$app->getView();
    expect($view->renderString('{{ html|html_widont }}', ['html' => new Markup('<p>One two</p>', 'UTF-8')], \craft\web\View::TEMPLATE_MODE_SITE, true))->toBe('<p>One&nbsp;two</p>');
});

it('inserts unique explicit grapheme boundaries and literal nonbreaking pairs without language guessing', function() {
    expect(Typography::softHyphen('á👨‍👩‍👧‍👦b', [2, 1, 1]))->toBe("á\u{00AD}👨‍👩‍👧‍👦\u{00AD}b");
    expect(Typography::softHyphen('ab', [0, 2]))->toBe("\u{00AD}ab\u{00AD}");
    expect(Typography::removeSoftHyphens("a\u{00AD}b-c"))->toBe('ab-c');
    expect(Typography::nonbreaking('New York, 20 kg and York.', ['New York', '20 kg']))->toBe("New\u{00A0}York, 20\u{00A0}kg and York.");
    expect(fn() => Typography::softHyphen('a', [2]))->toThrow(InvalidArgumentException::class, 'positions');
    expect(fn() => Typography::softHyphen('a', ['1']))->toThrow(InvalidArgumentException::class, 'positions');
    expect(fn() => Typography::nonbreaking('a', ['']))->toThrow(InvalidArgumentException::class, 'pairs');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ "ab"|soft_hyphen([1])|remove_soft_hyphens }}|{{ forest.nonbreaking("20 kg", ["20 kg"]) }}')->render())->toBe("ab|20\u{00A0}kg");
});

it('roundtrips every supported canonical Roman numeral and rejects noncanonical input', function() {
    for ($number = 1; $number <= 3999; $number++) {
        if (Typography::fromRoman(Typography::roman($number)) !== $number) {
            throw new RuntimeException("Roman roundtrip failed at {$number}");
        }
    }
    expect(Typography::roman(3999))->toBe('MMMCMXCIX');
    foreach (['', 'IIII', 'IC', 'MMMM', 'xiv', ' XIV', 'X\n'] as $text) {
        expect(fn() => Typography::fromRoman($text))->toThrow(InvalidArgumentException::class, 'canonical');
    }
    expect(fn() => Typography::roman(0))->toThrow(InvalidArgumentException::class, 'number');
    expect(fn() => Typography::roman(1.5))->toThrow(InvalidArgumentException::class, 'number');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate('{{ roman(14) }}|{{ 14|roman }}|{{ forest.from_roman("XIV") }}')->render())->toBe('XIV|XIV|14');
});

it('controls widow word counts whitespace hyphens and HTML flows', function() {
    expect(Typography::widont('<p>one two <em>three</em> four</p>', ['words' => 3]))->toBe('<p>one two&nbsp;<em>three</em>&nbsp;four</p>');
    expect(Typography::widont('one two three', ['minWords' => 4]))->toBe('one two three');
    expect(Typography::widont('  one   two well-known three  ', ['squish' => true, 'hyphens' => true]))->toBe("one two well\u{2011}known&nbsp;three");
    expect(Typography::widont('one two<br>three four', ['beforeBreak' => false]))->toBe('one two<br>three&nbsp;four');
    expect(Typography::widont('one <span>two three</span> four', ['ignoredTags' => ['span']]))->toBe('one <span>two three</span> four');
    expect(fn() => Typography::widont('text', ['words' => 1]))->toThrow(InvalidArgumentException::class);
});

it('keeps the spaces on both sides of an untouched inline element in a widow flow', function() {
    $options = ['inlineTags' => ['a', 'code'], 'ignoredTags' => ['code']];
    expect(Typography::widont('<p>Run the <code>npm install</code> command</p>', $options))->toBe('<p>Run the&nbsp;<code>npm install</code>&nbsp;command</p>');
    expect(Typography::widont('<p><code>npm</code>   runs   here  </p>', $options + ['squish' => true]))->toBe('<p><code>npm</code> runs&nbsp;here</p>');
    expect(Typography::widont('<p>One <img src="icon.svg" alt="">two three four</p>', ['minWords' => 4, 'inlineTags' => ['img'], 'ignoredTags' => ['img']]))->toBe('<p>One <img src="icon.svg" alt>two three&nbsp;four</p>');
});
