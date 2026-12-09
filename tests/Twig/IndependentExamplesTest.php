<?php

use Tests\Support\Examples;
use Twig\Error\RuntimeError;

it('matches every reviewed catalogue example against fixed expected output', function() {
    $rows = Examples::render(Craft::$app->getView()->createTwig());
    $expected = Examples::expected();
    expect(array_keys($rows))->toEqualCanonicalizing(array_keys($expected));
    foreach ($rows as $name => $row) {
        expect($row['actual'])->toBe($row['expected'], $name);
    }
});

it('honours the null-input contract for each operation', function(string $name) {
    $definition = array_values(array_filter(Examples::definitions(), fn($definition) => $definition->name === $name))[0];
    $arguments = (require __DIR__ . '/../Fixtures/catalogue-examples.php')[$name];
    if ($arguments === []) {
        expect($definition->parameters)->toBeEmpty();
        return;
    }
    $arguments[0] = 'null';
    $twig = Craft::$app->getView()->createTwig();
    $render = fn() => trim($twig->createTemplate(Examples::template($definition, $arguments))->render());
    $false = ['cron_valid', 'has', 'has_any', 'light_color', 'dark_color', 'email', 'url', 'uri', 'json', 'uuid', 'ulid', 'utf8', 'hexadecimal', 'base32', 'base64', 'ip', 'ipv4', 'ipv6', 'domain', 'hostname', 'meaningful_html', 'regex', 'finite', 'infinite', 'nan', 'external_url'];
    $emptyContent = ['html_inline_css', 'html_to_markdown', 'minify', 'device_info', 'profanity_has', 'profanity_mask', 'phone_parse', 'phone_valid', 'phone_possible', 'phone_format', 'phone_info', 'phone_regions', 'phone_find', 'phone_link', 'phone_linkify', 'readability', 'humanize', 'headline_case', 'pluralize', 'singularize', 'normalize_headings', 'media_url', 'media_thumbnail', 'before', 'after', 'between', 'char_at', 'ensure_prefix', 'ensure_suffix', 'remove_prefix', 'remove_suffix', 'replace_first', 'replace_last', 'unwrap', 'collapse_repeats', 'squish', 'remove_whitespace', 'normalize_lines', 'indent', 'outdent', 'normalize_unicode', 'strip_punctuation', 'remove_short_words', 'highlight', 'initials', 'regex_match', 'regex_matches', 'regex_split', 'regex_escape', 'html_select', 'html_attributes', 'html_classes', 'html_styles', 'html_rename', 'html_remove', 'html_keep', 'html_wrap', 'html_unwrap', 'html_content', 'html_remove_empty', 'html_strip_comments', 'headings', 'heading_anchors', 'table_of_contents', 'html_excerpt', 'html_text', 'paragraphs', 'smart_punctuation', 'html_widont', 'remove_soft_hyphens', 'nonbreaking', 'text_stats', 'read_time', 'limit_words', 'text_around', 'uri_parts', 'uri_with', 'query_pairs', 'uri_query', 'path_parts', 'path_join', 'obfuscate', 'obfuscate_email', 'mask', 'csv_decode', 'regex_replace', 'regex_filter', 'regex_replace_callbacks', 'regex_result', 'obfuscate_html', 'query_parse', 'path_edit', 'media_embed', 'youtube_chat', 'hyphenate', 'html_hyphenate', 'slug', 'url_decode', 'linkify', 'data_uri', 'qr_code'];
    if ($name === 'get') {
        expect($render())->toBe('null');
    } elseif (in_array($name, ['tailwind_merge', 'tailwind_merge_v3'], true)) {
        expect(json_decode($render(), true))->toBe('p-4 text-blue-500');
    } elseif ($name === 'cx') {
        expect(json_decode($render(), true))->toBe('active button large');
    } elseif (in_array($name, $false, true)) {
        expect($render())->toBe('false');
    } elseif (in_array($name, $emptyContent, true)) {
        // An empty field is content, not a template mistake, so it mustn't fail the page.
        expect($render)->not->toThrow(Throwable::class);
    } else {
        expect($render)->toThrow(RuntimeError::class, 'Forest ' . $name . ':');
    }
})->with(array_combine(array_keys(require __DIR__ . '/../Fixtures/catalogue-examples.php'), array_keys(require __DIR__ . '/../Fixtures/catalogue-examples.php')));

it('binds named arguments to fixed expected results for every nonvariadic built-in form', function() {
    $twig = Craft::$app->getView()->createTwig();
    $examples = require __DIR__ . '/../Fixtures/catalogue-examples.php';
    $expected = Examples::expected();
    foreach (Examples::definitions() as $definition) {
        if ($definition->type === 'test' || in_array(true, array_column($definition->parameters, 'variadic'), true)) { continue; }
        $parameters = $definition->parameters;
        $values = $examples[$definition->name];
        $input = null;
        if ($definition->type === 'filter') { $input = array_shift($values); array_shift($parameters); }
        $named = [];
        foreach ($values as $index => $value) {
            $name = strtolower(preg_replace('/[A-Z]/', '_$0', $parameters[$index]['name']));
            $named[] = $name . '=' . $value;
        }
        $arguments = implode(', ', array_reverse($named));
        $call = $definition->name . '(' . $arguments . ')';
        $expression = $input === null ? $call : '(' . $input . ')|' . $call;
        expect($twig->createTemplate('{{ (' . $expression . ')|json_encode|raw }}')->render(), $definition->name)->toBe($expected[$definition->name]);
        if ($definition->canQualify()) {
            expect($twig->createTemplate('{{ forest.' . $call . '|json_encode|raw }}')->render(), $definition->name . ' qualified')->toBe($expected[$definition->name]);
        }
    }
});
