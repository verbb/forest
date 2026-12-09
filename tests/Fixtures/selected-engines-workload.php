<?php
require dirname(__DIR__) . '/runtime/bootstrap.php';
$app = require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
$app->getErrorHandler()->unregister();
$app->getView()->createTwig();
\verbb\forest\Forest::$plugin->getExtensions()->getDeclarations('function');
$classes = [\Detection\MobileDetect::class, \voku\helper\HtmlMin::class, \JShrink\Minifier::class, \tubalmartin\CssMin\Minifier::class, \TailwindMerge\Support\Config::class];
// Upstream declares its facade in Composer files; its configuration and engine
// instance remain lazy. Verify the substantive tables rather than that facade.
$result = ['composerLoadedTailwindFacade'=>class_exists(\TailwindMerge\TailwindMerge::class,false), 'loadedAtRegistration'=>array_values(array_filter($classes,fn($name)=>class_exists($name,false)))];
// Warm immutable engine tables before measuring retained per-input memory.
\verbb\forest\helpers\Device::info('');
\verbb\forest\helpers\Profanity::has('hello');
\verbb\forest\helpers\CssClasses::tailwindMergeV3('p-2','p-4');
\verbb\forest\helpers\Minification::minify('<p>hello</p>');
$memory = memory_get_usage(); $started = microtime(true);
for ($i=0;$i<1000;$i++) {
    \verbb\forest\helpers\Device::info('Unknown user agent '.$i);
    \verbb\forest\helpers\CssClasses::tailwindMergeV3('p-2 custom-'.$i,'p-4');
    \verbb\forest\helpers\Profanity::mask('badword '.$i,'*',['badword']);
}
$result['repeatSeconds']=microtime(true)-$started;
$result['retainedBytes']=memory_get_usage()-$memory;
$started=microtime(true);
\verbb\forest\helpers\Profanity::has(substr(str_repeat('Ordinary clean text for processing. ',2000),0,65536));
$words=array_map(fn($i)=>'customword'.$i,range(1,1000));
\verbb\forest\helpers\Profanity::has(str_repeat('a',65536),$words);
$result['dictionarySeconds']=microtime(true)-$started;
$started=microtime(true);
$html=str_repeat('<p>Hello <b>world</b>!</p>',5000);
$output=\verbb\forest\helpers\Minification::minify($html);
$result['htmlSeconds']=microtime(true)-$started;
$result['htmlInputBytes']=strlen($html);
$result['htmlOutputBytes']=strlen($output);
echo json_encode($result,JSON_THROW_ON_ERROR);
