<?php

namespace App\Exceptions;

use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class EventConflict extends RuntimeException implements ShouldntReport
{
    public function render(Request $request): JsonResponse|RedirectResponse
    {
        $message = __('The Event changed. Reload it before trying again.');

        return $request->expectsJson() ? response()->json(['message' => $message, 'code' => 'event_changed', 'errors' => ['conflict' => [$message]]], 409)
            : back()->withInput()->withErrors(['conflict' => $message]);
    }
}
