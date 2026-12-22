<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\SessionManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SessionStatusController extends Controller
{
    public function __construct(private readonly SessionManager $sessions) {}

    public function show(Request $request): JsonResponse
    {
        $state = $this->sessions->evaluate($request, touchLastSeen: true);

        if (! $state['active']) {
            if (Auth::check()) {
                $this->sessions->clearBrowserSession($request);
            }

            return response()->json([
                'active' => false,
                'reason' => $state['reason'] ?? SessionManager::REASON_NONE,
            ]);
        }

        return response()->json([
            'active' => true,
            'reason' => null,
        ]);
    }
}
