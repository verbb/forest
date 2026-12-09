<?php
use verbb\forest\helpers\{CssClasses,Device,Html,Minification,Obfuscation,Profanity,Typography,Media,Collections,Svg};
$cases = [];
$add = function(string $target, string $name, Closure $before, Closure $after) use (&$cases) { $cases[$target . '/' . $name] = compact('before','after'); };
$render = fn($template, $context=[]) => Craft::$app->getView()->getTwig()->createTemplate($template)->render($context);
$call = function($name, ...$args) use ($render) { $json = $render('{{ forest.' . $name . '(...args)|json_encode(constant("JSON_PRESERVE_ZERO_FRACTION"))|raw }}', ['args'=>$args]); return json_decode($json, true, 512, JSON_THROW_ON_ERROR); };
$uaCases = [
    '', 'Unknown client',
    'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1',
    'Mozilla/5.0 (iPad; CPU OS 16_4 like Mac OS X) AppleWebKit/605.1.15 Version/16.4 Mobile/15E148 Safari/604.1',
    'Mozilla/5.0 (Linux; Android 13; Pixel 7) AppleWebKit/537.36 Chrome/110.0.0.0 Mobile Safari/537.36',
    'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36',
    'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15) AppleWebKit/605.1.15 Version/17.0 Safari/605.1.15',
];
foreach ($uaCases as $i=>$ua) {
    foreach (['isMobile'=>'mobile','isTablet'=>'tablet','isPhone'=>'phone','isiPad'=>'iPad','isiOS'=>'iOS','isiPadOS'=>'iPadOS','isAndroidOS'=>'AndroidOS'] as $method=>$rule) {
        $add('device-detect', "$i/$method", function() use ($ua,$method) {
            $old=$_SERVER['HTTP_USER_AGENT']??null; $_SERVER['HTTP_USER_AGENT']=$ua;
            try { return (new \leowebguy\devicedetect\variables\DetectVariable())->$method(); }
            finally { if($old===null)unset($_SERVER['HTTP_USER_AGENT']);else $_SERVER['HTTP_USER_AGENT']=$old; }
        }, fn()=>$call('device_is',$rule,$ua));
    }
    $add('device-detect', "$i/getUserAgent", function() use ($ua) { $_SERVER['HTTP_USER_AGENT']=$ua; return (new \leowebguy\devicedetect\variables\DetectVariable())->getUserAgent(); }, fn()=>$call('device_info',$ua)['userAgent']);
    foreach (['isMobile'=>'mobile','isTablet'=>'tablet','isPhone'=>'phone'] as $method=>$rule) {
        $add('mobile-detect', "$i/$method", function() use($ua,$method) { $s=new \superbig\mobiledetect\services\MobileDetectService();$s->setUserAgent($ua);$s->setHttpHeaders([]);return $s->$method();}, fn()=>$call('device_is',$rule,$ua));
    }
    foreach (['iOS','AndroidOS','Chrome','Safari','Bot','unknown'] as $rule) {
        $add('mobile-detect', "$i/is-$rule", function() use($ua,$rule) { $s=new \superbig\mobiledetect\services\MobileDetectService();$s->setUserAgent($ua);$s->setHttpHeaders([]);return $s->is($rule);}, fn()=>$call('device_is',$rule,$ua));
    }
    foreach (['iOS','Android','Chrome','Version'] as $component) foreach (['text','float'] as $type) {
        $add('mobile-detect', "$i/version-$component-$type", function() use($ua,$component,$type) { $s=new \superbig\mobiledetect\services\MobileDetectService();$s->setUserAgent($ua);return $s->version($component,$type);}, fn()=>$call('device_version',$component,$ua,$type==='text'?'string':'float'));
    }
    $add('mobile-detect', "$i/match", function() use($ua) { $s=new \superbig\mobiledetect\services\MobileDetectService();return $s->match('iphone|android',$ua);}, fn()=>($call('regex_match',$ua,'/iphone|android/is') !== null));
    $add('mobile-detect', "$i/UA-headers", function() use($ua) { $s=new \superbig\mobiledetect\services\MobileDetectService();$s->setUserAgent($ua);$s->setHttpHeaders(['HTTP_X_CUSTOM'=>'test']);return [$s->getUserAgent(),$s->getHttpHeaders()];}, fn()=>[$call('device_info',$ua,['X-Custom'=>'test'])['userAgent'],$call('device_info',$ua,['X-Custom'=>'test'])['headers']]);
}
foreach (['getVersion'=>'version','getMobileHeaders'=>'mobileHeaders','getCloudFrontHeaders'=>'cloudFrontHeaders'] as $method=>$kind) {
    $add('mobile-detect',$method,fn()=>(new \superbig\mobiledetect\services\MobileDetectService())->$method(),fn()=>$call('device_data',$kind));
}
foreach ([['HTTP_CLOUDFRONT_IS_MOBILE_VIEWER'=>'true'],['HTTP_CLOUDFRONT_IS_TABLET_VIEWER'=>'true'],['HTTP_CLOUDFRONT_IS_DESKTOP_VIEWER'=>'true'],['HTTP_X_OPERAMINI_PHONE_UA'=>$uaCases[2]]] as $i=>$headers) {
    $add('mobile-detect',"headers-$i",function()use($headers){$s=new \superbig\mobiledetect\services\MobileDetectService();$s->setUserAgent('');$s->setHttpHeaders($headers);return [$s->isMobile(),$s->isTablet(),$s->isPhone(),$s->getUserAgent()];},function()use($call,$headers){$v=$call('device_info','',$headers);return [$v['mobile'],$v['tablet'],$v['phone'],$v['userAgent']];});
}
$words=['badword','foul'];
foreach (['','0','clean words','badword','BADWORD!','badwords','a b.a.d.w.o.r.d here','b@dw0rd','bbaaddwwoorrdd','a foul, badword.','badword\nfoul'] as $i=>$text) {
    $add('curses',"has-$i",fn()=>(new \simplygoodwork\curses\services\ProfanityService())->hasProfanity($text),fn()=>$call('profanity_has',$text,$words));
    foreach ([null,'#','','xx'] as $j=>$mask) {
        $add('curses',"mask-$i-$j",fn()=>(new \simplygoodwork\curses\services\ProfanityService())->maskProfanity($text,$mask),fn()=>$call('profanity_mask',$text,$mask??'*',$words));
    }
}
foreach (['getAllWords'=>$words,'getWordCount'=>2,'getDefaultMaskCharacter'=>'*'] as $method=>$expected) {
    $add('curses',$method,fn()=>(new \simplygoodwork\curses\services\ProfanityService())->$method(),fn()=>$expected);
}
foreach ([['css','cssMin','/* comment */ p { color: red; margin: 0px; }'],['js','jsMin','// comment' . "\n" . 'var answer = 1 + 2;'],['html','htmlMin','<div>  Hello   <b>world</b> </div>'],['all','minify','<div><!--gone--><style>p { color: red; }</style><script>var a = 1;</script></div>']] as [$mode,$method,$input]) {
    $add('minify',$mode,fn()=>(new \nystudio107\minify\services\MinifyService())->$method($input),fn()=>$call('minify',$input,$mode));
}
foreach (['all'=>'','html'=>'html','css'=>'css','js'=>'js'] as $mode=>$tag) {
    $input=['all'=>'<p>Hello</p>','html'=>'<p>Hello</p>','css'=>'p { color: red; }','js'=>'var a = 1;'][$mode];
    $add('minify',"tag-$mode",fn()=>$render('{% minify '.$tag.' %}'.$input.'{% endminify %}'),fn()=>$render("{% apply minify('$mode')|raw %}".$input.'{% endapply %}'));
}
foreach ([['a','b'],['card',['large','blue']],['a',false,null,0,'0',2], [['card'=>true,'hidden'=>false]],['a a','a'],[['one',['two']]],['',null]] as $i=>$args) {
    $add('classnames',"inputs-$i",fn()=>(new \viget\classnames\twigextensions\ClassnamesTwigExtension())->classNames(...$args),fn()=>$call('cx',...$args));
}
foreach (['','Hello world and more words.','<p>Hello <em>world</em> and more words.</p>','One, two! three.','Unbrokenword','Résumé &amp; words'] as $i=>$text) foreach ([4,12,200] as $limit) foreach ([false,true] as $force) {
    $add('craft-excerptify',"$i/$limit/".(int)$force,fn()=>(new \belniakmedia\craftExcerptify\twigextensions\ExcerptifyTwigExtension())->excerptify($text,$limit,$force),fn()=>$call('html_excerpt',$text,$limit,'',['wordBoundary'=>!$force,'allowedTags'=>[]]));
}
foreach (['One two three four','One two three','<p>One two <em>three</em> four</p>','<p>One two three four<br>Five six seven eight</p>','one two well-known friend'] as $i=>$text) foreach ([2,3] as $wordsCount) {
    $add('remarry',"$i/$wordsCount",fn()=>(new \belniakmedia\remarrytwigfilter\twigextensions\RemarryTwigFilterTwigExtension())->remarry($text,['numWords'=>$wordsCount,'preventHyphenBreaks'=>false]),fn()=>$call('html_widont',$text,['words'=>$wordsCount,'minWords'=>4,'squish'=>true,'hyphens'=>false,'beforeBreak'=>true]));
}
foreach (['asort','arsort','ksort','krsort','sort','rsort','natsort','natcasesort'] as $method) foreach ([SORT_REGULAR,SORT_STRING,SORT_NUMERIC] as $flag) {
    $data=['z'=>'item10','b'=>'Item2','a'=>'item1','d'=>'item1'];
    $add('supersort',"$method/$flag",fn()=>\TopShelfCraft\SuperSort\Sorter::superSort($data,$method,null,$flag),fn()=>$call('sort_values',$data,$method,[SORT_REGULAR=>'regular',SORT_NUMERIC=>'numeric',SORT_STRING=>'string',SORT_LOCALE_STRING=>'locale',SORT_NATURAL=>'natural',SORT_STRING|SORT_FLAG_CASE=>'string_ignore_case',SORT_NATURAL|SORT_FLAG_CASE=>'natural_ignore_case'][$flag]));
}
foreach (['sortas'=>'asort','rsortas'=>'arsort','natsortas'=>'natsort','natcasesortas'=>'natcasesort','customordersortas'=>'custom'] as $old=>$new) {
    $data=['a'=>['rank'=>'item10'],'b'=>['rank'=>'item2'],'c'=>['rank'=>'item1']];
    $add('supersort',$old,fn()=>\TopShelfCraft\SuperSort\Sorter::superSort($data,$old,'{rank}',SORT_REGULAR,['item2']),fn()=>$call('sort_values',$data,$new,'regular','rank',['item2']));
}
foreach (['customordersort'=>'custom','customorderksort'=>'customKeys'] as $old=>$new) {
    $data=['a'=>'third','b'=>'first','c'=>'second'];$order=$new==='custom'?['first']:['b'];
    $add('supersort',$old,fn()=>\TopShelfCraft\SuperSort\Sorter::superSort($data,$old,null,SORT_REGULAR,$order),fn()=>$call('sort_values',$data,$new,'regular',null,$order));
}
$youtube=['https://youtu.be/dQw4w9WgXcQ','https://www.youtube.com/watch?v=dQw4w9WgXcQ','youtube.com/watch?vi=dQw4w9WgXcQ','https://www.youtube.com/shorts/dQw4w9WgXcQ','https://www.youtube.com/embed/dQw4w9WgXcQ','https://www.youtube.com/v/dQw4w9WgXcQ'];
$vimeo=['https://vimeo.com/123456789','https://player.vimeo.com/video/123456789'];
foreach (array_merge($youtube,$vimeo,['https://example.com/','']) as $i=>$url) {
    foreach (['getYoutubeId'=>'youtube','getVimeoId'=>'vimeo','getVideoId'=>null,'isYoutube'=>'youtube','isVimeo'=>'vimeo'] as $method=>$provider) {
        $add('video-utils',"$i/$method",fn()=>(new \aodihis\videoutils\twigextensions\VideoUtilsTwigExtension())->$method($url),function()use($call,$url,$provider,$method){$v=$call('media_url',$url);$valid=$v && (!$provider||$v['provider']===$provider);return str_starts_with($method,'is')?(bool)$valid:($valid?$v['id']:'');});
    }
    if ($i < 8) foreach ([false,'no-cookie'] as $privacy) {
        $method=$i<6?'generateYoutubeEmbedUrl':'generateVimeoEmbedUrl';
        $add('video-utils',"$i/$method/".(int)(bool)$privacy,fn()=>(new \aodihis\videoutils\twigextensions\VideoUtilsTwigExtension())->$method($url,$privacy),fn()=>$call('media_embed',$url,(bool)$privacy));
        $add('video-utils',"$i/generateVideoEmbedUrl/".(int)(bool)$privacy,fn()=>(new \aodihis\videoutils\twigextensions\VideoUtilsTwigExtension())->generateVideoEmbedUrl($url,$privacy),fn()=>$call('media_embed',$url,(bool)$privacy));
    }
}
foreach (['email','obfuscate'] as $method) foreach (['hello@example.com','tést@example.com'] as $i=>$text) {
    $add('datastone-obfuscate',"$method/$i",fn()=>html_entity_decode((string)(new \datastone\obfuscate\services\DatastoneObfuscateService())->$method($text),ENT_QUOTES|ENT_HTML5,'UTF-8'),fn()=>html_entity_decode((string)Obfuscation::obfuscate($text),ENT_QUOTES|ENT_HTML5,'UTF-8'));
}
require_once dirname(__DIR__) . '/Support/project-environment.php';
foreach ([null,false,'',[],0,'0','yes',[1]] as $i=>$value) {
    $add('empty-coalesce',"value-$i",function()use($value){$t=new \Twig\Environment(new \Twig\Loader\ArrayLoader());$t->addExtension(new \nystudio107\emptycoalesce\twigextensions\EmptyCoalesceTwigExtension());return $t->createTemplate('{{ (value ??? "fallback")|json_encode|raw }}')->render(['value'=>$value]);},fn()=>$render('{{ (value ??? "fallback")|json_encode|raw }}',['value'=>$value]));
}
$toolboxConfig=['functions'=>['project_upper'=>'strtoupper','project_sum'=>fn($a,$b)=>$a+$b,'project_sort'=>function(array &$v){sort($v);return $v;}], 'filters'=>['project_trim'=>'trim'], 'tests'=>['project_even'=>fn($v)=>$v%2===0], 'globals'=>['project_brand'=>'Forest']];
foreach (["{{ project_upper('hello') }}","{{ project_sum(2,3) }}","{{ '  hello  '|project_trim }}","{{ 4 is project_even ? 'yes':'no' }}","{{ project_brand }}","{% set v=[3,1] %}{{ project_sort(v)|join }}|{{ v|join }}"] as $i=>$template) {
    $add('twig-toolbox',"configuration-$i",function()use($toolboxConfig,$template,$i){\oofbar\twigtoolbox\TwigToolbox::getInstance()->setSettings($toolboxConfig);$t=new \Twig\Environment(new \Twig\Loader\ArrayLoader());$t->addExtension(new \oofbar\twigtoolbox\twig\ToolboxExtension());try{return $t->createTemplate($template)->render();}catch(\Twig\Error\RuntimeError $e){if($i===5 && str_contains($e->getMessage(),'could not be passed by reference'))return ['originalError'=>'Reference argument is rejected by original Twig compilation'];throw $e;}},fn()=>projectEnvironment($toolboxConfig)->createTemplate($template)->render());
}
$svg='<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path fill="red" stroke="blue" d="M0 0"/><path fill="none"/></svg>';
$xml=function($value){$d=new DOMDocument();$d->loadXML(trim($value));return $d->C14N();};
foreach (['currentColor','#123456'] as $colour) {
    $add('svg-toolkit','paint-'.$colour,fn()=>$xml((new \solvras\craftsvgtoolkit\services\SvgToolkit())->replaceAllColors($svg,$colour)),fn()=>$xml($call('svg_recolor',$svg,$colour)));
    $add('svg-toolkit','replace-'.$colour,fn()=>$xml((new \solvras\craftsvgtoolkit\services\SvgToolkit())->replaceSpecificColor($svg,'red',$colour)),fn()=>$xml($call('svg_replace_colors',$svg,['red'=>$colour])));
}
foreach (['addClass'=>['class'=>'icon'],'addRoleImg'=>['role'=>'img']] as $method=>$attrs) {
    $add('svg-toolkit',$method,fn()=>$xml((new \solvras\craftsvgtoolkit\services\SvgToolkit())->$method($svg,...($method==='addClass'?['icon']:[]))),fn()=>$xml($call('svg_attributes',$svg,$attrs)));
}
$titleSummary=function($markup){$d=new DOMDocument();$d->loadXML(trim($markup));$title=$d->getElementsByTagName('title')->item(0);return [$title->textContent,$d->documentElement->getAttribute('aria-labelledby')===$title->getAttribute('id'),$d->getElementsByTagName('path')->length];};
foreach (['Status','A simple title'] as $title) {
    $add('svg-toolkit','title-'.$title,fn()=>$titleSummary((new \solvras\craftsvgtoolkit\services\SvgToolkit())->setTitle($svg,$title)),fn()=>$titleSummary($call('svg_title',$svg,$title,'test-title')));
}
$add('svg-toolkit','xml-declaration',fn()=>(new \solvras\craftsvgtoolkit\services\SvgToolkit())->removeXmlDeclaration('<?xml version="1.0"?>'.$svg),fn()=>$svg);
$fixture=__DIR__.'/svg/replacement.svg';
foreach (['', 'custom'] as $class) foreach ([false,true] as $sanitize) {
    $add('inline-svg','native-'.$class.'-'.(int)$sanitize,function()use($fixture,$class,$sanitize){\club\inlinesvg\InlineSvg::getInstance()->setSettings(['paths'=>[dirname($fixture)],'class'=>'icon']);return (string)(new \club\inlinesvg\services\InlineSvg())->render('replacement',$class,['sanitize'=>$sanitize,'namespace'=>false]);},function()use($fixture,$class,$sanitize,$render){return $render("{{ svg(file, sanitize=sanitize, namespace=false)|svg_attributes({class: classes})|raw }}",['file'=>$fixture,'sanitize'=>$sanitize,'classes'=>trim('icon '.$class)]);});
}
foreach (['<h1>Start</h1><h3>Detail</h3><h3>More</h3>','<h2>Résumé <em>One</em></h2><h2>Next</h2>','<p>No headings</p>'] as $i=>$html) foreach ([false,true] as $strip) {
    $add('table-of-contents',"$i/".(int)$strip,function()use($html,$strip){$r=(new \craftsnippets\tableofcontents\variables\TableOfContentsVariable())->getLinks($html,'h1,h2,h3','fr',$strip);return array_map(fn($x)=>['text'=>(string)$x->text,'id'=>$x->id,'level'=>$x->level,'hash'=>$x->hash],$r??[]);},function()use($call,$html,$strip){$rows=$call('table_of_contents',$html,['tags'=>['h1','h2','h3'],'language'=>'fr','htmlLabels'=>!$strip,'flat'=>true]);$previous=0;$out=[];foreach($rows as $i=>$row){$level=$i?min($row['level'],$previous+1):$row['level'];$previous=$level;$out[]=['text'=>$row['text'],'id'=>$row['id'],'level'=>$level,'hash'=>'#'.$row['id']];}return $out;});
}

