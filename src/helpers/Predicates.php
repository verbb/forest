<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use Craft;

use Throwable;

use League\Uri\Uri;
use Twig\Markup;

class Predicates
{
    // Static Methods
    // =========================================================================

    public static function email(mixed $value): bool
    {
        return is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function url(mixed $value): bool
    {
        if (!self::uri($value)) {
            return false;
        }

        $uri = Uri::new($value);

        return in_array($uri->getScheme(), ['http', 'https'], true) && $uri->getHost() !== null && $uri->getHost() !== '';
    }

    /**
     * Compares hosts only, ignoring scheme, port and a trailing dot. With no base, every site's host counts as
     * internal, so a link between sites on different domains isn't external. This reads site settings, which
     * are no more than a template could print, and nothing else outside its arguments.
     */
    public static function externalUrl(mixed $value, mixed $base = null): bool
    {
        if (is_string($value) && str_starts_with($value, '//')) {
            $value = 'https:' . $value;
        }

        if (!self::url($value)) {
            return false;
        }

        if ($base !== null) {
            if (!is_string($base) || !self::url(str_starts_with($base, '//') ? 'https:' . $base : $base)) {
                throw new InvalidArgumentException("parameter 'base' must be an http or https URL.");
            }

            $hosts = [self::_host(str_starts_with($base, '//') ? 'https:' . $base : $base)];
        } else {
            $hosts = self::_siteHosts();
        }

        return !in_array(self::_host($value), $hosts, true);
    }

    public static function uri(mixed $value): bool
    {
        if (!self::utf8($value) || preg_match('/[\x00-\x20\x7F\\\\]/', $value) || preg_match('/%(?![a-fA-F0-9]{2})/', $value)) {
            return false;
        }

        try {
            Uri::new($value);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public static function json(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        try {
            json_decode($value, true, 512, JSON_THROW_ON_ERROR);

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public static function uuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-fA-F0-9]{8}-(?:[a-fA-F0-9]{4}-){3}[a-fA-F0-9]{12}$/D', $value) === 1;
    }

    public static function ulid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-7][0-9A-HJKMNP-TV-Z]{25}$/D', $value) === 1;
    }

    public static function utf8(mixed $value): bool
    {
        return is_string($value) && preg_match('//u', $value) === 1;
    }

    public static function hexadecimal(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-fA-F0-9]+$/D', $value) === 1;
    }

    public static function base32(mixed $value): bool
    {
        return Encodings::isBase32($value);
    }

    public static function base64(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        $decoded = base64_decode($value, true);

        return $decoded !== false && base64_encode($decoded) === $value;
    }

    public static function ip(mixed $value): bool
    {
        return is_string($value) && filter_var($value, FILTER_VALIDATE_IP) !== false;
    }

    public static function ipv4(mixed $value): bool
    {
        return is_string($value) && filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false;
    }

    public static function ipv6(mixed $value): bool
    {
        return is_string($value) && filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
    }

    public static function domain(mixed $value): bool
    {
        $host = self::_hostname($value);

        return $host !== null && str_contains($host, '.');
    }

    public static function hostname(mixed $value): bool
    {
        return self::_hostname($value) !== null;
    }

    public static function meaningfulHtml(mixed $value): bool
    {
        if (!is_string($value) && !$value instanceof Markup) {
            return false;
        }

        try {
            if (Strings::squish(Html::text($value)) !== '') {
                return true;
            }

            return (new HtmlFragment($value))->hasMeaningfulElement();
        } catch (Throwable) {
            return false;
        }
    }

    public static function regex(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        $warning = false;
        set_error_handler(static function() use (&$warning) {
            $warning = true;

            return true;
        }, E_WARNING);

        try {
            // PHP exposes compilation through matching. Only the empty subject is
            // used; runtime limits do not make an otherwise compiled pattern invalid.
            preg_match($value, '');

            return !$warning && preg_last_error() !== PREG_INTERNAL_ERROR;
        } catch (Throwable) {
            return false;
        } finally {
            restore_error_handler();
        }
    }

    public static function finite(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && is_finite($value);
    }

    public static function infinite(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && is_infinite($value);
    }

    public static function nan(mixed $value): bool
    {
        return is_float($value) && is_nan($value);
    }

    private static function _hostname(mixed $value): ?string
    {
        if (!self::utf8($value) || $value === '') {
            return null;
        }

        $host = idn_to_ascii($value, IDNA_USE_STD3_RULES | IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46, $info);

        if ($host === false || ($info['errors'] ?? 0) !== 0) {
            return null;
        }

        $host = str_ends_with($host, '.') ? substr($host, 0, -1) : $host;

        if ($host === '' || strlen($host) > 253) {
            return null;
        }

        foreach (explode('.', $host) as $label) {
            if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D', $label)) {
                return null;
            }
        }

        return $host;
    }

    private static function _host(string $url): string
    {
        return rtrim(strtolower((string)Uri::new($url)->getHost()), '.');
    }

    private static function _siteHosts(): array
    {
        $hosts = [];

        foreach (Craft::$app->getSites()->getAllSites(true) as $site) {
            $url = $site->getBaseUrl();

            if ($url !== null && self::url($url)) {
                $hosts[] = self::_host($url);
            }
        }

        // A site whose base URL is relative is served from the request's own host.
        $request = Craft::$app->getRequest();

        if (!$request->getIsConsoleRequest() && ($host = $request->getHostName()) !== null) {
            $hosts[] = rtrim(strtolower($host), '.');
        }

        return array_values(array_unique($hosts));
    }
}
