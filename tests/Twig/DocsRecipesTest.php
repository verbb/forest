<?php

use verbb\forest\helpers\Typography;

/**
 * Returns the one Twig code block on a docs page that contains the marker, so pages can be
 * reorganised without breaking the recipes these tests run.
 */
function docsRecipe(string $page, string $marker): string
{
    preg_match_all('/```twig\n(.*?)\n```/s', file_get_contents(dirname(__DIR__, 2) . '/docs/' . $page), $blocks);
    $matches = array_values(array_filter($blocks[1], fn($block) => str_contains($block, $marker)));
    expect($matches, "{$page} has one block containing {$marker}")->toHaveCount(1);
    return $matches[0];
}

it('executes the path parts, conditional class and fractional hue recipes', function() {
    $twig = Craft::$app->getView()->createTwig();
    $recipe = docsRecipe('template-guides/urls-and-paths.md', "{% set path = '/images/photo.jpg' %}");
    expect(preg_replace('/\s+/', ' ', trim($twig->createTemplate($recipe)->render())))->toBe('photo photo /images 8443');
    $recipe = docsRecipe('template-guides/css-classes.md', '{% set conditions =');
    expect(preg_replace('/\s+/', ' ', trim($twig->createTemplate($recipe)->render())))->toBe('0 card 2');
    $recipe = docsRecipe('template-guides/colours.md', '{% set rotated =');
    $result = $twig->createTemplate($recipe . '{{ color_components(rotated, "hsla").hue }}')->render(['value' => 'hsla(359.75,100%,50%,1)', 'degrees' => 0.75]);
    expect(trim($result))->toEndWith('0.5');
});

it('executes the widow tag-list and flat navigation recipes', function() {
    $twig = Craft::$app->getView()->createTwig();
    $recipe = docsRecipe('template-guides/typography.md', 'html_widont(options) | raw');
    expect(preg_replace('/\s+/', ' ', trim($twig->createTemplate($recipe)->render())))->toBe('<p>Run&nbsp;the <code>npm install</code> command</p> <p>Run the&nbsp;<code>npm install</code>&nbsp;command</p>');
    expect(Typography::widont('<p>one <code>ignored words</code>two three four</p>', ['minWords' => 4, 'inlineTags' => ['code'], 'ignoredTags' => ['code']]))->toBe('<p>one <code>ignored words</code>two three&nbsp;four</p>');
    $recipe = docsRecipe('template-guides/html.md', '{% set parents = [] %}');
    $output = $twig->createTemplate($recipe)->render();
    expect($output)->toContain('href="#start" data-level="1"', 'href="#detail" data-level="2"', 'href="#more" data-level="2"', '<h3 id="detail">Detail</h3>');
});

it('executes the gradient stops recipe with the same results as a direct interpolation', function() {
    $recipe = docsRecipe('template-guides/colours.md', '{% set steps = 5 %}');
    $twig = Craft::$app->getView()->createTwig();
    $gradient = fn(int $steps) => implode(', ', array_map(strval(...), (new \OzdemirBurak\Iris\Color\Hex('#ff0000'))->gradient([new \OzdemirBurak\Iris\Color\Hex('#00ff00'), new \OzdemirBurak\Iris\Color\Hex('#0000ff')], $steps)));
    expect(trim($twig->createTemplate($recipe)->render()))->toBe($gradient(5));
    foreach ([1, 2, 4, 7] as $steps) {
        $template = str_replace('{% set steps = 5 %}', '{% set steps = ' . $steps . ' %}', $recipe);
        expect(trim($twig->createTemplate($template)->render()))->toBe($gradient($steps));
    }
});

it('compiles every Twig example in the docs', function(string $page) {
    preg_match_all('/```twig\n(.*?)\n```/s', file_get_contents(dirname(__DIR__, 2) . '/docs/' . $page), $blocks);
    $twig = Craft::$app->getView()->createTwig();
    // Stand-ins for the project extensions that the configuration examples define. They must be Closures:
    // Twig compiles a string callable such as 'strval' into the template class, and a later test that
    // compiles the same source in an environment of the same shape reuses that class.
    $project = projectEnvironment([
        'functions' => ['project_greeting' => fn(string $name = 'guest') => '', 'project_title' => fn() => ''],
        'filters' => ['project_shout' => fn($value) => strtoupper($value), 'project_label' => fn($value) => strval($value)],
        'tests' => ['project_positive' => fn($value) => true],
    ]);
    foreach ($blocks[1] as $index => $block) {
        // Compiling catches unknown functions, filters and tests, and Twig syntax errors, without needing each example's variables.
        try {
            (str_contains($block, 'project_') ? $project : $twig)->createTemplate($block);
        } catch (\Twig\Error\SyntaxError $error) {
            throw new RuntimeException("{$page}, Twig block " . ($index + 1) . ': ' . $error->getRawMessage());
        }
    }
    expect(true)->toBeTrue();
})->with(fn() => array_map(
    fn($path) => substr($path, strlen(dirname(__DIR__, 2) . '/docs/')),
    array_merge(...array_map(fn($folder) => glob(dirname(__DIR__, 2) . '/docs/' . $folder . '/*.md'), ['get-started', 'feature-tour', 'template-guides', 'user-guides', 'developers'])),
));
