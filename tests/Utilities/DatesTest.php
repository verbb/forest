<?php

use verbb\forest\helpers\Dates;
use verbb\forest\helpers\Hyphenation;
use verbb\forest\helpers\Media;
use verbb\forest\helpers\Minification;
use verbb\forest\helpers\Numbers;
use verbb\forest\helpers\Obfuscation;
use verbb\forest\helpers\Phone;
use verbb\forest\helpers\Strings;
use verbb\forest\helpers\TextAnalysis;
use verbb\forest\helpers\Units;
use verbb\forest\helpers\Urls;
use Twig\Error\RuntimeError;
use Twig\Markup;
use yii\web\View as YiiView;

it('evaluates dates in the site timezone by default and lets arguments override it', function() {
    // 8 am Monday in Sydney is still Sunday in UTC.
    $monday = new DateTimeImmutable('2026-10-11T22:00:00Z');
    withTimeZone('Australia/Sydney', function() use ($monday) {
        expect(Dates::businessIsDay($monday))->toBeTrue();
        expect(Dates::businessIsDay($monday, ['timezone' => 'UTC']))->toBeFalse();
        expect(Dates::range('2026-10-11', '2026-10-12')['timezone'])->toBe('Australia/Sydney');
    });
});

it('honours range endpoints without mutating dates', function(string $bounds) {
    $input=new DateTime('2026-10-12 09:00:00',new DateTimeZone('Australia/Melbourne')); $before=clone $input;
    $r=Dates::range($input,'2026-10-12T11:00:00',$bounds,'Australia/Melbourne');
    expect($input)->toEqual($before);
    expect(Dates::contains($r,'2026-10-12T09:00:00'))->toBe($bounds[0]==='[');
    expect(Dates::contains($r,'2026-10-12T11:00:00'))->toBe($bounds[1]===']');
    expect(Dates::contains($r,'2026-10-12T10:00:00'))->toBeTrue();
    expect(Dates::contains($r,'2026-10-12T12:00:00'))->toBeFalse();
})->with(['[)','[]','(]','()']);

it('combines tied and touching bounds independently of operand order', function(string $x,string $y) {
    $a=Dates::range('2026-01-01','2026-01-03',$x);$b=Dates::range('2026-01-01','2026-01-03',$y);
    expect(Dates::intersection($a,$b))->toBe(Dates::intersection($b,$a));
    expect(Dates::merge($a,$b))->toBe(Dates::merge($b,$a));
    foreach (['2026-01-01','2026-01-02','2026-01-03'] as $d) {
        expect(Dates::contains(Dates::intersection($a,$b),$d))->toBe(Dates::contains($a,$d)&&Dates::contains($b,$d));
        expect(Dates::contains(Dates::merge($a,$b),$d))->toBe(Dates::contains($a,$d)||Dates::contains($b,$d));
    }
    $b=Dates::range('2026-01-03','2026-01-05',$y);$shared=$x[1]===']'&&$y[0]==='[';$connected=$x[1]===']'||$y[0]==='[';
    expect(Dates::overlaps($a,$b))->toBe($shared);
    expect(Dates::intersection($a,$b)!==null)->toBe($shared);
    expect(Dates::merge($a,$b)!==null)->toBe($connected);
    expect(Dates::gap($a,$b)!==null)->toBe(!$connected);
    expect(Dates::gap($a,$b))->toBe(Dates::gap($b,$a));
})->with(['[)','[]','(]','()'])->with(['[)','[]','(]','()']);

it('returns gaps clamps point intersections and boundary comparisons precisely',function() {
    $a=Dates::range('2026-01-01','2026-01-03');$b=Dates::range('2026-01-05','2026-01-06','[]');
    expect(Dates::intersection($a,$b))->toBeNull();expect(Dates::merge($a,$b))->toBeNull();
    expect(Dates::gap($a,$b))->toBe(Dates::range('2026-01-03','2026-01-05'));
    expect(Dates::clamp($a,'2025-01-01'))->toBe($a['start']);expect(Dates::clamp($a,'2027-01-01'))->toBeNull();expect(Dates::clamp($b,'2027-01-01'))->toBe($b['end']);
    expect(Dates::compare($a,$b))->toBe(['start'=>-1,'end'=>-1]);
    expect(Dates::compare($a,Dates::range('2026-01-01','2026-01-03','(]')))->toBe(['start'=>-1,'end'=>-1]);
    $point=Dates::range('2026-01-02','2026-01-02','[]');expect(Dates::duration($point))->toBe(0.0);expect(Dates::intersection($a,$point))->toBe($point);expect(Dates::split($point))->toBe([$point]);
});

