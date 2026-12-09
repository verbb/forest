<?php
namespace verbb\forest\helpers;

use verbb\forest\errors\InvalidArgumentException;

use craft\helpers\Html;

use DateTime;
use Closure;
use DateTimeInterface;
use DateTimeZone;
use Throwable;
use UConverter;

use League\Uri\Uri;
use Spatie\CalendarLinks\Link;

use Twig\Markup;

class Urls
{
    // Static Methods
    // =========================================================================

    public static function parts(mixed $uri): array
    {
        $uri = self::_uri($uri);

        return [
            'scheme' => $uri->getScheme(),
            'user' => $uri->getUsername(),
            'password' => $uri->getPassword(),
            'host' => $uri->getHost(),
            'port' => $uri->getPort(),
            'path' => $uri->getPath(),
            'query' => $uri->getQuery(),
            'fragment' => $uri->getFragment(),
        ];
    }

    public static function with(mixed $uri, mixed $changes): string
    {
        $components = self::_uri($uri)->toComponents();

        if (!is_array($changes)) {
            throw new InvalidArgumentException("parameter 'changes' must be a URI component map.");
        }

        foreach ($changes as $key => $value) {
            if (!in_array($key, ['scheme', 'user', 'password', 'host', 'port', 'path', 'query', 'fragment'], true)) {
                throw new InvalidArgumentException("parameter 'changes' contains an unknown URI component.");
            }

            if ($value !== null) {
                $value = $key === 'port' ? Values::integer($value, 'port', 0, 65535) : Values::string($value, $key);
            }

            $components[$key === 'password' ? 'pass' : $key] = $value;
        }

        try {
            // Apply the final component map atomically: intermediate states may be
            // invalid when the caller removes an authority and scheme together.
            return Uri::fromComponents($components)->toString();
        } catch (Throwable $exception) {
            throw new InvalidArgumentException("parameter 'changes' produces an invalid URI.", 0, $exception);
        }
    }

    public static function resolve(mixed $base, mixed $reference): string
    {
        $base = self::_uri($base, 'base');
        $reference = self::_uri($reference, 'reference');

        if (!$base->isAbsolute()) {
            throw new InvalidArgumentException("parameter 'base' must be an absolute URI.");
        }

        return $base->resolve($reference)->toString();
    }

