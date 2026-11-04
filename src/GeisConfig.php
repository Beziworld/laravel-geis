<?php

declare(strict_types=1);

namespace Beziworld\Geis;

use Beziworld\Geis\Data\Address;
use Beziworld\Geis\Data\Contact;
use Beziworld\Geis\Enums\Country;
use Beziworld\Geis\Enums\LabelFormat;
use Beziworld\Geis\Exceptions\InvalidConfiguration;

/**
 * Validated, immutable configuration of one GService account.
 *
 * The customer code and password are issued by the Geis business manager,
 * separately for the test and the production environment of an instance
 * (pl, cz or sk).
 */
final readonly class GeisConfig
{
    public function __construct(
        public string $customerCode,
        #[\SensitiveParameter]
        public string $password,
        public Country $country = Country::Poland,
        public bool $sandbox = false,
        public int $timeout = 30,
        public ?string $language = null,
        public int $readRetries = 2,
        public LabelFormat $labelFormat = LabelFormat::Pdf,
        public int $labelPosition = 1,
        public int $labelResolution = 200,
        public ?Address $sender = null,
        public ?Contact $senderContact = null,
        public ?string $baseUrl = null,
    ) {}

    /**
     * @param array<array-key, mixed> $config
     *
     * @throws InvalidConfiguration When credentials are missing or the country is not supported.
     */
    public static function fromArray(array $config): self
    {
        $string = static fn(array $source, string $key): ?string => is_scalar($source[$key] ?? null) && trim((string) $source[$key]) !== '' ? trim((string) $source[$key]) : null;
        $label = is_array($config['label'] ?? null) ? $config['label'] : [];
        $sender = is_array($config['sender'] ?? null) ? $config['sender'] : [];
        $country = strtolower($string($config, 'country') ?? 'pl');
        $format = $string($label, 'format');
        $address = Address::fromArray($sender);
        $contact = Contact::fromArray(is_array($sender['contact'] ?? null) ? $sender['contact'] : []);
        $resolution = is_numeric($label['resolution'] ?? null) ? (int) $label['resolution'] : 200;

        return new self(
            customerCode: $string($config, 'customer_code') ?? throw InvalidConfiguration::missing('customer_code', 'GEIS_CUSTOMER_CODE'),
            password: $string($config, 'password') ?? throw InvalidConfiguration::missing('password', 'GEIS_PASSWORD'),
            country: Country::tryFrom($country) ?? throw InvalidConfiguration::invalid('country', 'use pl, cz or sk.'),
            sandbox: filter_var($config['sandbox'] ?? false, FILTER_VALIDATE_BOOL),
            timeout: is_numeric($config['timeout'] ?? null) && (int) $config['timeout'] > 0 ? (int) $config['timeout'] : 30,
            language: $string($config, 'language'),
            readRetries: is_numeric($config['read_retries'] ?? null) ? max(0, (int) $config['read_retries']) : 2,
            labelFormat: $format !== null ? (LabelFormat::tryFrom(strtoupper($format)) ?? throw InvalidConfiguration::invalid('label.format', 'use PDF, PDFO, ZPL, EPL or BMP.')) : LabelFormat::Pdf,
            labelPosition: is_numeric($label['position'] ?? null) ? max(1, (int) $label['position']) : 1,
            labelResolution: in_array($resolution, [200, 300], true) ? $resolution : throw InvalidConfiguration::invalid('label.resolution', 'use 200 or 300.'),
            sender: $address->name !== '' ? $address : null,
            senderContact: $contact->isEmpty() ? null : $contact,
            baseUrl: $string($config, 'base_url'),
        );
    }

    public function baseUrl(): string
    {
        return rtrim($this->baseUrl ?? $this->country->baseUrl($this->sandbox), '/');
    }

    public function language(): string
    {
        return $this->language ?? $this->country->language();
    }
}
