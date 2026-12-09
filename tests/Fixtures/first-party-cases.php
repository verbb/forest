<?php
// Run against installed original plugins, then replay these same migrated expressions after removal.
$cases = [];
$add = function($name, $before, $after, $context = []) use (&$cases) {
    $cases[$name] = compact('before', 'after', 'context');
};
$metrics = ['readingEase','readingEaseDescription','schoolLevel','cleanText','characterCount','letterCount','syllableCount','averageSyllablesPerWord','percentageWordsWithThreeSyllables','sentenceCount','averageWordsPerSentence','gradeLevel','gunningFogScore','colemanLiauIndex','smogIndex','automatedReadabilityIndex','daleChallReadabilityScore','spacheReadabilityScore','wordCount','readingTime','humanReadingTime','averageReadingTime','humanAverageReadingTime'];
$texts = ['', '0', 'The cat sat on the mat.', '<p>The cat sat on the mat.</p><p>Children enjoy adventures.</p>', "Don't re-enter 42 words. Café naïve.\nNext line!", str_repeat('The implementation requires considerable concentration and extraordinary perseverance. ', 100), '<p></p>', '!!!', '<script>alert("x")</script>Safe &amp; sound.'];
foreach ($metrics as $metric) {
    foreach ($texts as $i => $text) {
        $add("readability/$metric/$i", "{{ {$metric}(text)" . ($metric === 'cleanText' ? "|convert_encoding('UTF-8', 'ISO-8859-1')" : '') . "|json_encode|raw }}", "{{ forest.readability(text, '$metric')|json_encode|raw }}", ['text' => $text]);
    }
    $add("readability/$metric/filter", "{{ text|{$metric}|json_encode|raw }}", "{{ text|readability('$metric')|json_encode|raw }}", ['text' => $texts[2]]);
}
$formats = ['Hex','Hexa','Rgb','Rgba','Hsl','Hsla','Hsv','Cmyk','Oklch'];
foreach ($formats as $format) {
    $lower = strtolower($format);
    $add("colour/to$format", "{{ (value|to$format ~ '')|json_encode|raw }}", "{{ forest.color(value, '$lower')|json_encode|raw }}", ['value'=>'#aabbcc']);
    $arrayExpression = match ($lower) {
        'hsl', 'hsla' => "{% set c = forest.color_components(value, '$lower') %}{{ [c.hue, c.saturation ~ '%', c.lightness ~ '%']" . ($lower === 'hsla' ? '|merge([c.alpha])' : '') . '|json_encode|raw }}',
        'hsv' => "{% set c = forest.color_components(value, 'hsv') %}{{ [c.hue, c.saturation ~ '%', c.value ~ '%']|json_encode|raw }}",
        default => "{{ forest.color_components(value, '$lower')|values|json_encode|raw }}",
    };
    $add("colour/to$format/array", "{{ (value|to$format(true))|values|json_encode|raw }}", $arrayExpression, ['value'=>'#aabbcc']);
}
foreach (['saturate','desaturate','grayscale','lighten','darken','brighten','mix','tint','shade','fade','fadeIn','fadeOut'] as $method) {
    $args = $method === 'mix' ? "'#123456', 20" : ($method === 'grayscale' ? '' : '20');
    $forestMethod = ['fadeIn'=>'fade_in','fadeOut'=>'fade_out'][$method] ?? $method;
    $newArgs = in_array($method, ['fade','fadeIn','fadeOut']) ? '0.2' : $args;
    $add("colour/$method", "{{ (value|$method($args) ~ '')|json_encode|raw }}", "{{ forest.$forestMethod(value" . ($newArgs ? ", $newArgs" : '') . ")|json_encode|raw }}", ['value'=>'#aabbcc']);
}
$raw = "value|replace({'#':'','hsl(':'','hsla(':'','hsv(':'','rgb(':'','rgba(':'','cmyk(':'','oklch(':'',')':''})";
$add('colour/rawColor', '{{ value|rawColor|json_encode|raw }}', '{{ (' . $raw . ')|json_encode|raw }}', ['value'=>'rgba(10,20,30,0.5)']);
foreach (['isLight','isDark'] as $method) {
    $add("colour/$method", "{{ value|$method|json_encode|raw }}", "{% set c = forest.color_components(value, 'rgb') %}{{ ((0.299*c.red + 0.587*c.green + 0.114*c.blue) " . ($method==='isLight'?'>':'<=') . " 127.5)|json_encode|raw }}", ['value'=>'#ff00ff']);
}
// Explicit legacy formula preserves output for callers needing the previous complement bug.
$add('colour/complementary', "{{ (value|complementary ~ '')|json_encode|raw }}", "{% set c = forest.color_components(value, 'hsla') %}{% set h = c.hue + 180 %}{% set other = forest.color_with(value, {hue: h > 300 ? h - 300 : h}, 'hsla') %}{{ forest.mix(value, other, 100)|json_encode|raw }}", ['value'=>'#0000ff']);
$add('colour/component-setters', "{% set c = value|toRgb %}{{ (c.green(255) ~ '')|json_encode|raw }}", "{{ forest.color_with(value, {green:255}, 'rgb')|json_encode|raw }}", ['value'=>'#ff0000']);
$add('colour/background', "{{ ((value|toRgba).background('#000000'|toRgb).toRgb() ~ '')|json_encode|raw }}", "{{ forest.color_flatten(value, '#000000')|json_encode|raw }}", ['value'=>'rgba(255,0,0,0.5)']);
foreach (['google','yahoo','webOutlook','webOffice','ics'] as $provider) {
    foreach ([false,true] as $allDay) {
        $from = new DateTime($allDay ? '2026-10-11 00:00:00' : '2026-10-11 09:00:00', new DateTimeZone('Australia/Melbourne'));
        $to = (clone $from)->modify($allDay ? '+1 day' : '+1 hour');
        $end = (clone $to)->modify($allDay ? '+1 day' : '+0 seconds');
        $old = ['text'=>'Workshop','from'=>$from,'to'=>$to,'allDay'=>$allDay,'description'=>'Bring notes','address'=>'Room 1'];
        $event = ['title'=>'Workshop','start'=>$from,'end'=>$end,'allDay'=>$allDay,'description'=>'Bring notes','location'=>'Room 1'];
        // ICS comparison normalizes only the deliberately corrected types, line folding and final CRLF.
        $icsOld = $provider === 'ics' && $allDay ? "{UID:'all-day@example.test'}" : '';
        $icsNew = $provider === 'ics' && $allDay ? ", {uid:'all-day@example.test'}" : '';
        $add("calendar/$provider/" . (int)$allDay, "{{ craft.calendarLinks.create(old).$provider($icsOld)|json_encode|raw }}", "{{ forest.calendar_link(event, '$provider'$icsNew)|json_encode|raw }}", compact('old','event'));
        if ($provider !== 'ics') {
            $add("calendar/$provider/options/" . (int)$allDay, "{{ craft.calendarLinks.create(old).$provider({source: 'forest', text:'Override', flag:null})|json_encode|raw }}", "{{ forest.calendar_link(event, '$provider', {source:'forest', text:'Override', flag:null})|json_encode|raw }}", compact('old','event'));
        }
    }
}
$add('calendar/ics/options', "{{ craft.calendarLinks.create(old).ics({UID:'event@example.test', URL:'https://example.test/event', REMINDER:{TIME:reminder,DESCRIPTION:'Remember'}}, {format:'file'})|json_encode|raw }}", "{{ forest.calendar_link(event, 'ics', {uid:'event@example.test',url:'https://example.test/event',reminder:{time:reminder,description:'Remember'},format:'file'})|json_encode|raw }}", ['old'=>$old,'event'=>$event,'reminder'=>new DateTime('2026-10-10T00:00:00Z')]);
$add('calendar/event-properties', "{{ [old.text,old.from|date('c'),old.to|date_modify('+1 day')|date('c'),old.allDay,old.description,old.address]|json_encode|raw }}", "{{ [event.title,event.start|date('c'),event.end|date('c'),event.allDay,event.description,event.location]|json_encode|raw }}", compact('old','event'));
$generator = new class implements \Spatie\CalendarLinks\Generator {
    public function generate(\Spatie\CalendarLinks\Link $link): string {
        return json_encode([$link->title, $link->from->format($link->allDay ? 'Y-m-d' : 'c'), $link->to->format($link->allDay ? 'Y-m-d' : 'c'), $link->allDay, $link->description, $link->address], JSON_THROW_ON_ERROR);
    }
};
$cases['calendar/custom-generator'] = [
    'beforeCallable' => static fn() => \verbb\calendarlinks\CalendarLinks::$plugin->getService()->create($old)->formatWith($generator),
    'afterCallable' => static fn() => \verbb\forest\helpers\Urls::calendarLink($event, static function($event) use ($generator) {
        $link = new \Spatie\CalendarLinks\Link($event['title'], $event['start'], $event['end'], $event['allDay']);
        return $generator->generate($link->description($event['description'])->address($event['location']));
    }),
];
return $cases;
