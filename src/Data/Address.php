<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;

/**
 * Postal address: name, street, city, zip code (up to 10 characters) and ISO 3166-1 alpha-2 country.
 */
final readonly class Address
{
    public function __construct(
        public string $name,
        public string $street,
        public string $city,
        public string $zipCode,
        public string $country = 'PL',
        public ?string $name2 = null,
    ) {}

    /**
     * @param array<array-key, mixed> $data Either API keys (Name, Street, ZipCode, ...) or configuration keys (name, street, zip_code, ...).
     */
    public static function fromArray(array $data): self
    {
        return new self(
            name: Values::string($data, 'Name') ?? Values::string($data, 'name') ?? '',
            street: Values::string($data, 'Street') ?? Values::string($data, 'street') ?? '',
            city: Values::string($data, 'City') ?? Values::string($data, 'city') ?? '',
            zipCode: Values::string($data, 'ZipCode') ?? Values::string($data, 'zip_code') ?? '',
            country: strtoupper(Values::string($data, 'Country') ?? Values::string($data, 'country') ?? 'PL'),
            name2: Values::string($data, 'Name2') ?? Values::string($data, 'name2'),
        );
    }

    /**
     * Problems with the address according to the OpenAPI schema.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        $problems = [];

        foreach (['name' => $this->name, 'street' => $this->street, 'city' => $this->city, 'zip code' => $this->zipCode] as $field => $value) {
            if (trim($value) === '') {
                $problems[] = $field . ' is required';
            } elseif (mb_strlen($value) > ($field === 'zip code' ? 10 : 50)) {
                $problems[] = sprintf('%s is longer than %d characters', $field, $field === 'zip code' ? 10 : 50);
            }
        }

        if (preg_match('/^[A-Z]{2}$/', $this->country) !== 1) {
            $problems[] = 'country must be an ISO 3166-1 alpha-2 code';
        }

        if ($this->name2 !== null && mb_strlen($this->name2) > 50) {
            $problems[] = 'name2 is longer than 50 characters';
        }

        return $problems;
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'Name' => $this->name,
            'Name2' => $this->name2,
            'Street' => $this->street,
            'City' => $this->city,
            'ZipCode' => $this->zipCode,
            'Country' => $this->country,
        ];
    }
}
