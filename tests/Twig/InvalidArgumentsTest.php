<?php

use Twig\Error\RuntimeError;

/**
 * Each case is a template that passes one invalid argument, and the operation the error must name.
 * Family tests cover the details of each rule; this checks that every operation applies its rules
 * through Twig and reports itself, so a template author can find the failing call.
 */
it('rejects an invalid argument and names the operation', function(string $template, string $operation) {
    $twig = Craft::$app->getView()->createTwig();
    $context = ['object' => new stdClass(), 'invalidUtf8' => "\xff"];
    expect(fn() => $twig->createTemplate($template)->render($context))->toThrow(RuntimeError::class, "Forest {$operation}:");
})->with([
    // Strings
    'ensure_prefix with an empty boundary' => ["{{ ensure_prefix('x', '') }}", 'ensure_prefix'],
    'ensure_suffix with an empty boundary' => ["{{ 'x'|ensure_suffix('') }}", 'ensure_suffix'],
    'remove_prefix with an empty boundary' => ["{{ remove_prefix('x', '') }}", 'remove_prefix'],
    'remove_suffix with an empty boundary' => ["{{ 'x'|remove_suffix('') }}", 'remove_suffix'],
    'replace_first with an empty search' => ["{{ replace_first('x', '', 'y') }}", 'replace_first'],
    'replace_last with an empty search' => ["{{ 'x'|replace_last('', 'y') }}", 'replace_last'],
    'collapse_repeats with an empty token' => ["{{ collapse_repeats('x', '') }}", 'collapse_repeats'],
    'unwrap with an empty prefix' => ["{{ unwrap('[x]', '', ']') }}", 'unwrap'],
    'outdent with a negative width' => ["{{ outdent('x', -1) }}", 'outdent'],
    'initials with a negative count' => ["{{ initials('Ada Lovelace', -1) }}", 'initials'],
    'remove_short_words with a negative length' => ["{{ remove_short_words('a word', -1) }}", 'remove_short_words'],
    'strip_punctuation with an object' => ['{{ object|strip_punctuation }}', 'strip_punctuation'],
    'remove_whitespace with invalid UTF-8' => ['{{ invalidUtf8|remove_whitespace }}', 'remove_whitespace'],
    'headline_case with an object' => ['{{ object|headline_case }}', 'headline_case'],
    'pluralize with an object' => ['{{ object|pluralize }}', 'pluralize'],
    'singularize with an object' => ['{{ object|singularize }}', 'singularize'],
    // HTML
    'headings with an unknown option' => ["{{ headings('<h2>A</h2>', {unknown: true})|length }}", 'headings'],
    'heading_anchors with an unknown option' => ["{{ heading_anchors('<h2>A</h2>', {unknown: true}) }}", 'heading_anchors'],
    'table_of_contents with an unknown option' => ["{{ table_of_contents('<h2>A</h2>', {unknown: true})|length }}", 'table_of_contents'],
    'html_keep with a malformed selector' => ["{{ html_keep('<p>A</p>', 'p[') }}", 'html_keep'],
    'html_remove with a malformed selector' => ["{{ html_remove('<p>A</p>', 'p[') }}", 'html_remove'],
    'html_unwrap with a malformed selector' => ["{{ html_unwrap('<p>A</p>', 'p[') }}", 'html_unwrap'],
    'html_classes with a malformed selector' => ["{{ html_classes('<p>A</p>', 'p[', 'a') }}", 'html_classes'],
    'html_remove_empty with a malformed selector' => ["{{ html_remove_empty('<p></p>', 'p[') }}", 'html_remove_empty'],
    'html_strip_comments with an object' => ['{{ object|html_strip_comments }}', 'html_strip_comments'],
    'paragraphs with an object' => ['{{ object|paragraphs }}', 'paragraphs'],
    // Obfuscation and SVG
    'obfuscate with an object' => ['{{ object|obfuscate }}', 'obfuscate'],
    'obfuscate_html with an unknown mode' => ["{{ obfuscate_html('<p>a@example.com</p>', 'unknown') }}", 'obfuscate_html'],
    'obfuscate_html with a non-boolean link' => ["{{ obfuscate_html('<p>a@example.com</p>', 'emails', 'yes') }}", 'obfuscate_html'],
    'svg_replace_colors with a list' => ["{{ svg_replace_colors('<svg/>', ['red']) }}", 'svg_replace_colors'],
    'svg_recolor with a non-string colour' => ["{{ svg_recolor('<svg/>', ['red']) }}", 'svg_recolor'],
    // URLs and media
    'media_embed with a non-boolean privacy flag' => ["{{ media_embed('https://youtu.be/dQw4w9WgXcQ', 'yes') }}", 'media_embed'],
    'query_parse with a list' => ['{{ query_parse([1])|length }}', 'query_parse'],
    'path_parts with a list' => ['{{ path_parts([1])|length }}', 'path_parts'],
    // Collections
    'unzip with rows that are not lists' => ['{{ unzip([1, 2])|length }}', 'unzip'],
    'sort_values with an unknown method' => ["{{ sort_values([2, 1], 'unknown')|length }}", 'sort_values'],
    'symmetric_difference with a scalar' => ['{{ symmetric_difference(1, [1])|length }}', 'symmetric_difference'],
    'next_item with a scalar list' => ['{{ next_item(1, 1) }}', 'next_item'],
    'previous_item with a scalar list' => ['{{ previous_item(1, 1) }}', 'previous_item'],
    // Colours
    'darken beyond 100' => ["{{ darken('red', 101) }}", 'darken'],
    'brighten beyond 100' => ["{{ brighten('red', 101) }}", 'brighten'],
    'saturate beyond 100' => ["{{ saturate('red', 101) }}", 'saturate'],
    'desaturate beyond 100' => ["{{ desaturate('red', 101) }}", 'desaturate'],
    'tint beyond 100' => ["{{ tint('red', 101) }}", 'tint'],
    'shade beyond 100' => ["{{ shade('red', 101) }}", 'shade'],
    'fade_out beyond 1' => ["{{ fade_out('red', 2) }}", 'fade_out'],
    'grayscale with an unknown colour' => ["{{ grayscale('not-a-colour') }}", 'grayscale'],
    'complement with an unknown colour' => ["{{ complement('not-a-colour') }}", 'complement'],
    'contrast with a translucent colour' => ["{{ contrast('black', 'rgba(255,255,255,0.5)') }}", 'contrast'],
    'color_components with an unknown format' => ["{{ color_components('red', 'unknown')|length }}", 'color_components'],
    'tailwind_merge_v3 with an object' => ['{{ tailwind_merge_v3(object) }}', 'tailwind_merge_v3'],
    // Formats
    'hex_encode with an object' => ['{{ object|hex_encode }}', 'hex_encode'],
    // Dates
    'date_range_intersection with a date' => ["{{ date_range_intersection('2026-01-01', '2026-01-02')|length }}", 'date_range_intersection'],
    'date_range_merge with a date' => ["{{ date_range_merge('2026-01-01', '2026-01-02')|length }}", 'date_range_merge'],
    'date_range_gap with a date' => ["{{ date_range_gap('2026-01-01', '2026-01-02')|length }}", 'date_range_gap'],
    'date_range_clamp with a date range that is a date' => ["{{ date_range_clamp('2026-01-01', '2026-01-02') }}", 'date_range_clamp'],
    'date_range_compare with a date' => ["{{ date_range_compare('2026-01-01', '2026-01-02') }}", 'date_range_compare'],
    'date_range_overlaps with a date' => ["{{ date_range_overlaps('2026-01-01', '2026-01-02') ? 'yes' }}", 'date_range_overlaps'],
    'date_range_duration with a date' => ["{{ date_range_duration('2026-01-01') }}", 'date_range_duration'],
    'cron_previous with an invalid reference' => ["{{ cron_previous('0 9 * * *', 'not a date', 'UTC') }}", 'cron_previous'],
    'cron_due with an invalid time' => ["{{ cron_due('0 9 * * *', 'not a date', 'UTC') ? 'yes' }}", 'cron_due'],
    'business_holidays_on with an invalid date' => ["{{ business_holidays_on('not a date', 'AU')|length }}", 'business_holidays_on'],
]);
