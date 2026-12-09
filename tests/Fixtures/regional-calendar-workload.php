<?php
require dirname(__DIR__) . '/runtime/bootstrap.php';
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
$app->getErrorHandler()->unregister();
use verbb\forest\helpers\Dates;
$base=memory_get_usage(true); memory_reset_peak_usage(); $start=hrtime(true); $valid=true; $records=0;
foreach(Dates::businessRegions() as $region) {
    foreach([1901,2026,2099] as $year) {
        $rows=Dates::businessHolidays($year,$region); $previous='';
        foreach($rows as $row) { $records++; $valid=$valid && str_starts_with($row['date'],(string)$year) && $row['date'] >= $previous && is_string($row['name']); $previous=$row['date']; }
    }
}
$coldMs=(hrtime(true)-$start)/1e6; $before=memory_get_usage(true); $start=hrtime(true); $stable=true;
for($i=0;$i<1000;$i++) {
    $stable=$stable && !Dates::businessIsDay('2026-03-09',['region'=>'au-vic']) && Dates::businessIsDay('2026-03-09',['region'=>'au-nsw']);
    $stable=$stable && Dates::businessIsDay('2026-03-09',['region'=>'au-vic','included'=>['2026-03-09']]);
}
echo json_encode(['regions'=>count(Dates::businessRegions()),'records'=>$records,'valid'=>$valid,'stable'=>$stable,'coldMs'=>$coldMs,'warmMs'=>(hrtime(true)-$start)/1e6,'retainedGrowthBytes'=>memory_get_usage(true)-$before,'peakDeltaBytes'=>max(0,memory_get_peak_usage(true)-$base)],JSON_THROW_ON_ERROR);