    public static function queryPairs(mixed $query): array
    {
        $query = Values::text($query, 'query');

        if ($query === '') {
            return [];
        }

        if (preg_match('/%(?![a-fA-F0-9]{2})/', $query)) {
            throw new InvalidArgumentException("parameter 'query' contains malformed percent encoding.");
        }

        $result = [];

        foreach (explode('&', $query) as $pair) {
            [$key, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $result[] = [Values::string(rawurldecode($key), 'query key'), Values::string(rawurldecode($value), 'query value')];
        }

        return $result;
    }

    public static function queryString(mixed $pairs): string
    {
        if (!is_array($pairs) || !array_is_list($pairs)) {
            throw new InvalidArgumentException("parameter 'pairs' must be an ordered list of key/value pairs.");
        }

        $result = [];

        foreach ($pairs as $pair) {
            if (!is_array($pair) || !array_is_list($pair) || count($pair) !== 2) {
                throw new InvalidArgumentException("parameter 'pairs' must contain two-item key/value lists.");
            }

            $result[] = rawurlencode(self::_queryValue($pair[0])) . '=' . rawurlencode(self::_queryValue($pair[1]));
        }

        return implode('&', $result);
    }

    public static function query(mixed $uri, mixed $changes): string
    {
        // This checks the URI is valid, but the result is built from the original text, because
        // normalising it would re-encode pairs nobody asked to change.
        self::_uri($uri);
        $uri = Values::text($uri, 'uri');

        if (!is_array($changes)) {
            throw new InvalidArgumentException("parameter 'changes' must be a query-key map.");
        }

        if ($changes === []) {
            return $uri;
        }

        $replacements = [];

        foreach ($changes as $key => $value) {
            $key = self::_queryValue($key);
            $values = $value === null ? [] : (is_array($value) ? $value : [$value]);

            if (!array_is_list($values)) {
                throw new InvalidArgumentException('repeated query values must be a positional list.');
            }

            $replacements[$key] = array_map(fn($item) => [$key, self::_queryValue($item)], $values);
        }

        [$address, $fragment] = array_pad(explode('#', $uri, 2), 2, null);
        [$base, $query] = array_pad(explode('?', $address, 2), 2, '');
        $result = [];
        $emitted = [];

        // Only pairs being changed are re-encoded. The rest stay byte for byte: `q=a+b` keeps its
        // meaning, and `flag` and `a[]=1` keep the form their application expects.
        foreach ($query === '' ? [] : explode('&', $query) as $pair) {
            $key = rawurldecode(explode('=', $pair, 2)[0]);

            if (!array_key_exists($key, $replacements)) {
                $result[] = $pair;
            } elseif (!isset($emitted[$key])) {
                $emitted[$key] = true;

                if ($replacements[$key]) {
                    $result[] = self::queryString($replacements[$key]);
                }
            }
        }

        foreach ($replacements as $key => $pairs) {
            if (!isset($emitted[$key]) && $pairs) {
                $result[] = self::queryString($pairs);
            }
        }

        return $base . ($result ? '?' . implode('&', $result) : '') . ($fragment !== null ? '#' . $fragment : '');
    }

    public static function pathParts(mixed $path): array
    {
        $path = Values::text($path, 'path');
        $parts = pathinfo($path);

        return ['basename' => $parts['basename'], 'dirname' => $parts['dirname'] ?? '.', 'extension' => $parts['extension'] ?? '', 'stem' => $parts['filename']];
    }

    public static function queryParse(mixed $query): array
    {
        $query = Values::text($query, 'query');
        // PHP's parser intentionally provides bracket nesting, plus-as-space,
        // key normalisation and last-value-wins compatibility.
        $result = [];
        set_error_handler(static function(int $severity, string $message): never {
            throw new InvalidArgumentException($message);
        });

        try {
            parse_str($query, $result);
        } finally {
            restore_error_handler();
        }

        return $result;
    }

    public static function pathEdit(mixed $uri, mixed $changes): string
    {
        $uri = self::_uri($uri);

        if (!is_array($changes) || array_diff(array_keys($changes), ['extension', 'directory', 'suffix'])) {
            throw new InvalidArgumentException("parameter 'changes' accepts extension, directory and suffix.");
        }

        $path = $uri->getPath();

        // With no file name there's nothing to give an extension or suffix, and PHP would treat the last folder as one.
        if ($path === '' || str_ends_with($path, '/')) {
            throw new InvalidArgumentException("parameter 'uri' must have a path that ends in a file name.");
        }

        $parts = self::pathParts($path);

        // pathParts() reads a dotfile such as .env the way PHP does, as an extension with no name. Editing it
        // that way would lose the name, so a dotfile is treated as a name with no extension here.
        if ($parts['stem'] === '' && preg_match('/^\.[^.]+$/D', $parts['basename'])) {
            $parts['stem'] = $parts['basename'];
            $parts['extension'] = '';
        }

        $extension = $changes['extension'] ?? $parts['extension'];
        $suffix = $changes['suffix'] ?? '';
        $directory = $changes['directory'] ?? ($parts['dirname'] === '.' ? '' : $parts['dirname']);

        foreach (['extension' => $extension, 'suffix' => $suffix, 'directory' => $directory] as $name => $value) {
            Values::string($value, $name);

            if (preg_match('/[?#\x00-\x20\x7F]/', $value) || ($name !== 'directory' && str_contains($value, '/'))) {
                throw new InvalidArgumentException("parameter '$name' must be a URI path component.");
            }
        }

        $filename = $parts['stem'] . $suffix . ($extension !== '' ? '.' . ltrim($extension, '.') : '');
        $path = ($directory !== '' ? rtrim($directory, '/') . '/' : '') . $filename;

        return $uri->withPath($path)->toString();
    }

    public static function pathJoin(mixed ...$segments): string
    {
        $segments = array_map(fn($segment) => Values::text($segment, 'segments'), $segments);
        $nonempty = array_values(array_filter($segments, fn($segment) => $segment !== ''));

        if (!$nonempty) {
            return '';
        }

        $absolute = str_starts_with($nonempty[0], '/');
        $result = [];

        foreach (explode('/', implode('/', $segments)) as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }

            if ($segment === '..') {
                if ($result && end($result) !== '..') {
                    array_pop($result);
                } elseif ($absolute) {
                    throw new InvalidArgumentException("parameter 'segments' traverses above an absolute root.");
                } else {
                    $result[] = '..';
                }
            } else {
                $result[] = $segment;
            }
        }

        return $absolute ? '/' . implode('/', $result) : ($result ? implode('/', $result) : '.');
    }

