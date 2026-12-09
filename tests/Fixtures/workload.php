<?php
require dirname(__DIR__) . '/runtime/bootstrap.php';
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
$app->getErrorHandler()->unregister();
$twig = $app->getView()->createTwig();
$kind = $argv[1]; $size = (int)$argv[2];
$input = match ($kind) {
    'hyphenation' => str_repeat('hyphenation ', $size),
    'dates', 'regional-dates' => $size,
    'inline-css', 'markdown' => str_repeat('<h2>Forest</h2><p class="note">A <strong>useful</strong> toolkit.</p>', $size),
    'html' => implode('', array_map(fn($i) => '<h2>Heading ' . $i . '</h2><p>A paragraph with <b>marked up</b> content.</p>', range(1, $size))),
    'svg' => '<svg xmlns="http://www.w3.org/2000/svg">' . str_repeat('<path fill="red" d="M0 0L1 1"/>', $size) . '</svg>',
    'xml' => '<root>' . str_repeat('<record id="1"><name>Forest</name></record>', $size) . '</root>',
    'csv', 'collections' => array_map(fn($i) => ['id' => $i, 'name' => 'Forest, "' . $i . '"'], range(1, $size)),
    'unicode' => str_repeat('é👨‍👩‍👧‍👦 ', (int)ceil($size / 3)),
    'uri', 'color' => $size,
};
$source = match ($kind) {
    'regional-dates' => '{% for i in 1..input %}{{ business_add("2026-03-06", 1, {region:"au-vic"}) }}:{{ business_holidays_on("2026-07-14", "fr", "fr")[0].name }};{% endfor %}', 
    'hyphenation' => '{{ hyphenate(input, "en-us", {hyphen: "-"}) }}',
    'dates' => '{% set r = date_range("2026-01-01", "2026-02-01") %}{% for i in 1..input %}{{ date_range_split(r)|length }}:{{ business_add("2026-10-09", 1) }}:{{ cron_next("@daily", "2026-10-12") }};{% endfor %}',
    'inline-css' => '{{ html_inline_css(input, ".note{color:navy} strong{font-weight:bold}")|raw }}',
    'markdown' => '{{ html_to_markdown(input)|raw }}',
    'html' => '{% set html = heading_anchors(input) %}{{ table_of_contents(html)|length }}:{{ html_excerpt(html, 180)|length }}',
    'svg' => '{{ input|svg_replace_colors({red: "blue"})|svg_dimensions({width: 24, height: 24})|raw }}',
    'xml' => '{{ xml_encode(xml_decode(input))|raw }}',
    'csv' => '{{ csv_decode(csv_encode(input, true), true)|length }}',
    'collections' => '{{ difference_by(input, input|slice(0, input|length // 2), "id")|length }}',
    'unicode' => '{{ mask(input, 0, 4, "*")|length }}',
    'uri' => '{% for i in 1..input %}{{ uri_query("/search?a=1&a=2", {a: [i, i + 1]}) }}{% endfor %}',
    'color' => '{% for i in 1..input %}{{ mix("red", "blue", 50) }}{% endfor %}',
};
$template = $twig->createTemplate($source);
$base = memory_get_usage(true); memory_reset_peak_usage();
$cpuTime = static function(): float {
    $usage = getrusage();
    return ($usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec']) * 1000
        + ($usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec']) / 1000;
};
$cpuStart = $cpuTime();
$start = hrtime(true); $output = $template->render(['input' => $input]); $ms = (hrtime(true) - $start) / 1e6;
$cpuMs = $cpuTime() - $cpuStart;
$checks = match ($kind) {
    'regional-dates' => substr_count($output, '2026-03-10T00:00:00.000000+00:00:Fête nationale;') === $size,
    'hyphenation' => substr_count($output, 'hy-phen-ation') === $size,
    'dates' => substr_count($output, '31:2026-10-12T00:00:00.000000+00:00:2026-10-13T00:00:00.000000+00:00;') === $size,
    'inline-css' => substr_count($output, 'color: navy;') === $size,
    'markdown' => substr_count($output, '## Forest') === $size && substr_count($output, '**useful**') === $size,
    'html' => str_starts_with($output, $size . ':'),
    'svg' => substr_count($output, 'fill="blue"') === $size,
    'xml' => substr_count($output, '<record') === $size,
    'csv' => $output === (string)$size,
    'collections' => $output === (string)($size - intdiv($size, 2)),
    'unicode' => strlen($output) > 0,
    'uri' => substr_count($output, '/search?') === $size,
    'color' => substr_count($output, '#800080') === $size,
};
echo json_encode(['kind' => $kind, 'size' => $size, 'elapsedMs' => $ms, 'cpuMs' => $cpuMs, 'inputBytes' => strlen(serialize($input)), 'outputBytes' => strlen($output), 'peakDeltaBytes' => max(0, memory_get_peak_usage(true) - $base), 'valid' => $checks, 'sha256' => hash('sha256', $output)], JSON_THROW_ON_ERROR);