it('splits every bound combination through DST without missing or duplicate cuts',function(string $bounds) {
    $r=Dates::range('2026-10-03','2026-10-06',$bounds,'Australia/Melbourne');$parts=Dates::split($r);
    expect($parts)->toHaveCount(3);expect($parts[0]['start'])->toBe($r['start']);expect($parts[2]['end'])->toBe($r['end']);expect($parts[0]['bounds'][0])->toBe($bounds[0]);expect($parts[2]['bounds'][1])->toBe($bounds[1]);
    expect(array_map(fn($p)=>Dates::duration($p),$parts))->toBe([86400.0,82800.0,86400.0]);
    expect(Dates::contains($parts[0],$parts[1]['start']))->toBeFalse();expect(Dates::contains($parts[1],$parts[1]['start']))->toBeTrue();
    expect(Dates::merge(Dates::merge($parts[0],$parts[1]),$parts[2]))->toBe($r);
})->with(['[)','[]','(]','()']);

it('handles offsets microseconds fall DST and month overflow deliberately',function() {
    expect(Dates::duration(Dates::range('2026-04-05','2026-04-06','[)','Australia/Melbourne')))->toBe(90000.0);
    expect(Dates::duration(Dates::range('2026-01-01T00:00:00.250000Z','2026-01-01T00:00:00.750000Z')))->toBe(0.5);
    expect(Dates::range('2026-01-01T10:00:00+10:00','2026-01-01T01:00:00Z')['start'])->toBe('2026-01-01T00:00:00.000000+00:00');
    expect(Dates::split(Dates::range('2026-01-31','2026-04-01'),'P1M')[0]['end'])->toBe('2026-03-03T00:00:00.000000+00:00');
});

it('calculates business dates with custom weekdays exclusions signed counts and DST',function() {
    $o=['timezone'=>'Australia/Melbourne','excluded'=>['2026-10-05']];
    expect(Dates::businessAdd('2026-10-02T09:15:00',1,$o))->toBe('2026-10-06T09:15:00.000000+11:00');
    expect(Dates::businessAdd('2026-10-06T09:15:00',-1,$o))->toBe('2026-10-02T09:15:00.000000+10:00');
    expect(Dates::businessAdd('2026-10-04',0,$o))->toBe('2026-10-04T00:00:00.000000+10:00');
    expect(Dates::businessDiff('2026-10-02','2026-10-07',$o))->toBe(2);expect(Dates::businessDiff('2026-10-07','2026-10-02',$o))->toBe(-2);
    expect(Dates::businessIsDay('2026-10-04',['weekdays'=>[7]]))->toBeTrue();expect(Dates::businessIsDay('2026-10-05',$o))->toBeFalse();expect(Dates::businessIsDay('2026-10-05'))->toBeTrue();
    expect(Dates::businessDiff('2026-10-05T09:00:00','2026-10-05T17:00:00'))->toBe(0);
});

it('calculates cron occurrences with explicit reference times and minute precision',function() {
    expect(Dates::cronNext('0 9 * * MON-FRI','2026-10-02T10:00:00','Australia/Melbourne'))->toBe('2026-10-05T09:00:00.000000+11:00');
    expect(Dates::cronPrevious('0 9 * * MON-FRI','2026-10-05T08:00:00','Australia/Melbourne'))->toBe('2026-10-02T09:00:00.000000+10:00');
    expect(Dates::cronNext('@daily','2026-10-12T00:00:00','UTC',true))->toBe('2026-10-12T00:00:00.000000+00:00');
    expect(Dates::cronNext('@daily','2026-10-12T00:00:00'))->toBe('2026-10-13T00:00:00.000000+00:00');
    expect(Dates::cronDue('0 9 * * *','2026-10-12T09:00:59'))->toBeTrue();expect(Dates::cronDue('0 9 * * *','2026-10-12T09:01:00'))->toBeFalse();
    expect(Dates::cronValid('0 0 31 2 *'))->toBeTrue();expect(fn()=>Dates::cronNext('0 0 31 2 *','2026-01-01'))->toThrow(InvalidArgumentException::class);
    foreach ([null,[],false,'','60 * * * *',str_repeat('*',257),'* * * * * *'] as $v) {expect(Dates::cronValid($v))->toBeFalse();}
});

