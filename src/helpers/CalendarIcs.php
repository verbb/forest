<?php
namespace verbb\forest\helpers;

use Spatie\CalendarLinks\Generators\Ics;

class CalendarIcs extends Ics
{
    // Protected Methods
    // =========================================================================

    protected function escapeString(string $field): string
    {
        return strtr($field, ["\\" => "\\\\", "\r\n" => '\n', "\r" => '\n', "\n" => '\n', ',' => '\,', ';' => '\;']);
    }

    protected function buildLink(array $propertiesAndComponents): string
    {
        return 'data:text/calendar;charset=utf8;base64,' . base64_encode($this->buildFile($propertiesAndComponents));
    }

    protected function buildFile(array $propertiesAndComponents): string
    {
        $lines = [];

        foreach ($propertiesAndComponents as $line) {
            // The PHP 8.2-compatible engine omits the all-day value type and uses
            // a date-only stamp. Keep its duration while emitting valid ICS types.
            if (preg_match('/^DTSTART:([0-9]{8})$/D', $line, $matches)) {
                $line = 'DTSTART;VALUE=DATE:' . $matches[1];
            } elseif (preg_match('/^DTSTAMP:([0-9]{8})$/D', $line, $matches)) {
                $line = 'DTSTAMP:' . $matches[1] . 'T000000Z';
            }

            $prefix = '';

            while (strlen($prefix . $line) > 75) {
                $part = mb_strcut($line, 0, 75 - strlen($prefix), 'UTF-8');
                $lines[] = $prefix . $part;
                $line = substr($line, strlen($part));
                $prefix = ' ';
            }

            $lines[] = $prefix . $line;
        }

        return implode("\r\n", $lines) . "\r\n";
    }
}
