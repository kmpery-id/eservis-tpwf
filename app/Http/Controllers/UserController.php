<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Models\User;
use App\Services\UserManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class UserController extends Controller
{
    public function __construct(private readonly UserManager $users) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', User::class);

        $editParam = $request->query('edit');
        $editingUser = is_string($editParam) && ctype_digit($editParam)
            ? $this->users->findForEdit((int) $editParam)
            : null;

        return view('users.index', [
            'users' => $this->users->paginate(),
            'editingUser' => $editingUser,
            'roles' => Role::cases(),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $this->users->create($request->validated());

        return redirect()
            ->route('users.index')
            ->with('status', 'Pengguna berhasil ditambahkan.');
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        Gate::authorize('update', $user);

        /** @var User $actor */
        $actor = $request->user();

        $this->users->update($user, $request->validated(), $actor);

        return redirect()
            ->route('users.index')
            ->with('status', 'Perubahan pengguna berhasil disimpan.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('delete', $user);

        /** @var User $actor */
        $actor = $request->user();

        $this->users->deactivate($user, $actor);

        $page = $request->integer('page', 1);

        return redirect()
            ->route('users.index', $page > 1 ? ['page' => $page] : [])
            ->with('status', 'Pengguna berhasil dinonaktifkan.');
    }
}
