# Obfuscation

Email addresses printed on a public page can be collected by harvesting bots that scan HTML source for anything shaped like `name@example.com`. Forest can write those addresses, and other text, as numeric HTML character references. Browsers display references such as `&#104;&#105;` as ordinary readable text and keep links working, even with JavaScript disabled, but the address no longer appears as plain text in the page source.

Obfuscation is a presentation technique. It discourages simple harvesting, but it provides no secrecy or encryption, and a browser or a determined scraper can still read the address. Don't rely on it to protect information that needs to stay private.

Each utility is available as a function and a filter with the same arguments.

## Link to an Email Address

`obfuscate_email(email, label=null, attributes=[])` builds a complete `mailto:` link with the address and label encoded. Without a label, or with an empty one, the link shows the address. It's the simplest choice for a contact link in a footer or on a staff profile.

```twig
{{ obfuscate_email('hello@example.com', 'Email us') }}
```

Visitors see an “Email us” link that opens their mail app addressed to `hello@example.com`. In the page source, the link's `href` and its text are written entirely as character references, starting `href="&#109;&#97;&#105;…`. When you leave out the label, the email address itself is used. The result is `Markup`, so it prints as a link without `raw`.

Forest checks the address and raises an error for invalid email syntax. An empty address prints nothing, which keeps templates simple when an optional email field hasn't been filled in. The label must be a plain string.

The `attributes` map adds presentation, accessibility and data attributes to the link:

```twig
{{ obfuscate_email('hello@example.com', 'Contact us', {class: 'email', title: 'Write to us'}) }}
```

Values are escaped. Event handlers, `style` and URL attributes such as `href` are rejected, because they could act on a visitor if a template forwarded them. If you need a custom interaction, write the anchor yourself in the template and obfuscate its address and text with `obfuscate`.

## Encode Any Text

`obfuscate(text)` escapes the text and writes every character as a numeric reference. The result displays the original text exactly, without treating any of it as HTML, and the output is the same every time for the same input.

```twig
{{ obfuscate('Hello <world>') }}
{# &#72;&#101;&#108;&#108;&#111;&#32;&#60;&#119;&#111;&#114;&#108;&#100;&#62; #}
```

The page shows `Hello <world>`, angle brackets included. The result is `Markup`, so Twig prints the references without escaping them again.

## Addresses in Rich Text

Addresses also turn up inside article content written by editors. `obfuscate_html(html, mode='emails', link=false)` finds them in a block of HTML and encodes them while keeping the surrounding markup as it was.

```twig
{{ entry.body | obfuscate_html('emails', true) }}
```

This assumes a rich-text field with the handle `body`. The `mode` argument decides what's encoded:

| Mode | What Forest Encodes |
| --- | --- |
| `emails` | `mailto:` link destinations and email addresses in visible text. |
| `mailtos` | Only `mailto:` link destinations. |
| `plaintext` | Only email addresses in text outside links. |
| `text` | Every ordinary text node and every `mailto:` destination. |

Set `link` to `true` to turn plain addresses found in text into `mailto:` links as well, which is what the example does. Forest never adds a link around an address that's already inside one, so links are never nested. Content inside `script`, `style`, `code`, `pre`, `textarea` and `noscript` elements is left alone, so code samples showing an address are unchanged.

`obfuscate_html` returns `Markup` when its input is `Markup`, as a rich-text field usually is. A plain string stays a plain string. To obfuscate addresses in plain text, escape it first with `text | e | obfuscate_html`. Like the HTML utilities, this doesn't sanitise anything, so use `raw` only for content you already trust or have purified.

Run `obfuscate_html` as the last step when you combine it with other HTML transforms. Another transform parses the HTML again, which turns the references back into ordinary characters. [Transforming Article Content](../user-guides/transforming-article-content.md) puts `obfuscate_html` last in a template that prepares one article three ways.
