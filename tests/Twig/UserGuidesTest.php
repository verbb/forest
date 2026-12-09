<?php

it('executes the complete published user guide templates', function() {
    $root = dirname(__DIR__, 2) . '/docs/user-guides/';
    $outputs = [];
    // Guides rely on the site's language for hyphenation dictionaries, phone regions, compact numbers and
    // formatted dates, so pin it to keep the published outputs deterministic.
    $language = Craft::$app->language;
    Craft::$app->language = 'en-US';

    try {
        foreach (glob($root . '*.md') as $file) {
            $markdown = file_get_contents($file);
            preg_match('/```twig\n(.*?)\n```/s', $markdown, $match);
            expect($match, basename($file))->toHaveCount(2);
            $twig = Craft::$app->getView()->createTwig();

            if (basename($file) === 'safe-project-extensions.md') {
                preg_match('/```php\n<\?php\n(.*?)\n```/s', $markdown, $configuration);
                // Only repository-authored PHP is evaluated; this verifies the exact published configuration.
                $settings = new \verbb\forest\models\Settings(eval($configuration[1]));
                $twig = new \Twig\Environment(new \Twig\Loader\ArrayLoader());
                $twig->addExtension(new \verbb\forest\web\twig\Extension($twig, new \verbb\forest\services\Extensions(['settings' => $settings])));
            }

            $outputs[basename($file, '.md')] = $twig->createTemplate($match[1])->render();
        }
    } finally {
        Craft::$app->language = $language;
    }

    // A new guide needs its own output checks below before it's added here.
    expect(array_keys($outputs))->toEqualCanonicalizing([
        'article-navigation',
        'article-readability',
        'business-schedules',
        'calendar-links',
        'filter-a-product-list-with-fallback-labels',
        'colour-and-svg',
        'compact-markup',
        'contact-phone-numbers',
        'content-labels-and-heading-hierarchy',
        'device-download-hints',
        'event-windows',
        'hyphenated-content',
        'markdown-content-exports',
        'product-measurements',
        'regional-business-days',
        'safe-project-extensions',
        'screening-submitted-text',
        'styled-email-content',
        'transforming-article-content',
        'video-cards-and-display-fallbacks',
    ]);
    expect($outputs['regional-business-days'])->toContain('Dispatch: Tuesday 10 March', 'Working days: 2', 'Special opening: Monday 9 March', '2026-07-14: Fête nationale');
    expect($outputs['event-windows'])->toContain('Elapsed hours: 48', '2026-10-13T00:00:00.000000+11:00');
    expect($outputs['business-schedules'])->toContain('Ready at the studio: Wednesday 18 November', 'Courier collection: Wednesday 18 November, 3:00pm');
    expect($outputs['hyphenated-content'])->toContain('Visible break points: Hyphen-ation', '<code>hyphenation</code>');
    expect($outputs['styled-email-content'])->toContain('Ada &lt;Lovelace&gt;', 'color: #14532d;', '@media (max-width: 600px)');
    expect($outputs['markdown-content-exports'])->toContain('## Delivery Guide', '**order**', '| Standard | 3 |', '[delivery help](https://example.com/help)');
    expect($outputs['compact-markup'])->toContain('Hello &lt;world&gt;', '.notice{color:navy}', 'const noticeReady=true;');
    expect($outputs['device-download-hints'])->toContain('Phone download suggested', 'iOS version: 17_0');
    expect($outputs['screening-submitted-text'])->toContain('Needs review', 'This seller is a ****.');
    expect($outputs['product-measurements'])->toContain('Board: 120.00 cm', 'Inches: 47.24 in', 'With allowance: 150.48 cm', 'Trim: 1 1/2 in');
    expect($outputs['contact-phone-numbers'])->toContain('tel:+44-20-7031-3000;ext=123', '+1 650-253-0000', 'Phone number unavailable');
    expect($outputs['article-readability'])->toContain('Words: 12', 'Estimated time: 2 seconds');
    expect($outputs['transforming-article-content'])->toContain('<p class="summary">Forest helps you prepare article…</p>', '<h2>Getting started</h2>', '<h2>Next steps</h2>', 'href="&#109;', 'more&nbsp;information.')->not->toContain('<script', 'heading-anchor');
    expect($outputs['article-navigation'])->toContain('href="#article-getting-started"', 'href="#article-next-steps"', '<p>Welcome to Forest. These utilities help…</p>');
    expect($outputs['filter-a-product-list-with-fallback-labels'])->toContain('Cedar (Native)', 'Birch (Seasonal)', 'Original: Native', 'Display copy: Featured', 'Missing label: Standard')->not->toContain('<li>Pine');
    expect($outputs['calendar-links'])->toContain('dates=20261017/20261018', 'data:text/calendar');
    preg_match('/href="(data:text\/calendar[^\"]+)"/', $outputs['calendar-links'], $ics);
    $uri = html_entity_decode($ics[1], ENT_QUOTES, 'UTF-8');
    $payload = substr($uri, strpos($uri, ',') + 1);
    $decoded = str_contains(substr($uri, 0, strpos($uri, ',')), ';base64') ? base64_decode($payload) : rawurldecode($payload);
    expect($decoded)->toContain('SUMMARY:Garden Open Day', 'DTSTART;VALUE=DATE:20261017', 'DURATION:P1D', 'LOCATION:Carlton Gardens\\, Melbourne');
    expect($outputs['colour-and-svg'])->toContain('fill="#14532d"', 'width="24"', 'height="24"', 'viewBox="0 0 24 24"', 'role="img" aria-labelledby="status-ready-title"')->not->toContain('<span>Ready</span>');
    expect($outputs['safe-project-extensions'])->toContain('Hello Ada', 'Hello guest', '[&lt;em&gt;draft&lt;/em&gt;]', 'Positive')->not->toContain('<em>');
    expect($outputs['video-cards-and-display-fallbacks'])->toContain('class="rounded border p-4"', 'Watch this video', '1.2K views', 'Watch on YouTube');
    expect($outputs['content-labels-and-heading-hierarchy'])->toContain('<dt>Wood type</dt>', '<dt>Finish</dt>', 'In stock: 3 benches', 'Satisfaction: 100%', 'width: 100%', 'class="editor-note"', '<h3>Built to Last</h3>', '<h5>Care</h5>');
    file_put_contents(dirname(__DIR__, 2) . '/.cache/verbb-tests/user-guides.json', json_encode($outputs, JSON_PRETTY_PRINT));
});
