# Word Detection and Masking

Sites that display text from visitors, such as comments, reviews or forum posts, often want to catch certain words before they appear. Forest's word detection operations check text against a list of words and can mask any matches. `profanity_has(text, words=null, obfuscated=true)` returns `true` or `false`, so you can flag text for review. `profanity_mask(text, mask='*', words=null, obfuscated=true)` returns the text with each match replaced by mask characters for display.

`profanity_has` and `profanity_mask` work as functions and as filters. `profanity_words` is a function only. They work on plain text, return ordinary values that Twig escapes as usual, and never change your stored content. They can support a site's review process, but a match in a word list doesn't show what the writer meant, so treat the result as a signal for a person to check rather than a complete moderation decision.

```twig
{% set words = ['badword', 'bad phrase'] %}
{{ profanity_has('A b4dword!', words) ? 'Needs review' : 'Clear' }}
{{ profanity_mask('A badword!', '*', words) }} {# A *******! #}
```

The first line prints “Needs review”, because `b4dword` is a common disguised spelling of a listed word. The second prints the text with the match replaced by one `*` per character.

## Choose a List

The `words` argument is the list to check against. When you pass a list, it replaces the default list entirely, and an empty list `[]` turns matching off. Most sites keep their own short list of terms they want reviewed. To use the same list in several templates, keep it in a template include or define it as a trusted Forest [global](../get-started/configuration.md#globals) in your project's configuration, then pass it to each call.

When you leave out `words`, Forest uses its bundled English word list. `profanity_words()` returns that list so you can inspect it, or extend or filter it with Twig's own filters before passing it in:

```twig
{% set words = profanity_words() | merge(['spoiler']) %}
{{ profanity_has(comment, words) ? 'Needs review' }}
```

Here `comment` stands for the visitor's text. Review the bundled list's vocabulary for your audience before relying on it. It was originally written to filter search suggestions and includes terms beyond profanity, some of which may be ordinary words on your site. The list is fixed for each Forest release, loaded only when it's used and never downloaded during a request, but an update to Forest's copy of the list can change what matches.

The bundled English list comes from [LDNOOBW](https://github.com/LDNOOBW/List-of-Dirty-Naughty-Obscene-and-Otherwise-Bad-Words), © 2012–2020 Shutterstock, Inc., licensed under [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). Forest includes the exact revision, attribution and licence in `src/resources/profanity/`.

## Matching and Output

Matching ignores letter case and only matches whole words, so a listed `cat` doesn't match inside `category`. Entries are literal text, not patterns. A list entry can be a phrase, such as `bad phrase`.

With `obfuscated` set to `true` (the default), Forest also recognises common ways of disguising a word. These include repeated letters (`baaadword`), common number and symbol substitutions (`b4dword`), and spaces, dots, hyphens or underscores between letters (`b.a.d.w.o.r.d`). Set it to `false` for plain case-insensitive matching of the exact words. Forest doesn't apply stemming, translation or any interpretation of meaning, so `badwords` doesn't match `badword` unless you list both.

When matches overlap, the earliest one is used, and the longest match wins at the same position. `profanity_mask` repeats the mask once for each character in the matched text, including any separators, so `b.a.d.w.o.r.d` becomes 13 mask characters. The mask can be up to 16 characters long, and an empty mask removes the match entirely:

```twig
{{ profanity_mask('A b.a.d.w.o.r.d here', '*', ['badword']) }} {# A ************* here #}
{{ profanity_mask('A badword here', '', ['badword']) }} {# A  here #}
```

These operations treat HTML as plain text, and Twig escapes it when the result prints. Use them on the text before you render it as HTML, not as an HTML processor.

## Limits

Input is limited to 65,536 bytes of UTF-8. A custom list can contain up to 1,000 nonempty entries, each up to 128 bytes, with up to 65,536 bytes in total. Matching work is also capped, and if text or a list would exceed any of these bounds, Forest raises an error rather than quietly reporting the text as clean.

Before you rely on a list, test it against real submissions. [Screening Submitted Text](../user-guides/screening-submitted-text.md) builds a small project-specific list and checks it for false positives.
