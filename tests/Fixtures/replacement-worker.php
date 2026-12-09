<?php
require dirname(__DIR__) . '/runtime/bootstrap.php';
$mode = $argv[1] ?? '';
if (!in_array($mode, ['before','after'],true)) { throw new RuntimeException('before or after required.'); }
// Explicit original-plugin settings in this owned fixture app, not developer configuration.
if ($mode === 'before') {
    file_put_contents(CRAFT_CONFIG_PATH . '/curses.php', "<?php return ['profanities'=>['badword','foul'],'maskCharacter'=>'*'];\n");
    file_put_contents(CRAFT_CONFIG_PATH . '/minify.php', "<?php return ['disableTemplateMinifying'=>false,'disableDevModeMinifying'=>false];\n");
}
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
$app->getErrorHandler()->unregister();
$root=dirname(__DIR__,2);
$targets=json_decode(file_get_contents(__DIR__.'/replacement-targets.json'),true,512,JSON_THROW_ON_ERROR);
foreach($targets as $target) {
    $installed=$app->getPlugins()->isPluginInstalled($target['handle']);
    $present=\Composer\InstalledVersions::isInstalled($target['package']);
    if($mode==='before' && (!$installed||!$present))throw new RuntimeException('Original missing: '.$target['source']);
    if($mode==='after' && ($installed||$present))throw new RuntimeException('Original still present: '.$target['source']);
}
$cases=(static fn()=>require __DIR__.'/replacement-cases.php')();
$results=[];$migrated=[];$errors=[];$differences=[];
$expected=$mode==='after'?json_decode(file_get_contents(__DIR__.'/replacement-expected.json'),true,512,JSON_THROW_ON_ERROR):[];
foreach($cases as $name=>$case) {
    try { $results[$name]=$case[$mode](); }
    catch(Throwable $e) { $errors[$name]=get_class($e).': '.$e->getMessage();continue; }
    if($mode==='before') {
        try { $migrated[$name]=$case['after']();if($results[$name]!==$migrated[$name])$differences[$name]=['original'=>$results[$name],'forest'=>$migrated[$name]]; }
        catch(Throwable $e) { $errors[$name.'/migrated']=get_class($e).': '.$e->getMessage(); }
    } elseif(!array_key_exists($name,$expected)||$results[$name]!==$expected[$name])$differences[$name]=['original'=>$expected[$name]??null,'forest'=>$results[$name]];
}
foreach(['results'=>$results,'migrated'=>$migrated,'errors'=>$errors,'differences'=>$differences] as $kind=>$data) {
    $suffix=$kind==='results'?'':'-'.$kind;
    file_put_contents($root.'/.cache/verbb-tests/replacement-'.$mode.$suffix.'.json',json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_PRESERVE_ZERO_FRACTION)."\n");
}
echo json_encode(['mode'=>$mode,'cases'=>count($cases),'results'=>count($results),'errors'=>count($errors),'differences'=>count($differences)])."\n";
if($errors || ($mode==='after' && $differences))exit(1);
