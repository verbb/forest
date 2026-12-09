<?php
require dirname(__DIR__) . '/runtime/bootstrap.php';
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
$app->getErrorHandler()->unregister();
use verbb\forest\helpers\Hyphenation;
$base = memory_get_usage(true); memory_reset_peak_usage(); $start = hrtime(true);
$valid = true; $languages = Hyphenation::languages();
$text = 'Hyphenation Übertragung éléphant українська Ελληνικά العربية';
foreach ($languages as $language) {
    $result = Hyphenation::text($text, $language);
    $valid = $valid && mb_check_encoding($result, 'UTF-8') && str_replace("\u{00AD}", '', $result) === $text;
}
$coldMs = (hrtime(true) - $start) / 1e6;
// Exercise alternating retained dictionaries and per-call exception/options state.
$stable = true; $start = hrtime(true); $retained = memory_get_usage(true);
for ($i = 0; $i < 1000; $i++) {
    $language = $i % 2 ? 'en-us' : 'en-gb';
    $result = Hyphenation::text('hyphenation', $language, ['hyphen' => '-', 'exceptions' => [$i % 2 ? 'hyphen-ation' : 'hy-phenation']]);
    $stable = $stable && $result === ($i % 2 ? 'hyphen-ation' : 'hy-phenation');
}
echo json_encode(['languages' => count($languages), 'valid' => $valid, 'stable' => $stable, 'coldMs' => $coldMs, 'warmMs' => (hrtime(true) - $start) / 1e6, 'retainedGrowthBytes' => memory_get_usage(true) - $retained, 'peakDeltaBytes' => memory_get_peak_usage(true) - $base], JSON_THROW_ON_ERROR);
