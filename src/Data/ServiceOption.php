<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;

/**
 * Additional service of a shipment (ExportService) with up to eight positional parameters.
 *
 * Documented parameters: COD (1 amount, 2 currency, 3 variable symbol,
 * 4 IBAN), POJ insurance (1 value, 2 currency), SMS and PHO notifications
 * (1 phone with the recipient country prefix), RSE SENT registration
 * (1 reference, 2 key). Services available to an account are listed by
 * services().
 */
final readonly class ServiceOption
{
    /**
     * @param list<string|null> $parameters Parameter_1 to Parameter_8.
     */
    public function __construct(
        public string $code,
        public array $parameters = [],
    ) {}

    public static function cashOnDelivery(string|int|float $amount, string $currency, ?string $variableSymbol = null, ?string $iban = null): self
    {
        return new self('COD', [Values::amount($amount), strtoupper($currency), $variableSymbol, $iban !== null ? (string) preg_replace('/\s+/', '', $iban) : null]);
    }

    public static function insurance(string|int|float $value, string $currency): self
    {
        return new self('POJ', [Values::amount($value), strtoupper($currency)]);
    }

    public static function sms(string $phone): self
    {
        return new self('SMS', [$phone]);
    }

    public static function phoneNotification(string $phone): self
    {
        return new self('PHO', [$phone]);
    }

    public static function sent(string $reference, string $key): self
    {
        return new self('RSE', [$reference, $key]);
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        $payload = ['Code' => strtoupper($this->code)];

        for ($index = 0; $index < 8; $index++) {
            $payload['Parameter_' . ($index + 1)] = $this->parameters[$index] ?? null;
        }

        return $payload;
    }
}
