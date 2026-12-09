# Typography

Small typographic details make published text easier to read. Curly quotes look better than straight ones, a heading shouldn't leave a single word stranded on its last line, and a measurement such as “20 kg” shouldn't split across two lines. Forest's typography operations make these adjustments in your templates, so editors can type ordinary text and the page still looks finished.

Every operation on this page works as a function and as a filter. The HTML operations (`smart_punctuation` and `html_widont`) keep the safety of their input. Pass HTML marked as safe, such as a rich-text field, and the result prints as markup without `|raw`. Pass a plain string and the result is a plain string, which Twig escapes when it prints. Neither operation sanitises HTML, so only use `|raw` on markup you trust or have already cleaned.

## Smart Punctuation

`smart_punctuation(html)` converts typewriter punctuation into typographic punctuation. Straight double and single quotes become curly quotes, apostrophes curl the right way, `--` becomes an em dash and `...` becomes an ellipsis.

```twig
{{ '<p>"Hello" -- it is...</p>' | smart_punctuation | raw }}
{# <p>&#8220;Hello&#8221; &#8212; it is&#8230;</p> #}
```

The result uses HTML entities, which browsers display as curly quotes, an em dash and an ellipsis. Inline markup such as links and emphasis is kept, and the content of `pre`, `code`, `kbd`, `script`, `style` and `math` elements is left untouched, so code samples keep their straight quotes. The transform always applies the same set of rules and has no options.

For a rich-text field, apply it directly. The field's value is already marked safe, so the filter's result prints as HTML:

```twig
{{ entry.body | smart_punctuation }}
```

For plain text, such as an entry title, escape the text first with `title | e | smart_punctuation`. The result stays safe and prints dashes and ellipses correctly. Escaping turns quote characters into entities, though, and the transform doesn't recognise those, so quotes in escaped plain text stay straight.

## Prevent Widows

A widow is a single word left alone on the last line of a heading or paragraph. `html_widont(html, options=[])` prevents it by replacing the space before the last word with a nonbreaking space, so the last two words always wrap together.

```twig
{{ '<p>One <em>two</em> three.</p>' | html_widont | raw }}
{# <p>One <em>two</em>&nbsp;three.</p> #}
```

Forest treats each block element's text as a separate flow. Inline elements such as `em` and `a` stay inside the flow and keep their markup, while nested blocks and `br` start a new flow, so each paragraph, list item and line gets its own protection. The content of `code`, `pre`, `kbd`, `script`, `style` and `math` elements is left alone. A flow needs at least two words before anything changes.

For a plain-text title, escape it first. The nonbreaking space is written as the `&nbsp;` entity, so the escaped result prints correctly:

```twig
<h1>{{ entry.title | e | html_widont }}</h1>
```

### Widow Options

`html_widont` accepts an options map. The options apply only to that call and never change the defaults for later calls.

| Option | Default | Meaning |
| --- | --- | --- |
| `words` | `2` | How many final words to bind together. Must be at least `2`. |
| `minWords` | `2` | The minimum number of words a flow needs before it changes. |
| `hyphens` | `false` | Replace hyphens in the bound words with nonbreaking hyphens (U+2011). |
| `squish` | `false` | Collapse runs of whitespace in each flow to single spaces and trim its ends. |
| `beforeBreak` | `true` | Protect the text before each `br`. Set to `false` to protect only the text after the last `br`. |
| `inlineTags` | (see below) | Tags that stay inside a text flow. |
| `ignoredTags` | `['pre', 'code', 'kbd', 'script', 'style', 'math']` | Tags whose content is left untouched. |

A heading in a narrow column might need the last three words bound, and only when the heading is long enough for that to matter:

```twig
{{ trustedHtml | html_widont({
    words: 3,
    minWords: 4,
    hyphens: true,
    squish: true,
    beforeBreak: false,
}) | raw }}
```

Here `trustedHtml` stands for HTML you've built or cleaned yourself. A `words` value below two raises an error, so if a setting could be lower, pass `max(2, count)`. Nonbreaking hyphens are inserted as characters, without adding a wrapping element, and the result is ordinary HTML that follows the same trust rules as the other HTML transforms. Because the character changes, a visitor searching the page for `e-mail` won't find `e‑mail`, and copied text keeps the nonbreaking hyphen.