    public static function calendarLink(mixed $event, mixed $provider = 'google', mixed $options = []): string
    {
        if (!is_array($event) || array_diff(array_keys($event), ['title', 'start', 'end', 'allDay', 'description', 'location'])) {
            throw new InvalidArgumentException("parameter 'event' must contain only title, start, end, allDay, description and location.");
        }

        foreach (['title', 'start', 'end'] as $key) {
            if (!array_key_exists($key, $event)) {
                throw new InvalidArgumentException("parameter 'event.{$key}' is required.");
            }
        }

        if (!$provider instanceof Closure && !in_array($provider, ['google', 'yahoo', 'ics', 'webOutlook', 'webOffice'], true)) {
            throw new InvalidArgumentException("parameter 'provider' must be google, yahoo, ics, webOutlook, webOffice or a Closure.");
        }

        if (!is_array($options)) {
            throw new InvalidArgumentException("parameter 'options' must be an array.");
        }

        $allDay = $event['allDay'] ?? false;

        if (!is_bool($allDay) || (array_key_exists('allDay', $event) && $event['allDay'] === null)) {
            throw new InvalidArgumentException("parameter 'event.allDay' must be a boolean.");
        }

        $title = Values::string($event['title'], 'event.title');
        $start = self::_calendarDate($event['start'], 'event.start', $allDay);
        $end = self::_calendarDate($event['end'], 'event.end', $allDay);

        if ($end < $start || ($allDay && $end == $start)) {
            throw new InvalidArgumentException("parameter 'event.end' must not precede event.start; all-day ends must follow it exclusively.");
        }

        // Fixed-offset zone names include an unescaped '+' in the provider's Google
        // URL. UTC preserves those instants and gives the provider a named zone.
        if (!$allDay && (preg_match('/^[+-]/', $start->getTimezone()->getName()) || $start->getTimezone()->getLocation() === false)) {
            $start->setTimezone(new DateTimeZone('UTC'));
        }

        $end->setTimezone($start->getTimezone());

        // The constructor accepts exclusive ends; Link::create adds a day for all-day
        // events. Mutable copies also avoid the dependency's ignored immutable setters.
        $link = new Link($title, $start, $end, $allDay);

        if (array_key_exists('description', $event)) {
            $link->description(Values::string($event['description'], 'event.description'));
        }

        if (array_key_exists('location', $event)) {
            $link->address(Values::string($event['location'], 'event.location'));
        }

        if ($provider instanceof Closure) {
            // Custom formatters receive the validated data rather than a mutable
            // vendor object. Only actual Closures are accepted from Twig.
            return Values::string($provider(['title' => $title, 'start' => clone $start, 'end' => clone $end, 'allDay' => $allDay, 'description' => $event['description'] ?? '', 'location' => $event['location'] ?? ''], $options), 'formatter result');
        }

        if ($provider !== 'ics') {
            foreach ($options as $key => $value) {
                self::_queryValue($key);

                if ($value !== null) {
                    self::_queryValue($value);
                }
            }

            return $link->$provider($options);
        }

        if (array_diff(array_keys($options), ['uid', 'url', 'reminder', 'format'])) {
            throw new InvalidArgumentException('ICS options may contain only uid, url, reminder and format.');
        }

        $format = $options['format'] ?? 'uri';

        if (!in_array($format, ['uri', 'file'], true)) {
            throw new InvalidArgumentException('ICS format must be uri or file.');
        }

        $properties = [];

        foreach (['uid' => 'UID', 'url' => 'URL'] as $key => $property) {
            if (array_key_exists($key, $options)) {
                $value = Values::string($options[$key], $key);

                if ($value === '' || preg_match('/[\x00-\x20\x7f]/', $value)) {
                    throw new InvalidArgumentException("ICS {$key} must be nonempty without whitespace or control characters.");
                }

                if ($key === 'url' && !self::_uri($value)->isAbsolute()) {
                    throw new InvalidArgumentException('ICS url must be absolute.');
                }

                $properties[$property] = $value;
            }
        }

        if (array_key_exists('reminder', $options)) {
            $reminder = $options['reminder'];

            if (!is_array($reminder) || array_diff(array_keys($reminder), ['time', 'description'])) {
                throw new InvalidArgumentException('ICS reminder must contain only time and description.');
            }

            $properties['REMINDER'] = [];

            if (array_key_exists('time', $reminder)) {
                $properties['REMINDER']['TIME'] = self::_calendarDate($reminder['time'], 'reminder.time', false);
            }

            if (array_key_exists('description', $reminder)) {
                // The 1.x generator does not escape supplied reminder descriptions.
                $properties['REMINDER']['DESCRIPTION'] = strtr(Values::string($reminder['description'], 'reminder.description'), ["\\" => "\\\\", "\r\n" => '\n', "\r" => '\n', "\n" => '\n', ',' => '\,', ';' => '\;']);
            }
        }

        return (new CalendarIcs($properties, ['format' => $format === 'file' ? 'file' : 'html']))->generate($link);
    }

    public static function decode(mixed $text): string
    {
        // Decoded like a query value, so `+` reads as a space. Bytes that don't form UTF-8 become U+FFFD,
        // because a stray `%FF` in content would otherwise fail the page when the result is escaped.
        return UConverter::transcode(urldecode(Values::text($text)), 'UTF-8', 'UTF-8');
    }

