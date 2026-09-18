<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Search\Services\GlobalSearch;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

final class SearchController extends Controller
{
    public function __invoke(Request $request, GlobalSearch $search): View
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $term = trim((string) ($validated['q'] ?? ''));

        /** @var User $user */
        $user = $request->user();

        return view('search', [
            'term' => $term,
            // The service needs two characters to look for anything; the page says so rather than
            // claiming nothing matched.
            'tooShort' => mb_strlen($term) < 2,
            'results' => $search->find($term, $user),
        ]);
    }
}
