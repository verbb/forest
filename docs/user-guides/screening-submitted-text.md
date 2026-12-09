# Screening Submitted Text

When visitors can submit text that appears on your site, such as comments, reviews or questions, you may want a person to look at certain words before they're shown. A marketplace, for example, might hold back reviews that call a seller a scam until someone has checked the claim. This guide builds a small template that checks a review against your own word list, flags it for review when a listed word appears, and shows a masked version with the word hidden.

The example works on display only. It doesn't create a form, change any stored content or make an automatic moderation decision. It gives you a result your templates can act on, such as showing a “needs review” note to an editor or masking a word in a preview, while a person stays responsible for the final decision.

You need Forest installed in a Craft site and access to the site's `templates` folder. The example uses a fixed review, so you don't need a form or any submitted content to follow along.

## Flag and Mask a Sample Review

Create a file called `text-screening.twig` in your site's `templates` folder, and paste in this complete template:

```twig
{% set words = ['scam', 'fraud'] %}
{% set submitted = 'This seller is a sc4m.' %}

{% if profanity_has(submitted, words) %}
    <p>Needs review</p>
{% else %}
    <p>No listed words found</p>
{% endif %}

<p>{{ profanity_mask(submitted, '*', words) }}</p>
```

Craft serves a template in the `templates` folder at a URL matching its file name, so visit `/text-screening` on your site. You should see two lines:

```text
Needs review
This seller is a ****.
```

## How the Example Works

The first line sets up the word list, with the two words this marketplace wants a person to check. Because you pass your own list, Forest checks only these words and ignores its bundled English list, so the result doesn't depend on that list's contents.

The second line sets the text to check. It spells the word as `sc4m`, a common disguised spelling. Forest recognises common substitutions such as `4` for `a` by default, so the word still matches.

`profanity_has(submitted, words)` returns `true` when the text contains any listed word, which shows the “Needs review” message. `profanity_mask(submitted, '*', words)` returns the text with each match replaced by one `*` per character, which is why the four-character `sc4m` becomes four asterisks. The rest of the sentence is unchanged.

Both operations return plain text, and Twig escapes the result when it prints, as it would the original text. Keep that escaping in place for anything a visitor wrote.

## Pick a Policy for Your Site

Replace `words` with the terms your project wants reviewed, and replace `submitted` with the plain-text value you want to check, such as a field on a submitted entry. Keep the list short and specific to your site. Every entry can cause false positives, so add terms because you've seen a need for them.

If you'd rather start from Forest's bundled English list, leave out the `words` argument, for example `profanity_has(submitted)`. Review the list before doing so. It was originally written to filter search suggestions and includes terms beyond profanity, some of which may be ordinary words for your audience. The [Word Detection and Masking](../template-guides/word-detection-and-masking.md) guide explains how to inspect and extend it.

By default, Forest also matches disguised spellings. For strict matching of the exact words (still ignoring letter case), pass `false` as the final `obfuscated` argument:

```twig
{{ profanity_has(submitted, words, false) ? 'Needs review' : 'No listed words found' }}
```

With the example review, this prints “No listed words found”, because `sc4m` isn't spelled exactly like `scam`.

The operations return a result and nothing more. They don't reject a form submission or change a saved field. If your site needs to hold back submissions, put that rule in your application's submission handling, where you can explain the decision to the visitor and let a person review mistakes.

## Test Matches and False Positives

Before relying on your list, try a range of sample text in place of `submitted` and reload the page each time:

- Change the review to `A great seller.` and confirm it shows “No listed words found”.
- Try mixed case (`This is a SCAM`), separated letters (`A s.c.a.m here`) and repeated letters (`A scaaam here`). With the default settings, each is flagged. Separators are masked too, so `s.c.a.m` becomes seven asterisks.
- Try words that contain one of your terms, such as `scams` or `scamp`. Forest only matches whole words, so neither is flagged. That protects an ordinary word like “scamp”, and it also means that you add plural forms such as `scams` to the list yourself.

Two settings change the result in ways worth testing. Passing an empty list (`[]`) turns matching off, so nothing is flagged. An empty mask (`''`) removes each matched word instead of replacing its characters.

Forest doesn't store the original text or keep any record of what it matched. If your application needs an audit trail, keep the full original text where a reviewer can see it, and use the masked version only for display.
