<?php

namespace App\Http\Middleware;

use App\Support\SessionManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureValidSession
{
    public function __construct(private readonly SessionManager $sessions) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $state = $this->sessions->evaluate($request, touchLastSeen: true);

        if (! $state['active']) {
            $reason = $state['reason'] ?? SessionManager::REASON_NONE;
            $this->sessions->clearBrowserSession($request);

            if ($request->expectsJson()) {
                return response()->json([
                    'error' => SessionManager::messageForEndedParam($reason),
                    'reason' => $reason,
                ], 401);
            }

            return redirect()->route('login', ['ended' => $reason]);
        }

        return $next($request);
    }
}
