<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use Craft;
use craft\web\Request;

use Detection\MobileDetect;

class Device
{
    // Constants
    // =========================================================================

    // The CloudFront headers Mobile Detect 4.x lists. 2.x reads the same three but has no method for them.
    private const CLOUDFRONT_HEADERS = ['HTTP_CLOUDFRONT_IS_MOBILE_VIEWER', 'HTTP_CLOUDFRONT_IS_TABLET_VIEWER', 'HTTP_CLOUDFRONT_IS_DESKTOP_VIEWER'];


    // Static Methods
    // =========================================================================

    public static function info(mixed $userAgent = null, mixed $headers = null): array
    {
        $detector = self::_detector($userAgent, $headers);
        $mobile = self::_matches($detector, 'mobile');
        $tablet = self::_matches($detector, 'tablet');

        return ['mobile' => $mobile, 'tablet' => $tablet, 'phone' => $mobile && !$tablet,
            'userAgent' => $detector->getUserAgent() ?? '', 'headers' => $detector->getHttpHeaders(),
            'cloudFrontHeaders' => self::CLOUDFRONT_HEADERS];
    }

    public static function is(mixed $rule, mixed $userAgent = null, mixed $headers = null): bool
    {
        $rule = Values::string($rule, 'rule');
        $detector = self::_detector($userAgent, $headers);

        return match ($rule) {
            'phone' => self::_matches($detector, 'mobile') && !self::_matches($detector, 'tablet'),
            default => self::_matches($detector, $rule),
        };
    }

    public static function version(mixed $component, mixed $userAgent = null, mixed $type = 'string', mixed $headers = null): string|float|null
    {
        $component = Values::string($component, 'component');

        if (!in_array($type, ['string', 'float'], true)) {
            throw new InvalidArgumentException('type must be string or float.');
        }

        $detector = self::_detector($userAgent, $headers);
        $version = $detector->version($component, 'text');

        // Mobile Detect's iOS pattern also matches the "OS X" in a Mac browser's user agent.
        if ($version === false || (strcasecmp($component, 'iOS') === 0 && !preg_match('/^\d/', (string)$version))) {
            return null;
        }

        return $type === 'string' ? $version : $detector->version($component, 'float');
    }

    public static function data(mixed $kind = 'rules'): array|string
    {
        $detector = self::_detector('', []);

        return match ($kind) {
            'rules' => $detector->getRules(),
            'properties' => MobileDetect::getProperties(),
            'phones' => MobileDetect::getPhoneDevices(),
            'tablets' => MobileDetect::getTabletDevices(),
            'browsers' => MobileDetect::getBrowsers(),
            'platforms' => MobileDetect::getOperatingSystems(),
            'mobileHeaders' => $detector->getMobileHeaders(),
            'uaHeaders' => $detector->getUaHttpHeaders(),
            'cloudFrontHeaders' => self::CLOUDFRONT_HEADERS,
            'version' => self::_isLegacy() ? $detector->getScriptVersion() : $detector->getVersion(),
            default => throw new InvalidArgumentException('kind must select supported device data.'),
        };
    }

    private static function _detector(mixed $userAgent, mixed $headers): MobileDetect
    {
        // With no user agent, detect the current visitor, headers included. A user agent you pass is
        // never mixed with this request's headers, as a CloudFront hint would override it.
        if ($userAgent === null) {
            [$userAgent, $headers] = [self::_requestUserAgent(), $headers ?? self::_requestHeaders()];
        }

        $headers ??= [];
        $userAgent = Values::text($userAgent, 'userAgent');

        if (strlen($userAgent) > 8192) {
            throw new InvalidArgumentException("parameter 'userAgent' must not exceed 8192 bytes.");
        }

        if (!is_array($headers) || count($headers) > 64) {
            throw new InvalidArgumentException("parameter 'headers' must be a map of at most 64 headers.");
        }

        $normalised = [];

        foreach ($headers as $name => $value) {
            if (!is_string($name) || !preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $name)) {
                throw new InvalidArgumentException('Header names must be HTTP token names.');
            }

            $value = Values::string($value, 'headers');

            if (strlen($value) > 8192) {
                throw new InvalidArgumentException('Header values must not exceed 8192 bytes.');
            }

            $name = strtoupper(str_replace('-', '_', $name));
            $normalised[str_starts_with($name, 'HTTP_') ? $name : 'HTTP_' . $name] = $value;
        }

