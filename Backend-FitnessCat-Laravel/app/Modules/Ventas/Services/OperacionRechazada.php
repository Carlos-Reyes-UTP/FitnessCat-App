<?php

namespace App\Modules\Ventas\Services;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class OperacionRechazada extends \DomainException
{
    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $this->getMessage()], $this->getCode() ?: 422);
        }

        return back()->with('error', $this->getMessage());
    }

    public function report(): bool
    {
        return true;
    }
}
