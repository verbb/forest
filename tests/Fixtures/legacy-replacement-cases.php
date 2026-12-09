<?php
// Maintainer-owned comparison cases; original package implementations are loaded only by the private baseline worker.
use verbb\forest\helpers\Regex;
use verbb\forest\helpers\Urls;
use verbb\forest\helpers\Obfuscation;
use verbb\forest\helpers\Collections;

return static function(bool $legacy): array {
    $cases = [];
    $expressive = $legacy ? new \indigoviking\expressive\twigextensions\ExpressiveTwigExtension() : null;
    $paths = $legacy ? new \nystudio107\pathtools\twigextensions\PathToolsTwigExtension() : null;
    $replace = $legacy ? new \emandiev\regexreplacetwigfilter\twigextensions\RegexReplaceTwigFilterTwigExtension() : null;
    $email = $legacy ? new \lucasbares\craftemailobfuscator\twig\ObfuscateExtension() : null;
    $collection = $legacy ? new \superbig\collections\twigextensions\CollectionsTwigExtension() : null;
    $operations = [
        'filter' => [['one'=> 'item 1', 'two'=>'none', 'three'=>'item 3'], '/\d/', '#', 1],
        'grep' => [['one'=>'ant', 'two'=>'Bee', 'three'=>'apple'], '/^a/'],
        'match' => ['item 12', '/\d+/'],
        'match-first' => ['item 12', '/\d+/'],
        'match-all' => ['item 12 and 34', '/\d+/'],
        'quote' => ['price.$(x)', '/'],
        'replace' => [['one'=>'a1a2', 'two'=>'b3b4'], ['/a/', '/\d/'], ['A', '#'], 1],
        'callback' => ['a1 b2', '/\d/', static fn($match) => (string)((int)$match[0] * 2)],
        'callbacks' => ['a1 b2', ['/a/' => static fn() => 'A', '/\d/' => static fn($match) => (string)((int)$match[0] * 2)], 1],
        'split' => ['one, two;three', '/[,;]\s*/'],
    ];
    foreach ($operations as $name => $args) {
        $cases['expressive/' . $name] = static function() use ($legacy, $expressive, $name, $args) {
            if ($legacy) {
                $method = ['filter'=>'pregfilter','grep'=>'preggrep','match'=>'pregmatch','match-first'=>'pregmatchfirst','match-all'=>'pregmatchall','quote'=>'pregquote','replace'=>'pregreplace','callback'=>'pregreplacecallback','callbacks'=>'pregreplacecallbackarray','split'=>'pregsplit'][$name];
                return $expressive->$method(...$args);
            }
            return match ($name) {
                'filter' => Regex::filter(...$args), 'grep' => Regex::grep(...$args),
                'match' => (int)(Regex::match(...$args) !== null), 'match-first' => Regex::match(...$args)[0] ?? null,
                'match-all' => count(Regex::matches(...$args)), 'quote' => Regex::escape(...$args),
                'replace', 'callback' => Regex::replace(...$args), 'callbacks' => Regex::replaceCallbacks(...$args),
                'split' => Regex::split(...$args),
            };
        };
    }
    foreach (['filter','grep','match','matchfirst','matchall','quote','replace','callback','callbackarray','split'] as $operation) {
        $cases['expressive/diagnostic-' . $operation] = static function() use ($legacy, $expressive, $operation) {
            $text = $operation === 'grep' ? ['a1', 'a2'] : 'a1';
            $pattern = '/\d/'; $replacement = '#';
            if ($operation === 'callback') { $replacement = static fn() => '#'; }
            if ($operation === 'callbackarray') { $pattern = ['/\d/' => static fn() => '#']; $replacement = -1; }
            if ($legacy) {
                // Nonempty param3 avoids the original PHP 8-invalid empty limit in the filter branch.
                return $expressive->preglasterror($text, $operation, $operation === 'quote' ? '/' : $pattern, $replacement, $operation === 'filter' ? -1 : '');
            }
            if ($operation === 'quote') { Regex::escape($text); return PREG_NO_ERROR; }
            $mapped = ['matchfirst'=>'match','matchall'=>'matches','callback'=>'replace','callbackarray'=>'callbacks'][$operation] ?? $operation;
            return Regex::result($text, $pattern, $replacement, $mapped)['error'];
        };
    }
    foreach ([['', '/x/', 'y', -1], ['a1b2', '/\d/', 'N', 0], ['a1b2', '/\d/', 'N', 1], [['x'=>'a1', 'y'=>'b2'], ['/a/','/\d/'], ['A','#'], -1], ['abc', '/z/', 'x', -1]] as $index => $args) {
        $cases['regex-replace/' . $index] = static fn() => $legacy ? $replace->replace(...$args) : Regex::replace(...$args);
    }
    foreach (['/images/photo.final.jpg','photo','../images/.hidden','/'] as $index => $path) {
        $cases['paths/parts-' . $index] = static function() use ($legacy, $paths, $path) {
            if (!$legacy) { return Urls::pathParts($path); }
            $parts = $paths->pathInfoFilter($path);
            return ['basename'=>$parts['basename'], 'dirname'=>$parts['dirname'] ?? '.', 'extension'=>$parts['extension'] ?? '', 'stem'=>$parts['filename']];
        };
        $cases['paths/basename-' . $index] = static fn() => $legacy ? $paths->baseNameFilter($path) : Urls::pathParts($path)['basename'];
        $cases['paths/dirname-' . $index] = static fn() => $legacy ? $paths->dirNameFilter($path) : Urls::pathParts($path)['dirname'];
    }
    $cases['paths/basename-suffix'] = static fn() => $legacy ? $paths->baseNameFilter('/images/photo.final.jpg', '.jpg') : Urls::pathParts('/images/photo.final.jpg')['stem'];
    $cases['paths/option'] = static fn() => $legacy ? $paths->pathInfoFilter('/images/photo.jpg', PATHINFO_EXTENSION) : Urls::pathParts('/images/photo.jpg')['extension'];
    foreach (['a=1&a=2&nested[x]=3&list[]=4&list[]=5','name=Jane+Doe&key.name=x',''] as $index => $query) {
        $cases['paths/query-' . $index] = static fn() => $legacy ? $paths->parseStringFilter($query) : Urls::queryParse($query);
    }
    foreach (['/images/photo.jpg','images/photo.jpg','https://example.com/images/photo.jpg?download=1#preview'] as $index => $path) {
        foreach (['extension'=>'webp','directory'=>'/thumbs','suffix'=>'@2x'] as $key => $value) {
            $cases['paths/' . $key . '-' . $index] = static function() use ($legacy, $paths, $path, $key, $value) {
                $method = ['extension'=>'swapExtensionFilter', 'directory'=>'swapDirectoryFilter', 'suffix'=>'appendSuffixFilter'][$key];
                return $legacy ? $paths->$method($path, $value) : Urls::pathEdit($path, [$key=>$value]);
            };
        }
    }
    $cases['paths/url-components'] = static function() use ($legacy, $paths) {
        $url = 'https://name:pass@example.com:8443/a?b=2#c';
        if ($legacy) { return $paths->parseUrlFilter($url); }
        $parts = Urls::parts($url);
        return ['scheme'=>$parts['scheme'], 'host'=>$parts['host'], 'port'=>$parts['port'], 'user'=>$parts['user'], 'pass'=>$parts['password'], 'path'=>$parts['path'], 'query'=>$parts['query'], 'fragment'=>$parts['fragment']];
    };
    $cases['paths/url-single'] = static fn() => $legacy ? $paths->parseUrlFilter('https://example.com/a', PHP_URL_HOST) : Urls::parts('https://example.com/a')['host'];
    foreach (['<p>Write hello@example.com for help.</p>', '<p><a class="mail" href="mailto:hello@example.com?subject=Hello">Contact us</a></p>', '<input value="hello@example.com"><textarea>hello@example.com</textarea><script>const x = "hello@example.com";</script>', '<p>Nothing to hide.</p>'] as $index => $html) {
        $cases['email/' . $index] = static function() use ($legacy, $email, $html) {
            $output = $legacy ? $email->parse($html) : Obfuscation::html($html);
            if ($legacy) {
                $output = preg_replace_callback('/<script type="text\/javascript">Rot13\.write\(\x27(.*?)\x27\);<\/script>/s', static fn($match) => str_rot13($match[1]), $output);
                $output = preg_replace('/<noscript>.*?<\/noscript>/s', '', $output);
            }
            $document = new DOMDocument();
            @$document->loadHTML('<div id="result">' . html_entity_decode($output, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '</div>');
            return $document->saveHTML($document->getElementById('result'));
        };
    }
    $rows = [['name'=>'Ada','team'=>'a','score'=>2], ['name'=>'Bea','team'=>'b','score'=>5], ['name'=>'Cal','team'=>'a','score'=>3]];
    $workflows = [
        'map-filter' => static fn($c) => $c->filter(static fn($r) => $r['score'] > 2)->map(static fn($r) => $r['name'])->values()->all(),
        'group' => static fn($c) => $c->groupBy('team')->map(static fn($group) => $group->pluck('name')->all())->all(),
        'key' => static fn($c) => $c->keyBy('name')->pluck('score','name')->all(),
        'sort' => static fn($c) => $c->sortByDesc('score')->values()->pluck('name')->all(),
        'aggregate' => static fn($c) => [$c->sum('score'),$c->avg('score'),$c->min('score'),$c->max('score'),$c->median('score')],
        'chunk' => static fn($c) => $c->pluck('name')->chunk(2)->map(static fn($chunk) => $chunk->values()->all())->values()->all(),
        'reduce' => static fn($c) => $c->reduce(static fn($carry,$r) => $carry+$r['score'],0),
        'partition' => static fn($c) => $c->partition(static fn($r) => $r['team']==='a')->map(static fn($part) => $part->values()->pluck('name')->all())->all(),
        'where' => static fn($c) => $c->where('team','a')->pluck('name')->all(),
        'first-last' => static fn($c) => [$c->first()['name'],$c->last()['name'],$c->contains('name','Ada'),$c->count()],
        'json' => static fn($c) => $c->pluck('name')->toJson(),
    ];
    foreach ($workflows as $name => $workflow) {
        $cases['collections/' . $name] = static fn() => $workflow($legacy ? $collection->collect($rows) : collect($rows));
    }
    $cases['collections/multi-reduce'] = static function() use ($legacy, $collection, $rows) {
        $c = $legacy ? $collection->collect($rows) : collect($rows);
        $method = $legacy ? 'reduceMany' : 'reduceSpread';
        return $c->$method(static fn($count,$sum,$row) => [$count+1,$sum+$row['score']],0,0);
    };
    $cases['collections/variable'] = static fn() => $legacy ? (new \superbig\collections\variables\CollectionsVariable())->collect($rows)->pluck('name')->all() : collect($rows)->pluck('name')->all();
    $cases['collections/macro'] = static function() use ($legacy, $collection, $rows) {
        return $legacy ? $collection->collect($rows)->totalPlus(10) : Collections::macro($rows, 'totalPlus', [10]);
    };
    return $cases;
};