$decodeOriginal=function($html){$p=proc_open(['node',__DIR__.'/enkoder-render.cjs'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);fwrite($pipes[0],$html);fclose($pipes[0]);$out=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($p)!==0)throw new RuntimeException($error);return $out;};
$domSummary=function($html){$d=(new \Masterminds\HTML5())->loadHTMLFragment($html);$walk=function($n)use(&$walk){if($n instanceof DOMText)return $n->textContent;if($n instanceof DOMElement){$attrs=[];foreach($n->attributes as $a)$attrs[$a->name]=$a->value;ksort($attrs);return [$n->tagName,$attrs,array_map($walk,iterator_to_array($n->childNodes))];}return array_map($walk,iterator_to_array($n->childNodes));};return $walk($d);};
foreach (['enkodeFilter'=>'text','enkodeEmailsFilter'=>'emails','enkodeMailtosFilter'=>'mailtos','enkodePlaintextEmailsFilter'=>'plaintext'] as $method=>$mode) foreach (['Hello world','<p>hello@example.com</p>','<a class="mail" href="mailto:team@example.com?subject=Hi">Contact team</a>'] as $i=>$html) {
    $add('obfuscator',"$method/$i",fn()=>$domSummary($decodeOriginal((string)(new \miranj\obfuscator\twigextensions\ObfuscatorTwigExtension())->$method(Craft::$app->getView()->getTwig(),$html))),fn()=>$domSummary($call('obfuscate_html',$html,$mode,true)));
}

