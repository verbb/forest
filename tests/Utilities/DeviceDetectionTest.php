<?php

use verbb\forest\helpers\CssClasses;
use verbb\forest\helpers\Device;
use verbb\forest\helpers\Minification;
use verbb\forest\helpers\Profanity;

it('detects phones tablets platforms browsers unknown and explicit headers without request leakage', function() {
    $phone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1';
    $tablet = 'Mozilla/5.0 (iPad; CPU OS 16_0 like Mac OS X) AppleWebKit/605.1.15 Version/16.0 Mobile/15E148 Safari/604.1';
    expect(Device::info($phone))->toMatchArray(['mobile'=>true,'tablet'=>false,'phone'=>true,'userAgent'=>$phone]);
    expect(Device::is('tablet', $tablet))->toBeTrue();
    expect(Device::is('phone', $tablet))->toBeFalse();
    expect(Device::is('iOS', $phone))->toBeTrue();
    expect(Device::is('Safari', $phone))->toBeTrue();
    expect(Device::version('iOS', $phone))->toBe('17_0');
    expect(Device::version('iOS', $phone,'float'))->toBe(17.0);
    expect(Device::version('missing', $phone))->toBeNull();
    expect(Device::version('missing', $phone, 'float'))->toBeNull();
    expect(Device::is('missing', $phone))->toBeFalse();
    expect(Device::info(''))->toMatchArray(['mobile'=>false,'tablet'=>false,'phone'=>false,'userAgent'=>'','headers'=>[]]);
    expect(Device::is('mobile', 'ignored',['CloudFront-Is-Mobile-Viewer'=>'true']))->toBeTrue();
    expect(Device::is('mobile', ''))->toBeFalse();
    expect(Device::is('phone', 'ignored',['User-Agent'=>$phone]))->toBeTrue();
    foreach (['rules','properties','phones','tablets','browsers','platforms','mobileHeaders','uaHeaders','cloudFrontHeaders'] as $kind) {expect(Device::data($kind))->toBeArray()->not->toBeEmpty();}
    expect(Device::data('version'))->toBeString();
    foreach ([fn()=>Device::info(str_repeat('x',8193)),fn()=>Device::info('', ['x'=>false]),fn()=>Device::data('file'),fn()=>Device::version('iOS', '','object')] as $call) {expect($call)->toThrow(InvalidArgumentException::class);}
});

it('detects the current visitor when no user agent is given and never mixes request headers into one that is', function() {
    $phone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1';
    $original = Craft::$app->getRequest();

    // Console commands and queue jobs have no visitor.
    expect(Device::is('mobile'))->toBeFalse();
    expect(Device::info()['userAgent'])->toBe('');

    // Craft's own init needs a real web request, which a test process doesn't have.
    $request = new class extends \craft\web\Request { public function init(): void {} };
    $request->getHeaders()->set('User-Agent', $phone);
    Craft::$app->set('request', $request);

    try {
        expect(Device::is('phone'))->toBeTrue();
        expect(Device::version('iOS'))->toBe('17_0');
        expect(Device::info()['userAgent'])->toBe($phone);
        $request->getHeaders()->set('CloudFront-Is-Tablet-Viewer', 'true');
        expect(Device::is('tablet'))->toBeTrue();
        expect(Device::is('tablet', $phone))->toBeFalse();
        // A visitor's malformed header is ignored rather than failing their page.
        $request->getHeaders()->remove('CloudFront-Is-Tablet-Viewer');
        $request->getHeaders()->set('User-Agent', "\xFF" . $phone);
        expect(Device::is('mobile'))->toBeFalse();
        $request->getHeaders()->set('User-Agent', str_repeat('x', 8193));
        expect(Device::info()['userAgent'])->toBe('');
    } finally {
        Craft::$app->set('request', $original);
    }
});

it('returns no iOS version for a Mac user agent, as the docs describe', function() {
    $mac = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';

    expect(Device::version('iOS', $mac))->toBeNull();
    expect(Device::version('ios', $mac, 'float'))->toBeNull();
    expect(Device::is('iPhone', $mac) || Device::is('iPad', $mac))->toBeFalse();
});

it('gives the same answers on Mobile Detect 2.x, which reads the request when it has no headers', function() {
    $phone = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Version/17.0 Mobile/15E148 Safari/604.1';
    $desktop = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36';
    $server = $_SERVER;
    $_SERVER['HTTP_USER_AGENT'] = $phone;
    $_SERVER['HTTP_X_WAP_PROFILE'] = 'http://example.com/profile.xml';

    try {
        // Neither the user agent nor the mobile-only header in $_SERVER reaches an explicit call.
        expect(Device::info($desktop))->toMatchArray(['mobile' => false, 'userAgent' => $desktop, 'headers' => []]);
        expect(Device::info(''))->toMatchArray(['mobile' => false, 'userAgent' => '', 'headers' => []]);
        expect(Device::version('iOS', $desktop))->toBeNull();

        // A mobile-only header can't make an empty user agent match.
        expect(Device::is('mobile', '', ['X-Wap-Profile' => 'http://example.com/profile.xml']))->toBeFalse();
        expect(Device::is('mobile', $desktop, ['X-Wap-Profile' => 'http://example.com/profile.xml']))->toBeTrue();

        // An alternate user-agent header outranks the one passed, and a desktop CloudFront header leaves an empty one empty.
        expect(Device::is('phone', $desktop, ['User-Agent' => $phone]))->toBeTrue();
        expect(Device::info($desktop, ['User-Agent' => $phone])['userAgent'])->toBe($phone);
        expect(Device::info('', ['CloudFront-Is-Desktop-Viewer' => 'true'])['userAgent'])->toBe('');
        expect(Device::info('', ['CloudFront-Is-Tablet-Viewer' => 'true']))->toMatchArray(['tablet' => true, 'userAgent' => 'Amazon CloudFront']);
        expect(Device::data('cloudFrontHeaders'))->toBe(['HTTP_CLOUDFRONT_IS_MOBILE_VIEWER', 'HTTP_CLOUDFRONT_IS_TABLET_VIEWER', 'HTTP_CLOUDFRONT_IS_DESKTOP_VIEWER']);
        expect(Device::data('version'))->toBe(\Composer\InstalledVersions::getPrettyVersion('mobiledetect/mobiledetectlib'));
    } finally {
        $_SERVER = $server;
    }
});
