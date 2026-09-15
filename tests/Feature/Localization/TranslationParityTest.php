<?php

declare(strict_types=1);

namespace Tests\Feature\Localization;

use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every enabled locale must translate every key English defines (and nothing English does not),
 * so adding a language is a checklist, not a hunt.
 */
final class TranslationParityTest extends TestCase
{
    #[Test]
    public function every_enabled_locale_has_the_same_translation_keys_as_english(): void
    {
        $reference = $this->keys('en');
        $this->assertNotEmpty($reference);

        foreach (array_keys((array) config('cargoflow.locales')) as $locale) {
            if ($locale === 'en') {
                continue;
            }

            $keys = $this->keys($locale);

            $this->assertSame([], array_values(array_diff($reference, $keys)), "Keys missing in [{$locale}]");
            $this->assertSame([], array_values(array_diff($keys, $reference)), "Keys in [{$locale}] unknown to [en]");
        }
    }

    #[Test]
    public function no_translation_is_empty(): void
    {
        foreach (array_keys((array) config('cargoflow.locales')) as $locale) {
            foreach ($this->values($locale) as $key => $value) {
                $this->assertNotSame('', trim($value), "Empty translation [{$locale}] {$key}");
            }
        }
    }

    /**
     * @return list<string>
     */
    private function keys(string $locale): array
    {
        $keys = array_keys($this->values($locale));
        sort($keys);

        return $keys;
    }

    /**
     * @return array<string, string>
     */
    private function values(string $locale): array
    {
        $values = [];

        foreach (glob(lang_path($locale.'/*.php')) ?: [] as $file) {
            /** @var array<string, mixed> $group */
            $group = require $file;
            foreach (Arr::dot($group) as $key => $value) {
                $values[basename($file, '.php').'.'.$key] = (string) $value;
            }
        }

        $json = lang_path($locale.'.json');
        if (is_file($json)) {
            /** @var array<string, string> $strings */
            $strings = json_decode((string) file_get_contents($json), true, flags: JSON_THROW_ON_ERROR);
            foreach ($strings as $key => $value) {
                $values['json.'.$key] = $value;
            }
        }

        return $values;
    }
}
