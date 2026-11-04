<?php

declare(strict_types=1);

namespace Beziworld\Geis\Enums;

/**
 * GService instance: Geis Polska, Geis CZ or Geis SK. Accounts exist on one instance only.
 */
enum Country: string
{
    case Poland = 'pl';
    case Czechia = 'cz';
    case Slovakia = 'sk';

    public function baseUrl(bool $sandbox): string
    {
        return sprintf('https://%s.geis.%s', $sandbox ? 'gservicetest' : 'gservice', $this->value);
    }

    /**
     * Default Accept-Language of the instance.
     */
    public function language(): string
    {
        return match ($this) {
            self::Poland => 'pl-PL',
            self::Czechia => 'cs-CZ',
            self::Slovakia => 'sk-SK',
        };
    }
}
