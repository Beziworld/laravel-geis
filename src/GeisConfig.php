<?php

declare(strict_types=1);

namespace Beziworld\Geis;

use Beziworld\Geis\Data\Address;
use Beziworld\Geis\Data\Contact;
use Beziworld\Geis\Enums\Country;
use Beziworld\Geis\Enums\LabelFormat;
use Beziworld\Geis\Exceptions\InvalidConfiguration;
use Beziworld\Geis\Support\RetryPolicy;

/**
 * Validated, immutable configuration of one GService account.
 *
 * The customer code and password are issued by the Geis business manager,
 * separately for the test and the production environment of an instance
 * (pl, cz or sk).
 */
final readonly class GeisConfig
{
    /**
     * @param int $readRetries Additional attempts of read requests (retry.attempts minus one).
     * @param int $retrySleep Delay before the first retry in milliseconds, doubled for every next one.
     */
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
        public int $retrySleep = 200,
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
        $retry = is_array($config['retry'] ?? null) ? $config['retry'] : [];

        // The flat "read_retries" key only exists in configuration files published by earlier releases.
        $attempts = is_numeric($config['read_retries'] ?? null) ? (int) $config['read_retries'] + 1 : (is_numeric($retry['attempts'] ?? null) ? (int) $retry['attempts'] : 3);

        return new self(
            customerCode: $string($config, 'customer_code') ?? throw InvalidConfiguration::missing('customer_code', 'GEIS_CUSTOMER_CODE'),
            password: $string($config, 'password') ?? throw InvalidConfiguration::missing('password', 'GEIS_PASSWORD'),
            country: Country::tryFrom($country) ?? throw InvalidConfiguration::invalid('country', 'use pl, cz or sk.'),
            sandbox: filter_var($config['sandbox'] ?? false, FILTER_VALIDATE_BOOL),
            timeout: is_numeric($config['timeout'] ?? null) && (int) $config['timeout'] > 0 ? (int) $config['timeout'] : 30,
            language: $string($config, 'language'),
            readRetries: max(0, $attempts - 1),
            labelFormat: $format !== null ? (LabelFormat::tryFrom(strtoupper($format)) ?? throw InvalidConfiguration::invalid('label.format', 'use PDF, PDFO, ZPL, EPL or BMP.')) : LabelFormat::Pdf,
            labelPosition: is_numeric($label['position'] ?? null) ? max(1, (int) $label['position']) : 1,
            labelResolution: in_array($resolution, [200, 300], true) ? $resolution : throw InvalidConfiguration::invalid('label.resolution', 'use 200 or 300.'),
            sender: $address->name !== '' ? $address : null,
            senderContact: $contact->isEmpty() ? null : $contact,
            baseUrl: $string($config, 'base_url'),
            retrySleep: is_numeric($retry['sleep'] ?? null) ? max(0, (int) $retry['sleep']) : 200,
        );
    }

    /**
     * Retry rules for read requests.
     */
    public function retryPolicy(): RetryPolicy
    {
        return new RetryPolicy($this->readRetries + 1, $this->retrySleep);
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
