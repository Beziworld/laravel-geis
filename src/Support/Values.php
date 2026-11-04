<?php

declare(strict_types=1);

namespace Beziworld\Geis\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Conversions between PHP values and the JSON representation used by GService.
 *
 * Dates are exchanged as local date-times without an offset (for example
 * "2026-11-05T00:00:00"); the service runs in Central European time, the
 * same zone for Poland, Czechia and Slovakia. Amounts are read as decimal
 * strings so that no precision is lost.
 */
final class Values
{
    public const string TIMEZONE = 'Europe/Warsaw';

    public static function dateTime(DateTimeInterface $date): string
    {
        return CarbonImmutable::instance($date)->setTimezone(self::TIMEZONE)->format('Y-m-d\TH:i:s');
    }

    /**
     * Midnight of the given day in local time, as used for pickup and shipment dates.
     */
    public static function day(DateTimeInterface $date): string
    {
        return CarbonImmutable::instance($date)->setTimezone(self::TIMEZONE)->format('Y-m-d\T00:00:00');
    }

    public static function parseDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '' || str_starts_with($value, '0001-01-01')) {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, self::TIMEZONE)->setTimezone(self::TIMEZONE);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function string(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function int(array $data, string $key): ?int
    {
        $value = $data[$key] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function bool(array $data, string $key): bool
    {
        return filter_var($data[$key] ?? false, FILTER_VALIDATE_BOOL);
    }

    /**
     * Reads a number as a decimal string (for example "150.00" for a weight or a price).
     *
     * @param array<array-key, mixed> $data
     */
    public static function decimal(array $data, string $key, int $scale = 2): ?string
    {
        $value = $data[$key] ?? null;

        return is_numeric($value) ? number_format((float) $value, $scale, '.', '') : null;
    }

    /**
     * Normalises a user supplied amount to a decimal string.
     *
     * @throws \InvalidArgumentException When the value is not numeric.
     */
    public static function amount(string|int|float $value, int $scale = 2): string
    {
        $normalized = is_string($value) ? str_replace([' ', ','], ['', '.'], trim($value)) : $value;

        if (! is_numeric($normalized)) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a numeric value.', $value));
        }

        return number_format((float) $normalized, $scale, '.', '');
    }

    /**
     * Rounds a measure for JSON output.
     */
    public static function number(float $value, int $precision = 3): float
    {
        return round($value, $precision);
    }

    /**
     * @param array<array-key, mixed> $data
     * @return list<array<array-key, mixed>>
     */
    public static function list(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        return is_array($value) ? array_values(array_filter($value, is_array(...))) : [];
    }

    /**
     * Query string with repeated keys for arrays (shipmentNumbers=a&shipmentNumbers=b), as the API expects.
     *
     * @param array<string, scalar|list<scalar>|null> $query
     */
    public static function query(array $query): string
    {
        $parts = [];

        foreach ($query as $key => $value) {
            foreach (is_array($value) ? $value : [$value] as $item) {
                if ($item === null) {
                    continue;
                }

                $parts[] = rawurlencode($key) . '=' . rawurlencode(is_bool($item) ? ($item ? 'true' : 'false') : (string) $item);
            }
        }

        return implode('&', $parts);
    }
}
