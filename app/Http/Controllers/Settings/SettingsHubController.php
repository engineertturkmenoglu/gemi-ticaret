<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Domain\Identity\Services\SettingsSections;
use App\Domain\Identity\ValueObjects\SettingsSection;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * One door for everything that is configured rather than operated.
 */
final class SettingsHubController extends Controller
{
    public function __invoke(Request $request, SettingsSections $sections): View
    {
        /** @var User $user */
        $user = $request->user();
        $all = $sections->all($user);

        $grouped = [];
        foreach (SettingsSections::GROUPS as $group) {
            $inGroup = array_values(array_filter($all, fn (SettingsSection $section): bool => $section->group === $group));
            if ($inGroup !== []) {
                $grouped[$group] = $inGroup;
            }
        }

        return view('settings.hub', ['groups' => $grouped]);
    }
}
