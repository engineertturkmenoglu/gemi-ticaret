<?php

declare(strict_types=1);

namespace App\Domain\Localization\Services;

use Illuminate\Contracts\Config\Repository as Config;

final readonly class SupportedLocales
{
    public function __construct(private Config $config) {}

    /**
     * @return list<string>
     */
    public function codes(): array
    {
        /** @var array<string, array{name: string, native: string, dir: string}> $locales */
        $locales = $this->config->get('cargoflow.locales', []);

        return array_keys($locales);
    }

    public function isSupported(?string $locale): bool
    {
        return $locale !== null && in_array($locale, $this->codes(), true);
    }

    /**
     * @return array<string, string> code => native name
     */
    public function options(): array
    {
        /** @var array<string, array{name: string, native: string, dir: string}> $locales */
        $locales = $this->config->get('cargoflow.locales', []);

        return array_map(static fn (array $locale): string => $locale['native'], $locales);
    }

    public function direction(string $locale): string
    {
        $dir = $this->config->get("cargoflow.locales.{$locale}.dir");

        return $dir === 'rtl' ? 'rtl' : 'ltr';
    }

    public function fallback(): string
    {
        return (string) $this->config->get('app.fallback_locale', 'en');
    }
}
