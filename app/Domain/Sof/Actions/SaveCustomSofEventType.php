<?php

declare(strict_types=1);

namespace App\Domain\Sof\Actions;

use App\Domain\Laytime\Enums\LaytimeEffect;
use App\Domain\Sof\Enums\SofCategory;
use App\Domain\Sof\Exceptions\InvalidSofEvent;
use App\Models\SofEventType;
use Illuminate\Support\Str;

/**
 * Company-specific event vocabulary (e.g. "Customs inspection", "Rain — hatches closed").
 * Custom types never carry a laytime milestone; that semantics is reserved to system types.
 */
final class SaveCustomSofEventType
{
    public function __invoke(string $name, SofCategory $category, bool $isPeriod, bool $isActive = true, ?SofEventType $type = null, LaytimeEffect $laytimeEffect = LaytimeEffect::Counts): SofEventType
    {
        if ($type !== null && $type->isGlobal()) {
            throw new InvalidSofEvent('name', 'sof.errors.system_type_readonly');
        }

        $name = Str::squish($name);
        $code = 'custom_'.Str::slug($name, '_');

        $taken = SofEventType::query()
            ->where(fn ($q) => $q->where('code', $code)->orWhere('name', $name))
            ->when($type, fn ($q, SofEventType $t) => $q->whereKeyNot($t->id))
            ->exists();
        if ($taken) {
            throw new InvalidSofEvent('name', 'sof.errors.type_exists');
        }

        $type ??= new SofEventType;
        $type->fill(['code' => $code, 'name' => $name, 'category' => $category, 'is_period' => $isPeriod, 'laytime_effect' => $laytimeEffect, 'is_active' => $isActive, 'sort_order' => 500]);
        $type->save();

        return $type;
    }
}
