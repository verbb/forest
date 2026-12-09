<?php
require dirname(__DIR__) . '/runtime/bootstrap.php';
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
$app->getErrorHandler()->unregister();
$twig = $app->getView()->createTwig();
$template = $twig->createTemplate('{% set html = heading_anchors("<h2>Forest</h2><p>One two three.</p>") %}{{ table_of_contents(html)|json_encode }}|{{ html|html_excerpt(10) }}|{{ color("red") }}|{{ uri_query("/p", {tag: ["a", "b"]}) }}|{{ csv_encode([[1, "two"]]) }}|{{ forest.get({name: "Ada"}, "name") }}');
$expected = $template->render();
for ($i = 0; $i < 25; $i++) { $template->render(); }
gc_collect_cycles(); $base = memory_get_usage(true); $stable = true;
for ($i = 0; $i < 1000; $i++) { $stable = ($template->render() === $expected) && $stable; }
gc_collect_cycles(); $pageGrowth = memory_get_usage(true) - $base;
$refs = []; $base = memory_get_usage(true);
for ($i = 0; $i < 100; $i++) {
    $environment = $app->getView()->createTwig();
    $environment->createTemplate('{{ forest.before("a/b", "/") }}')->render();
    $refs[] = WeakReference::create($environment);
    unset($environment); gc_collect_cycles();
}
$environmentGrowth = memory_get_usage(true) - $base;
$alive = count(array_filter($refs, fn($reference) => $reference->get() !== null));
$samples = [];
foreach ([false, true] as $forest) {
    $environment = new \Twig\Environment(new \Twig\Loader\ArrayLoader());
    if ($forest) {
        $environment->addExtension(new \verbb\forest\web\twig\Extension($environment));
    }
    $plain = $environment->createTemplate('<h1>{{ title }}</h1>{% for row in rows %}<p>{{ row }}</p>{% endfor %}');
    $context = ['title' => 'Forest', 'rows' => range(1, 25)];
    for ($i = 0; $i < 25; $i++) { $plain->render($context); }
    $times = [];
    for ($i = 0; $i < 100; $i++) { $start = hrtime(true); $plain->render($context); $times[] = (hrtime(true) - $start) / 1e6; }
    sort($times); $samples[$forest ? 'forest' : 'baseline'] = ['p50Ms' => $times[49], 'p95Ms' => $times[94]];
}
echo json_encode(['stableOutput' => $stable, 'renders' => 1000, 'pageGrowthBytes' => $pageGrowth, 'environments' => 100, 'environmentGrowthBytes' => $environmentGrowth, 'liveEnvironments' => $alive, 'plainRender' => $samples, 'addedP95Ms' => $samples['forest']['p95Ms'] - $samples['baseline']['p95Ms']], JSON_THROW_ON_ERROR);