it('rejects malformed or unbounded dates ranges and options',function(Closure $call){expect($call)->toThrow(InvalidArgumentException::class);})->with([
    fn()=>Dates::range('2011-12-30','2012-01-01','[)','Pacific/Apia'),fn()=>Dates::range('2026-10-04T02:30:00','2026-10-05','[)','Australia/Melbourne'),fn()=>Dates::range(null,'2026-01-01'),fn()=>Dates::range('tomorrow','2026-01-01'),fn()=>Dates::range('2026-02-30','2026-04-01'),fn()=>Dates::range('0000-01-01','2026-01-01'),
    fn()=>Dates::range('2026-01-01','2025-01-01'),fn()=>Dates::range('2026-01-01','2026-01-01'),fn()=>Dates::range('2026-01-01','2026-02-01','bad'),fn()=>Dates::range('2026-01-01','2026-02-01','[]','bad'),
    fn()=>Dates::contains(['start'=>'2026-01-01','end'=>'2026-02-01','extra'=>true],'2026-01-02'),
    fn()=>Dates::split(Dates::range('2026-01-01','2026-01-03'),'PT0S'),fn()=>Dates::split(Dates::range('2026-01-01','2026-01-03'),'P1D',1),fn()=>Dates::split(Dates::range('2026-01-01','2026-01-03'),'-P1D'),
    fn()=>Dates::businessAdd('2026-01-01',10001),fn()=>Dates::businessAdd('2026-01-01',1,['weekdays'=>[]]),fn()=>Dates::businessAdd('2026-01-01',1,['weekdays'=>['1']]),fn()=>Dates::businessAdd('2026-01-01',1,['excluded'=>['2026-02-30']]),
    fn()=>Dates::businessAdd('2026-01-01',1,['holidayRegion'=>'AU']),fn()=>Dates::businessDiff('2026-01-01','9999-01-01'),fn()=>Dates::cronNext('* * * * *','now'),fn()=>Dates::cronNext('* * * * *','2026-01-01','UTC',1),
]);

it('measures sub-second ranges without float cancellation', function() {
    expect(Dates::duration(Dates::range('2026-01-01T00:00:00.1Z', '2026-01-01T00:00:00.4Z')))->toBe(0.3);
    expect(Dates::duration(Dates::range('2026-01-01T00:00:00.000001Z', '2026-01-01T00:00:00.000003Z')))->toBe(2.0E-6);
    expect(Dates::duration(Dates::range('2026-01-01T00:00:00Z', '2026-01-02T00:00:00Z')))->toBe(86400.0);
});

it('keeps the time of day when business days cross a daylight-saving gap', function() {
    // Melbourne moves from 02:00 to 03:00 on Sunday 4 October 2026.
    expect(Dates::businessAdd('2026-10-02T02:30:00', 1, ['timezone' => 'Australia/Melbourne']))->toStartWith('2026-10-05T02:30:00');
    expect(Dates::businessAdd('2026-10-06T02:30:00', -2, ['timezone' => 'Australia/Melbourne']))->toStartWith('2026-10-02T02:30:00');
});

it('describes a date relative to now or a given moment', function() {
    expect(Dates::relative('2026-12-06T10:00:00Z', '2026-12-09T10:00:00Z'))->toBe('3 days ago');
    expect(Dates::relative('2026-12-05T14:00:00Z', '2026-12-09T10:00:00Z'))->toBe('3 days ago');
    expect(Dates::relative('2026-12-09T12:00:00Z', '2026-12-09T10:00:00Z'))->toBe('2 hours from now');
    expect(Dates::relative('2026-12-09T10:00:00Z', '2026-12-09T10:00:00Z'))->toBe('just now');
    expect(Dates::relative('2025-12-01', '2026-12-09'))->toBe('1 year ago');
    expect(Dates::relative(new DateTimeImmutable('2026-12-09T09:59:00Z'), new DateTime('2026-12-09T10:00:00Z')))->toBe('1 minute ago');
    expect(Dates::relative('2026-12-06T10:00:00Z', '2026-12-09T10:00:00Z', 'fr'))->toBe('il y a 3 jours');
    expect(Dates::relative('2026-12-09T12:00:00Z', '2026-12-09T10:00:00Z', 'de-DE'))->toBe('in 2 Stunden');
    // A language without wording falls back to English instead of printing a bare "ago".
    expect(Dates::relative('2026-12-06T10:00:00Z', '2026-12-09T10:00:00Z', 'xx'))->toBe('3 days ago');
    expect(withLanguage('fr', fn() => Dates::relative('2026-12-06T10:00:00Z', '2026-12-09T10:00:00Z')))->toBe('il y a 3 jours');
    $now = new DateTimeImmutable('-2 hours');
    expect(Dates::relative($now))->toBe('2 hours ago');
    $twig = Craft::$app->getView()->createTwig();
    expect($twig->createTemplate("{{ '2026-12-06T10:00:00Z'|date_relative('2026-12-09T10:00:00Z') }}|{{ forest.date_relative('2026-12-08', '2026-12-09') }}")->render())->toBe('3 days ago|1 day ago');
    expect(fn() => Dates::relative('tomorrow'))->toThrow(InvalidArgumentException::class, 'relative dates are not accepted');
    expect(fn() => Dates::relative(null))->toThrow(InvalidArgumentException::class, 'date');
    expect(fn() => Dates::relative('2026-12-09', 'yesterday'))->toThrow(InvalidArgumentException::class, 'date');
    expect(fn() => Dates::relative('2026-12-09', null, 'not a locale'))->toThrow(InvalidArgumentException::class, 'locale');
});
