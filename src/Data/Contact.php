<?php

declare(strict_types=1);

namespace Beziworld\Geis\Data;

use Beziworld\Geis\Support\Values;

/**
 * Contact person: e-mail and full name up to 50 characters, phone up to 25 characters in international format (+48 600 700 800).
 */
final readonly class Contact
{
    public function __construct(
        public ?string $fullName = null,
        public ?string $phone = null,
        public ?string $email = null,
    ) {}

    /**
     * @param array<array-key, mixed> $data Either API keys (FullName, Phone, Email) or configuration keys (name, phone, email).
     */
    public static function fromArray(array $data): self
    {
        return new self(
            fullName: Values::string($data, 'FullName') ?? Values::string($data, 'name'),
            phone: Values::string($data, 'Phone') ?? Values::string($data, 'phone'),
            email: Values::string($data, 'Email') ?? Values::string($data, 'email'),
        );
    }

    public function isEmpty(): bool
    {
        return $this->fullName === null && $this->phone === null && $this->email === null;
    }

    /**
     * @return list<string>
     */
    public function problems(): array
    {
        $problems = [];

        if ($this->fullName !== null && mb_strlen($this->fullName) > 50) {
            $problems[] = 'contact name is longer than 50 characters';
        }

        if ($this->email !== null && (mb_strlen($this->email) > 50 || filter_var($this->email, FILTER_VALIDATE_EMAIL) === false)) {
            $problems[] = 'contact e-mail is invalid';
        }

        if ($this->phone !== null && (mb_strlen($this->phone) > 25 || preg_match('/^(\+|00)\d[\d ]{6,}$/', $this->phone) !== 1)) {
            $problems[] = 'contact phone must be in international format, for example +48 600 700 800';
        }

        return $problems;
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'Email' => $this->email,
            'FullName' => $this->fullName,
            'Phone' => $this->phone,
        ];
    }
}
