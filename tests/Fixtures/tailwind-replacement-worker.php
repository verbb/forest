<?php
require dirname(__DIR__).'/runtime/bootstrap.php';
$app=require CRAFT_VENDOR_PATH.'/craftcms/cms/bootstrap/console.php';$app->getErrorHandler()->unregister();
$mode=$argv[1]??'';$old=$mode==='before';
if($app->getPlugins()->isPluginInstalled('tailwind-merge')!==$old || \Composer\InstalledVersions::isInstalled('byjam/craft-tailwind-merge')!==$old)throw new RuntimeException('Original installation state incorrect.');
$twig=$app->getView()->getTwig();$results=[];
$inputs=[['p-2 p-4',null],['px-4 py-2 text-red-500','p-1 text-blue-500'],['hover:p-2','hover:p-4'],['sm:p-2 md:p-4','sm:p-8'],['!p-2','!p-4'],['p-[10px]','p-[20px]'],['text-sm/6','text-lg/7'],['bg-red-500','bg-[#00ff00]'],['border-2 border-red-500','border-4 border-blue-500'],['rounded rounded-lg','rounded-none'],['flex block','inline-flex'],['w-10 h-10','w-full'],['-mt-2','mt-4'],['group-hover:text-red-500','group-hover:text-blue-500'],['[&>*]:p-2','[&>*]:p-4'],['unknown custom','custom other'],['',''],['p-2 p-4 p-2',null],['overflow-hidden','overflow-auto'],['inset-0','top-2'],['font-bold font-sans','font-light font-serif'],['grid-cols-2','grid-cols-3'],['ring-2 ring-red-500','ring-4 ring-blue-500'],['opacity-50','opacity-100'],['z-10','z-20'],['space-x-2','space-x-4'],['duration-100','duration-300'],['transition-all','transition-colors']];
foreach($inputs as $i=>[$a,$b])$results[$i]=$twig->createTemplate($old?'{{ twMerge(a,b) }}':'{{ forest.tailwind_merge_v3(a,b) }}')->render(compact('a','b'));
$path=dirname(__DIR__,2).'/.cache/verbb-tests/tailwind-before.json';
if($old)file_put_contents($path,json_encode($results,JSON_PRETTY_PRINT)."\n");
else { $expected=json_decode(file_get_contents($path),true);$diff=[];foreach($results as $i=>$r)if($r!==$expected[$i])$diff[$i]=[$expected[$i],$r];if($diff)throw new RuntimeException(json_encode($diff)); }
echo count($results)." $mode Tailwind cases passed.\n";
