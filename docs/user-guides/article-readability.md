# Article Readability

A short note about an article's length and difficulty helps readers decide whether to start it now or save it for later, and helps editors check whether their writing suits its audience. The template you'll build shows a word count, a reading-ease score, a reading-level label and an estimated reading time for an article.

You'll start with a fixed paragraph so you can check the output against known values, then connect the same code to a real entry, choose how reading time should be calculated, and test it with different kinds of content.

## The Field and Language This Guide Assumes

You need Forest installed in a Craft site and access to the site's `templates` folder. For the later steps, you'll also need an entry with a plain-text or rich-text field holding the article text. This guide assumes that field has the handle `body`, which you can change to match your own.

The scores in this guide come from English readability formulas. They're useful for English text but unreliable for other languages, which the last section covers.

## Measure a Sample Paragraph

Create a file called `readability-example.twig` in your site's `templates` folder, and paste in this complete template:

```twig
{% set article = '<p>The cat sat on the mat. The dog ran to the tree.</p>' %}
{% set ease = readability(article, 'readingEase') %}
{% set level = readability(article, 'schoolLevel') %}
{% set seconds = readability(article, 'averageReadingTime') %}

<section>
    <h1>Article Preview</h1>
    <p>Words: {{ readability(article, 'wordCount') }}</p>
    <p>Reading ease: {{ ease }}</p>
    <p>Reading level: {{ level }}</p>
    <p>Estimated time: {{ seconds }} seconds</p>
</section>
```

Each call to `readability` takes the text and the name of one metric, and returns that single value. The first line stores a short HTML paragraph in a variable called `article`. The next three lines ask for the reading-ease score, the school-level label and the average reading time, and store each one. The section then prints them along with the word count.

Craft serves a template in the `templates` folder at a URL matching its file name, so visit `/readability-example` on your site. You should see:

```text
Article Preview
Words: 12
Reading ease: 100
Reading level: 5th grade
Estimated time: 2 seconds
```

The reading-ease score of 100 is the top of the scale, because the sentences are short and use one-syllable words. Twelve words at the average reading speed of 250 words per minute take a little under three seconds, and Forest rounds reading times down to whole seconds, so the estimate is two seconds.

The reading-ease score uses the Flesch reading-ease scale, where higher numbers mean easier text. The school level is a US school-grade description of the same score. Both describe the text, not the people reading it, so present them as a guide to effort rather than a judgement of anyone's ability. The [Text Statistics](../template-guides/text-statistics.md#readability-metrics) guide describes the other metrics `readability` can return, such as the Gunning Fog index, and how each one is calculated.

## Connect Your Article

Once the fixed example works, use your own article. Open the template that displays your entries, where Craft provides the `entry` variable, and replace the first line with:

```twig
{% set article = entry.body %}
```

`readability` accepts the field's value directly. It strips the HTML tags before measuring and counts only the text. It measures only the field you give it, so if your article is spread across several fields, join them first, for example with `entry.intro ~ ' ' ~ entry.body`.

If your entry template starts with `{% extends %}`, put the code inside the block your layout prints, such as `{% block content %}`, because a template that extends a layout can only output content from inside its blocks.

The values `readability` returns are plain numbers and text, so Twig's normal escaping applies when you print them. The example prints only those values, not the article itself, so it doesn't need `|raw`.

Reload an article page. The numbers now describe your article, and a typical article shows a much larger word count and a lower reading-ease score than the sample.

## Choose a Time Estimate

There are two ways to estimate reading time. `averageReadingTime` assumes a steady 250 words per minute for every article. `readingTime` adjusts the speed to the reading-ease score, from 100 words per minute for very difficult text to 600 for very easy text. Choose the average when you want labels that are consistent across the whole site, or the difficulty-adjusted metric when that variation is useful to your readers.

Both return whole seconds. For a label that reads naturally, ask for `humanAverageReadingTime` (or `humanReadingTime`) instead, which Craft formats as a duration in the site's language:

```twig
<p>Estimated time: {{ readability(article, 'humanAverageReadingTime') }}</p>
```

For the sample paragraph, this prints “Estimated time: 2 seconds”. The `schoolLevel` and `readingEaseDescription` labels are always in English, even when the duration is translated.

## Check Real Content

Before you publish the template, try it with a few different entries. A normal article should show numbers that look reasonable for its length and style, and a long technical article should show a lower reading-ease score and a higher school level.

Also try an entry with an empty `body` field. The word count and reading time show `0`, and the reading level is empty, so the page would print “Reading level:” with nothing after it. Wrap that line in `{% if level %}` so it only appears when there's a label to show.

Very short text can produce extreme scores, so measure a complete article rather than a heading or summary. The formulas use English syllable rules and word lists. For content in other languages, show the word count and reading time if they're useful, but don't present the reading-ease score or school level as a reliable assessment.