// Exercise all minifier disable policies with the original service re-created after each setting change.
foreach (['disableTemplateMinifying','disableDevModeMinifying'] as $setting) {
    $add('minify',$setting,function()use($setting){$s=\nystudio107\minify\Minify::$plugin->getSettings();$old=$s->$setting;$s->$setting=true;$general=Craft::$app->getConfig()->getGeneral();$dev=$general->devMode;$general->devMode=true;try{return (new \nystudio107\minify\services\MinifyService())->minify('<p>  Spaced  </p>');}finally{$s->$setting=$old;$general->devMode=$dev;}},fn()=>$call('minify','<p>  Spaced  </p>','all',[],false));
}
foreach ([['em'],['p','em']] as $j=>$tags) foreach ([false,true] as $force) foreach ([false,true] as $trim) {
    $text='<p>One, <em>two</em> three four.</p>';
    $add('craft-excerptify',"tags-$j-".(int)$force.'-'.(int)$trim,fn()=>(new \belniakmedia\craftExcerptify\twigextensions\ExcerptifyTwigExtension())->excerptify($text,12,$force,$tags,$trim),fn()=>$call('html_excerpt',$text,12,'',['wordBoundary'=>!$force,'allowedTags'=>$tags,'trimPunctuation'=>$trim]));
}
foreach ([true,false] as $squish) foreach ([true,false] as $hyphens) {
    $text='One  two well-known friend';
    $add('remarry','options-'.(int)$squish.'-'.(int)$hyphens,fn()=>(new \belniakmedia\remarrytwigfilter\twigextensions\RemarryTwigFilterTwigExtension())->remarry($text,['numWords'=>2,'minimumWordCount'=>4,'removeExtraSpaces'=>$squish,'preventHyphenBreaks'=>$hyphens]),fn()=>$call('html_widont',$text,['words'=>2,'minWords'=>4,'squish'=>$squish,'hyphens'=>$hyphens]));
}
$callableObject=new class {public function __invoke($v){return $v*2;} public function plus($v){return $v+2;}};
foreach ([$callableObject,[$callableObject,'plus'],static fn($v)=>$v*3] as $i=>$callable) {
    $configuration=['functions'=>['project_callable'=>$callable]];
    $add('twig-toolbox',"callable-$i",function()use($configuration){\oofbar\twigtoolbox\TwigToolbox::getInstance()->setSettings($configuration);$t=new \Twig\Environment(new \Twig\Loader\ArrayLoader());$t->addExtension(new \oofbar\twigtoolbox\twig\ToolboxExtension());return $t->createTemplate('{{ project_callable(4) }}')->render();},fn()=>projectEnvironment($configuration)->createTemplate('{{ project_callable(4) }}')->render());
}
foreach ([null,'Contact','A "quote"'] as $i=>$label) {
    $summariseLink=function($html)use($domSummary){$tree=$domSummary($html);foreach($tree as &$node){if(is_array($node)&&$node[0]==='a')unset($node[1]['onclick']);}return $tree;};
    $add('datastone-obfuscate',"mailto-$i",fn()=>$summariseLink((string)(new \datastone\obfuscate\services\DatastoneObfuscateService())->mailto('hello@example.com',$label,['class'=>'mail','title'=>'Contact'])),fn()=>$summariseLink((string)Obfuscation::email('hello@example.com',$label,['class'=>'mail','title'=>'Contact'])));
}
$add('datastone-obfuscate','attributes',fn()=>(new \datastone\obfuscate\services\DatastoneObfuscateService())->attributes(['class'=>'mail','title'=>'Contact']),fn()=>\craft\helpers\Html::renderTagAttributes(['class'=>'mail','title'=>'Contact']));
$add('datastone-obfuscate','entities',fn()=>(new \datastone\obfuscate\services\DatastoneObfuscateService())->entities('<b>Text & "quotes"</b>'),fn()=>\craft\helpers\Html::encode('<b>Text & "quotes"</b>',false));
foreach (['<svg xmlns="http://www.w3.org/2000/svg"><path fill="red"/></svg>','<?xml version="1.0"?><svg xmlns="http://www.w3.org/2000/svg"><path fill="red"/></svg>'] as $i=>$markup) {
    $add('svg-toolkit',"combined-$i",fn()=>$xml((new \solvras\craftsvgtoolkit\services\SvgToolkit())->svgToolkit($markup,['class'=>'icon','color'=>'blue','replaceColor'=>['blue'=>'green']])),fn()=>$xml(Svg::replaceColors(Svg::recolor(Svg::attributes((string)\craft\helpers\Html::svg($markup,true),['class'=>'icon','role'=>'img']),'blue'),['blue'=>'green'])));
}

