<?php

use App\Enums\Role;
use App\Models\User;
use App\Support\Icons;
use App\Support\StatusLabel;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

if (app()->environment(['local', 'testing'])) {
    Route::get('/dev/ui', function (Request $request) {
        abort_unless(app()->environment(['local', 'testing']), 404);

        $role = Role::tryFrom((string) $request->query('role', Role::KEPALA_TOKO->value))
            ?? Role::KEPALA_TOKO;

        $profiles = [
            Role::KEPALA_TOKO->value => ['name' => 'Budi Santoso', 'username' => 'budi'],
            Role::ADMIN_SERVICE->value => ['name' => 'Siti Rahma', 'username' => 'siti'],
            Role::TEKNISI->value => ['name' => 'Andi Wijaya', 'username' => 'andi'],
        ];

        $profile = $profiles[$role->value];

        $currentUser = new User([
            'name' => $profile['name'],
            'username' => $profile['username'],
            'role' => $role,
        ]);

        $perPage = 15;
        $total = 150;
        $page = max(1, min(10, (int) $request->query('page', 1)));

        $paginator = new LengthAwarePaginator(
            array_fill(0, $perPage, null),
            $total,
            $perPage,
            $page,
            [
                'path' => url('/dev/ui'),
                'query' => ['role' => $role->value],
            ],
        );

        return view('dev.ui', [
            'currentUser' => $currentUser,
            'statusLabels' => StatusLabel::all(),
            'iconNames' => Icons::names(),
            'paginator' => $paginator,
        ]);
    })->name('dev.ui');
}
