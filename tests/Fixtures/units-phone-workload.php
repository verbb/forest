<?php
require dirname(__DIR__) . '/runtime/bootstrap.php';
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
$app->getErrorHandler()->unregister();
$twig = $app->getView()->createTwig();
\verbb\forest\Forest::$plugin->getExtensions()->getDeclarations('function');
$classes = [\PhpUnitsOfMeasure\PhysicalQuantity\Length::class, \libphonenumber\PhoneNumberUtil::class, \libphonenumber\geocoding\PhoneNumberOfflineGeocoder::class, \libphonenumber\PhoneNumberToCarrierMapper::class, \libphonenumber\PhoneNumberToTimeZonesMapper::class];
$result = ['loadedAtRegistration' => array_filter($classes, fn($class) => class_exists($class, false))];
$before = memory_get_usage();
$started = microtime(true);
\verbb\forest\helpers\Phone::parse('+44 20 7031 3000');
$result['parseMemoryBytes'] = memory_get_usage() - $before;
$result['parseSeconds'] = microtime(true) - $started;
$result['metadataLoadedAfterParse'] = array_filter(array_slice($classes, 2), fn($class) => class_exists($class, false));
$before = memory_get_usage();
$started = microtime(true);
$engine = \libphonenumber\PhoneNumberUtil::getInstance();
$regions = $engine->getSupportedRegions();
foreach ($regions as $region) {
    $number = $engine->getExampleNumber($region);
    if ($number === null) { continue; }
    $value = $engine->format($number, \libphonenumber\PhoneNumberFormat::E164);
    foreach (['description', 'carrier', 'timezones'] as $kind) {
        \verbb\forest\helpers\Phone::info($value, $kind);
    }
}
$result['metadataMemoryBytes'] = memory_get_usage() - $before;
$result['metadataSeconds'] = microtime(true) - $started;
$before = memory_get_usage();
$started = microtime(true);
for ($i = 0; $i < 1000; $i++) {
    \verbb\forest\helpers\Units::fraction($i / 7.123);
    \verbb\forest\helpers\Units::convert($i, 'C', 'F', 'temperature');
    \verbb\forest\helpers\Phone::parse('+44 20 7031 ' . (3000 + $i));
}
$result['repeatMemoryBytes'] = memory_get_usage() - $before;
$result['repeatSeconds'] = microtime(true) - $started;
$started = microtime(true);
\verbb\forest\helpers\Phone::find(substr(str_repeat('123456789012345678901234567890 invalid ', 1800), 0, 65536));
$result['searchSeconds'] = microtime(true) - $started;
$result['regions'] = count($regions);
echo json_encode($result, JSON_THROW_ON_ERROR);
