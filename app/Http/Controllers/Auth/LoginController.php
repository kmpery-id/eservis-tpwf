<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Support\LoginLimiter;
use App\Support\SessionManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class LoginController extends Controller
{
    private static ?string $dummyPasswordHash = null;

    public function __construct(
        private readonly LoginLimiter $limiter,
        private readonly SessionManager $sessions,
    ) {}

    public function create(Request $request): View
    {
        return view('auth.login', [
            'sessionNotice' => SessionManager::messageForEndedParam($request->query('ended')),
        ]);
    }

    public function store(LoginRequest $request): JsonResponse|RedirectResponse
    {
        $username = trim((string) $request->validated('username'));
        $password = (string) $request->validated('password');
        $force = $request->boolean('force');

        $retryAfter = $this->limiter->retryAfter($request, $username);
        if ($retryAfter > 0) {
            $message = $this->limiter->lockedMessage($retryAfter);

            if ($request->expectsJson()) {
                return response()
                    ->json(['error' => $message], 429)
                    ->header('Retry-After', (string) $retryAfter);
            }

            return back()
                ->withInput($request->only('username'))
                ->withErrors(['username' => $message]);
        }

        $user = User::query()
            ->where('username', $username)
            ->where('is_active', true)
            ->first();

        $passwordValid = Hash::check($password, $user?->password ?? $this->dummyHash());

        if (! $user || ! $passwordValid) {
            $this->limiter->recordFailure($request, $username);
            $message = 'Username atau password salah.';

            if ($request->expectsJson()) {
                return response()->json(['error' => $message], 401);
            }

            return back()
                ->withInput($request->only('username'))
                ->withErrors(['username' => $message]);
        }

        $this->limiter->recordSuccess($request, $username);

        $activeElsewhere = $force
            ? null
            : $this->sessions->findActiveSessionElsewhere($request, $user);

        if ($activeElsewhere !== null) {
            $message = 'Akun ini sedang login di perangkat atau browser lain.';

            if ($request->expectsJson()) {
                return response()->json([
                    'code' => 'SESSION_ACTIVE_ELSEWHERE',
                    'error' => $message,
                    'lastSeenAt' => $activeElsewhere['lastSeenAt'],
                ], 409);
            }

            return back()
                ->withInput($request->only('username'))
                ->withErrors(['username' => $message]);
        }

        $this->sessions->startExclusiveSession($request, $user);

        $redirectUrl = route('dashboard');

        if ($request->expectsJson()) {
            return response()->json(['redirect' => $redirectUrl]);
        }

        return redirect()->to($redirectUrl);
    }

    public function destroy(Request $request): JsonResponse|RedirectResponse
    {
        $state = $this->sessions->evaluate($request, touchLastSeen: false);

        if ($state['user'] !== null) {
            $this->sessions->revokeUserSessions($state['user']);
        }

        $this->sessions->clearBrowserSession($request);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'redirect' => route('login'),
            ]);
        }

        return redirect()->route('login');
    }

    private function dummyHash(): string
    {
        return self::$dummyPasswordHash ??= Hash::make('eservice-dummy-password-for-timing-protection');
    }
}
