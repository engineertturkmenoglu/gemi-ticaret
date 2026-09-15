<?php

declare(strict_types=1);

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Localization\Services\SupportedLocales;
use Illuminate\Support\Str;

/**
 * Custom roles may not impersonate system roles in any enabled language.
 */
final readonly class ReservedRoleNames
{
    public function __construct(private SupportedLocales $locales) {}

    public function isReserved(string $name): bool
    {
        return in_array($this->normalize($name), $this->all(), true);
    }

    /**
     * @return list<string>
     */
    public function all(): array
    {
        $names = [];

        foreach (SystemRole::cases() as $role) {
            $names[] = $this->normalize($role->value);

            foreach ($this->locales->codes() as $locale) {
                $names[] = $this->normalize((string) trans('permissions.roles.'.$role->value.'.name', [], $locale));
            }
        }

        return array_values(array_unique($names));
    }

    private function normalize(string $name): string
    {
        return Str::of($name)->squish()->lower()->replace(['_', '-'], ' ')->toString();
    }
}