    public static function linkify(mixed $text, mixed $attributes = [], mixed $limit = 100): Markup
    {
        $attributes = Values::attributes($attributes);
        $limit = Values::integer($limit, 'limit', 1, 1000);
        $text = Values::text($text);

        if (strlen($text) > 65536) {
            throw new InvalidArgumentException("parameter 'text' must not exceed 65536 UTF-8 bytes.");
        }

        preg_match_all('~(?<![\w@.%+/:-])(?:(?:https?://|www\.)[^\s<>"]+|[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,})~iu', $text, $matches, PREG_OFFSET_CAPTURE);
        $result = '';
        $offset = 0;
        $links = 0;

        // Offsets are bytes, and the input is plain text: escape everything between links as well as each label.
        foreach ($matches[0] as [$raw, $start]) {
            if ($links >= $limit) {
                break;
            }

            $raw = self::_trimAddress($raw);
            $href = self::_linkTarget($raw);

            if ($href === null) {
                continue;
            }

            $result .= Html::encode(substr($text, $offset, $start - $offset));
            $result .= '<a href="' . Html::encode($href) . '"' . Html::renderTagAttributes($attributes) . '>' . Html::encode($raw) . '</a>';
            $offset = $start + strlen($raw);
            $links++;
        }

        $result .= Html::encode(substr($text, $offset));

        return new Markup($result, 'UTF-8');
    }

    private static function _calendarDate(mixed $value, string $parameter, bool $allDay): DateTime
    {
        if ($value instanceof DateTimeInterface) {
            $date = DateTime::createFromInterface($value);
        } else {
            $value = Values::string($value, $parameter);

            if ($allDay && preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts)) {
                if (!checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1])) {
                    throw new InvalidArgumentException("parameter '{$parameter}' must be a valid calendar date.");
                }

                $date = DateTime::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
            } elseif (preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})T([0-9]{2}):([0-9]{2}):([0-9]{2})(?:\.([0-9]{1,6}))?(Z|[+-]([0-9]{2}):([0-9]{2}))$/D', $value, $parts)) {
                if (!checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) || (int)$parts[4] > 23 || (int)$parts[5] > 59 || (int)$parts[6] > 59 || (int)($parts[9] ?? 0) > 23 || (int)($parts[10] ?? 0) > 59) {
                    throw new InvalidArgumentException("parameter '{$parameter}' contains an invalid date, time or offset.");
                }

                $date = new DateTime($value);
            } else {
                throw new InvalidArgumentException("parameter '{$parameter}' must be a DateTimeInterface or strict ISO8601 timestamp with timezone (date-only is allowed for all-day events).");
            }
        }

        if ($allDay) {
            if ($date->format('H:i:s.u') !== '00:00:00.000000') {
                throw new InvalidArgumentException("parameter '{$parameter}' must be a midnight date boundary for an all-day event.");
            }

            $date = DateTime::createFromFormat('!Y-m-d', $date->format('Y-m-d'), new DateTimeZone('UTC'));
        }

        return $date;
    }

    /**
     * Sentence punctuation after an address belongs to the sentence, and a closing bracket only belongs to the
     * address when it closes one the address opened, as in a Wikipedia link.
     */
    private static function _trimAddress(string $raw): string
    {
        while ($raw !== '') {
            if (preg_match('/(?![\/#%&@])[\p{Po}\p{Pi}\p{Pf}]$/u', $raw, $match)) {
                $raw = substr($raw, 0, -strlen($match[0]));

                continue;
            }

            foreach (['(' => ')', '[' => ']', '{' => '}'] as $open => $close) {
                if (str_ends_with($raw, $close) && substr_count($raw, $open) < substr_count($raw, $close)) {
                    $raw = substr($raw, 0, -1);

                    continue 2;
                }
            }

            break;
        }

        return $raw;
    }

    private static function _linkTarget(string $raw): ?string
    {
        if (!preg_match('~^(?:https?://|www\.)~i', $raw)) {
            return Predicates::email($raw) ? 'mailto:' . $raw : null;
        }

        $href = stripos($raw, 'www.') === 0 ? 'https://' . $raw : $raw;

        return Predicates::url($href) ? $href : null;
    }

    private static function _queryValue(mixed $value): string
    {
        if (!is_scalar($value) || (is_float($value) && !is_finite($value))) {
            throw new InvalidArgumentException('query keys and values must be finite scalars.');
        }

        return Values::string((string)$value, 'query value');
    }

    private static function _uri(mixed $uri, string $parameter = 'uri'): Uri
    {
        $uri = Values::text($uri, $parameter);

        try {
            return Uri::new($uri);
        } catch (Throwable $exception) {
            throw new InvalidArgumentException("parameter '{$parameter}' must be a valid URI reference.", 0, $exception);
        }
    }
}
