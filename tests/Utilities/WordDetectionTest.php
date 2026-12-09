<?php

use verbb\forest\helpers\CssClasses;
use verbb\forest\helpers\Device;
use verbb\forest\helpers\Minification;
use verbb\forest\helpers\Profanity;

it('matches literal obfuscated and Unicode project words with bounded whole-word semantics', function() {
    foreach (['badword','BADWORD','b4d.w0rd','b-a-d-w-o-r-d','bbbaaadword','b_4_d_w_0_r_d'] as $text) {
        expect(Profanity::has($text,['badword']),$text)->toBeTrue();
        expect(Profanity::mask($text,'*',['badword']))->toBe(str_repeat('*',mb_strlen($text)));
    }
    expect(Profanity::has('class assignment grass',['ass']))->toBeFalse();
    expect(Profanity::has('ébadwordé',['badword']))->toBeFalse();
    expect(Profanity::mask('Café café!','•',['café']))->toBe('•••• ••••!');
    expect(Profanity::mask('a+b aab','*',['a+b'],false))->toBe('*** aab');
    expect(Profanity::has('b4dword',['badword'],false))->toBeFalse();
    expect(Profanity::mask('bad phrase!','',['bad phrase']))->toBe('!');
    expect(Profanity::mask('bad phrase','*',['bad','bad phrase']))->toBe('**********');
    expect(Profanity::has('badword',[]))->toBeFalse();
    expect(Profanity::has('a clean sentence'))->toBeFalse();
    expect(Profanity::words())->toContain('shit');
    expect(Profanity::has('shit'))->toBeTrue();
    expect(Profanity::has('<script>', ['script']))->toBeTrue();
    expect(Craft::$app->getView()->createTwig()->createTemplate('{{ profanity_mask("<b>badword</b>", "*", ["badword"]) }}')->render())->toBe('&lt;b&gt;*******&lt;/b&gt;');
    foreach ([fn()=>Profanity::has([]),fn()=>Profanity::has('x',['']),fn()=>Profanity::has('x',array_fill(0,1001,'x')),fn()=>Profanity::has(str_repeat('x',65537)),fn()=>Profanity::mask('x',str_repeat('*',17))] as $call) {expect($call)->toThrow(InvalidArgumentException::class);}
});

it('treats null text as empty when masking or linking', function() {
    expect(Profanity::mask(null))->toBe('');
    expect((string)\verbb\forest\helpers\Phone::linkify(null, 'AU'))->toBe('');
});