### Choose Inline and Ignored Tags

By default, every element that isn't a block element or `br` is treated as inline. Supplying `inlineTags` replaces that rule with your own list, so any element not in the list ends the current flow. Supplying `ignoredTags` replaces the default ignored list. Tag names must be lowercase.

An ignored tag normally ends the current flow as well as being left untouched. To leave an element untouched without breaking the surrounding text, such as inline code, an icon or a widget, include it in both lists. Including `br` in `inlineTags` joins the text on either side of a line break into one flow.

Inline code shows the difference. By default, `code` is ignored and ends the flow, so the sentence below is treated as two short flows. “Run the” is bound on its own, and the last word, “command”, can still wrap alone. With `code` in both lists, the sentence is one flow, and the code keeps a nonbreaking space on each side so the last word stays with it:

```twig
{% set options = {
    inlineTags: ['a', 'b', 'code', 'em', 'i', 'span', 'strong'],
    ignoredTags: ['pre', 'code', 'kbd', 'script', 'style', 'math'],
} %}

{{ '<p>Run the <code>npm install</code> command</p>' | html_widont | raw }}
{# <p>Run&nbsp;the <code>npm install</code> command</p> #}

{{ '<p>Run the <code>npm install</code> command</p>' | html_widont(options) | raw }}
{# <p>Run the&nbsp;<code>npm install</code>&nbsp;command</p> #}
```

The ignored list keeps the defaults, so `pre`, `kbd` and the others are still left alone. To adjust a list, build it with Twig's own filters before creating the options. `inline | merge(['br'])` adds an element, and `inline | filter(tag => tag != 'kbd')` removes one.

## Insert Break Points and Keep Words Together

`soft_hyphen(text, positions)` inserts soft hyphens (U+00AD) at the character positions you choose. A soft hyphen is invisible unless the browser breaks a line there, in which case it shows a hyphen. Positions count characters from zero, so `0` is before the first character and the text's length is after the last. Each position must be an integer within that range, and duplicates are ignored.

```twig
{{ 'hyphenation' | soft_hyphen([2, 6]) }}
{# hyU+00ADphenU+00ADation #}
```

The result comment writes each soft hyphen as `U+00AD`, because the character itself doesn't show in the printed text.

`remove_soft_hyphens(text)` removes every soft hyphen and changes nothing else. Use it to clean text before searching or comparing it.

```twig
{{ 'hyphenation' | soft_hyphen([2, 6]) | remove_soft_hyphens }} {# hyphenation #}
```

If you'd rather have Forest find break points from a language's dictionary, see [Hyphenation](hyphenation.md).

`nonbreaking(text, pairs)` keeps chosen phrases on one line. Give it a list of literal strings, such as place names or measurements, and it replaces the ordinary spaces inside each match with nonbreaking spaces (U+00A0):

```twig
{{ 'Visit New York in May' | nonbreaking(['New York']) }}
{# Visit NewU+00A0York in May #}

{{ '20 kg' | nonbreaking(['20 kg']) }}
{# 20U+00A0kg #}
```

The result comments write each nonbreaking space as `U+00A0`, because it looks like an ordinary space when printed.

Each entry must be a nonempty string. Matching is exact, without any language or dictionary lookup, and when entries overlap the longer one wins. `soft_hyphen` and `nonbreaking` work on plain text and return a plain string, so HTML you pass in prints as escaped tags. For rich-text fields, use [`html_hyphenate`](hyphenation.md#hyphenate-html) or `html_widont`.

## Roman Numerals

`roman(number)` writes an integer from 1 to 3999 as an uppercase Roman numeral, which suits chapter numbers, list markers or a copyright year. A number outside that range raises an error. `from_roman(text)` converts a numeral back to an integer.

```twig
{{ 14 | roman }} {# XIV #}
{{ from_roman('XIV') }} {# 14 #}
```

`from_roman` accepts only canonical uppercase numerals that use subtractive notation, such as `IV` and `XC`. Lowercase input or a noncanonical form such as `IIII` raises an error.