$comparison=new class {public function compare($a,$b){return $a<=>$b;}};
foreach (['uasort','uasortas','shuffle'] as $method) {
    $data=$method==='uasortas'?['a'=>['rank'=>3],'b'=>['rank'=>1],'c'=>['rank'=>2]]:['a'=>3,'b'=>1,'c'=>2];
    $add('supersort',$method,function()use($data,$method,$comparison){mt_srand(428);return \TopShelfCraft\SuperSort\Sorter::superSort($data,$method,$method==='uasortas'?'{rank}':null,SORT_REGULAR,[$comparison,'compare']);},function()use($data,$method,$call,$render){mt_srand(428);return $method==='shuffle'?$call('sort_values',$data,'shuffle'):json_decode($render('{{ items|sort((a,b) => '.($method==='uasortas'?'a.rank <=> b.rank':'a <=> b').')|json_encode|raw }}',['items'=>$data]),true);});
}
$add('video-utils','live-chat',function()use($youtube){Craft::$app->getUrlManager()->setHostInfo('https://example.test');return (new \aodihis\videoutils\twigextensions\VideoUtilsTwigExtension())->generateYoutubeLiveChatUrl($youtube[0]);},fn()=>$call('youtube_chat',$youtube[0],'example.test'));
foreach ([false,true] as $ns) {
    $add('inline-svg','namespace-'.(int)$ns,function()use($fixture,$ns,$xml){\club\inlinesvg\InlineSvg::getInstance()->setSettings(['paths'=>[dirname($fixture)],'class'=>'icon']);return $xml((string)(new \club\inlinesvg\services\InlineSvg())->render('replacement',['class'=>'override','width'=>'24','sanitize'=>true,'namespace'=>$ns]));},fn()=>$xml($render("{{ svg(file, sanitize=true, namespace=ns)|svg_attributes({class:'override',width:24})|raw }}",['file'=>$fixture,'ns'=>$ns])));
}
$asset=new class extends \craft\elements\Asset {public function getContents():string{return '<svg xmlns="http://www.w3.org/2000/svg"><path fill="red"/></svg>';}};
$add('inline-svg','asset-adapter',function()use($asset,$xml){\club\inlinesvg\InlineSvg::getInstance()->setSettings(['paths'=>[],'class'=>'icon']);return $xml((string)(new \club\inlinesvg\services\InlineSvg())->render($asset,'',['sanitize'=>true,'namespace'=>false]));},fn()=>$xml($render("{{ svg(asset, sanitize=true, namespace=false)|svg_attributes({class:'icon'})|raw }}",['asset'=>$asset])));
$add('svg-toolkit','asset-adapter',fn()=>$xml((new \solvras\craftsvgtoolkit\services\SvgToolkit())->svgToolkit($asset)),fn()=>$xml($render("{{ svg(asset, sanitize=true, namespace=false)|svg_attributes({role:'img'})|raw }}",['asset'=>$asset])));
foreach (['svgColor','svgReplaceColor','svgTitle'] as $method) {
    $args=match($method){'svgColor'=>['blue'],'svgReplaceColor'=>[['red'=>'blue']],'svgTitle'=>['Status']};
    $add('svg-toolkit',$method,function()use($asset,$method,$args,$xml,$titleSummary){$result=(new \solvras\craftsvgtoolkit\services\SvgToolkit())->$method($asset,...$args);return $method==='svgTitle'?$titleSummary($result):$xml($result);},function()use($asset,$method,$xml,$titleSummary){$v=\craft\helpers\Html::svg($asset,true,false);return match($method){'svgColor'=>$xml(Svg::recolor($v,'blue')),'svgReplaceColor'=>$xml(Svg::replaceColors($v,['red'=>'blue'])),'svgTitle'=>$titleSummary(Svg::title($v,'Status','status'))};});
}

return $cases;
