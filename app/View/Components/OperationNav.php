<?php

declare(strict_types=1);

namespace App\View\Components;

use App\Domain\Operation\Services\OperationNavigator;
use App\Models\Operation;
use App\Models\User;
use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * The bar that keeps an operation together: where you are, and every other part of it one click away.
 * Rendered on the operation itself and on every screen underneath it.
 */
final class OperationNav extends Component
{
    public function __construct(
        public Operation $operation,
        public ?string $current = null,
        public bool $breadcrumb = true,
        private readonly OperationNavigator $navigator = new OperationNavigator,
        private readonly ?Auth $auth = null,
    ) {}

    public function render(): View
    {
        $user = ($this->auth ?? app(Auth::class))->guard()->user();

        return view('components.operation-nav', [
            'sections' => $this->navigator->sections($this->operation, $user instanceof User ? $user : null),
        ]);
    }
}