        return self::_newDetector($userAgent, $normalised);
    }

    /**
     * Each call gets its own bounded-lifetime cache and explicit inputs. CloudFront and alternate
     * user-agent headers keep Mobile Detect 4.x's documented priority on either major.
     *
     * Forest accepts Mobile Detect 2.x so it can be installed alongside plugins held on it, such as
     * Agent through jenssegers/agent. 2.x reads the request's `$_SERVER` when it's given no headers,
     * lets an explicit user agent outrank the alternate user-agent headers, and doesn't swap in its
     * CloudFront placeholder for a mobile or tablet viewer header. The 2.x branch resolves the user
     * agent the way 4.x does before handing it over.
     */
    private static function _newDetector(string $userAgent, array $headers): MobileDetect
    {
        if (!self::_isLegacy()) {
            $detector = new MobileDetect(config: ['autoInitOfHttpHeaders' => false]);
            $detector->setUserAgent($userAgent);
            $detector->setHttpHeaders($headers);

            return $detector;
        }

        // A key without the HTTP_ prefix is discarded by 2.x, but keeps the array non-empty so it
        // never falls back to `$_SERVER`.
        $noRequest = ['FOREST_NO_REQUEST' => ''];
        $detector = new MobileDetect($noRequest, '');
        $alternate = '';

        foreach ($detector->getUaHttpHeaders() as $name) {
            if (!empty($headers[$name])) {
                $alternate .= $headers[$name] . ' ';
            }
        }

        if ($alternate !== '') {
            $userAgent = $alternate;
        }

        if (!empty($headers[self::CLOUDFRONT_HEADERS[0]]) || !empty($headers[self::CLOUDFRONT_HEADERS[1]])) {
            $userAgent = 'Amazon CloudFront';
        }

        // The user agent goes in before the headers, so an empty one stays empty rather than
        // becoming 2.x's CloudFront placeholder because of a desktop viewer header.
        $detector->setUserAgent($userAgent);
        $detector->setHttpHeaders($headers + $noRequest);

        return $detector;
    }

    /**
     * Nothing matches an empty user agent. 4.x already returns false, but 2.x would still report a
     * mobile from the mobile-only headers.
     */
    private static function _matches(MobileDetect $detector, string $rule): bool
    {
        if (($detector->getUserAgent() ?? '') === '') {
            return false;
        }

        return match ($rule) {
            'mobile' => $detector->isMobile(),
            'tablet' => $detector->isTablet(),
            default => $detector->is($rule),
        };
    }

    /**
     * Mobile Detect 2.x declares `Detection\MobileDetect` as an empty subclass of its global
     * `Mobile_Detect` class. 4.x declares it directly.
     */
    private static function _isLegacy(): bool
    {
        static $legacy = null;

        return $legacy ??= is_subclass_of(MobileDetect::class, 'Mobile_Detect');
    }

    private static function _requestUserAgent(): string
    {
        $request = Craft::$app->getRequest();

        // Console commands and queue jobs have no visitor, so nothing matches.
        return $request instanceof Request ? self::_visitorValue($request->getUserAgent()) : '';
    }

    /**
     * Only the headers the detection engine reads, so a request with many headers stays within the
     * same bounds as headers passed explicitly.
     */
    private static function _requestHeaders(): array
    {
        $request = Craft::$app->getRequest();

        if (!$request instanceof Request) {
            return [];
        }

        $detector = self::_newDetector('', []);
        $names = [...array_keys($detector->getMobileHeaders()), ...$detector->getUaHttpHeaders(), ...self::CLOUDFRONT_HEADERS];
        $headers = [];

        foreach (array_unique($names) as $name) {
            $header = strtolower(str_replace('_', '-', preg_replace('/^HTTP_/', '', $name)));
            $value = self::_visitorValue($request->getHeaders()->get($header));

            if ($value !== '') {
                $headers[$header] = $value;
            }
        }

        return $headers;
    }

    /**
     * A visitor controls these values, so one the validators would reject is ignored rather than
     * failing the page they're viewing.
     */
    private static function _visitorValue(mixed $value): string
    {
        return is_string($value) && strlen($value) <= 8192 && mb_check_encoding($value, 'UTF-8') ? $value : '';
    }
}
