<?php

use App\Enums\Role;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\SessionStatusController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\DiagnosisController;
use App\Http\Controllers\EstimateController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProgressController;
use App\Http\Controllers\PublicTrackingController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ServiceController;
use App\Http\Controllers\ServiceDocumentController;
use App\Http\Controllers\ServiceWhatsappController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UserController;
use App\Models\User;
use App\Support\Icons;
use App\Support\StatusLabel;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::get('/foto/{token}', [PhotoController::class, 'show'])->name('photos.show');

Route::middleware('throttle:30,1')->group(function (): void {
    Route::get('/tracking', [PublicTrackingController::class, 'index'])->name('tracking.index');
    Route::get('/tracking/{serviceCode}', [PublicTrackingController::class, 'show'])->name('tracking.show');
});

Route::middleware('throttle:10,1')->group(function (): void {
    Route::post('/tracking/{serviceCode}/approval', [PublicTrackingController::class, 'decideApproval'])
        ->name('tracking.approval');
    Route::post('/tracking/{serviceCode}/review', [PublicTrackingController::class, 'submitReview'])
        ->name('tracking.review');
});

Route::get('/session/status', [SessionStatusController::class, 'show'])->name('session.status');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

Route::middleware(['auth', 'valid.session'])->group(function (): void {
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::post('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/services', [ServiceController::class, 'index'])->name('services.index');
    Route::get('/services/{service}', [ServiceController::class, 'show'])->whereNumber('service')->name('services.show');
    Route::get('/services/{service}/status-poll', [ServiceController::class, 'statusPoll'])
        ->whereNumber('service')
        ->name('services.status-poll');
    Route::post('/services/{service}/start-check', [DiagnosisController::class, 'startCheck'])
        ->whereNumber('service')
        ->name('services.start-check');
    Route::post('/services/{service}/diagnoses', [DiagnosisController::class, 'store'])
        ->whereNumber('service')
        ->name('services.diagnoses.store');
    Route::put('/diagnoses/{diagnosis}', [DiagnosisController::class, 'update'])
        ->whereNumber('diagnosis')
        ->name('diagnoses.update');
    Route::post('/diagnoses/{diagnosis}/submit', [DiagnosisController::class, 'submit'])
        ->whereNumber('diagnosis')
        ->name('diagnoses.submit');
    Route::post('/services/{service}/activities', [ActivityController::class, 'store'])
        ->whereNumber('service')
        ->name('services.activities.store');
    Route::post('/services/{service}/status', [ProgressController::class, 'updateStatus'])
        ->whereNumber('service')
        ->name('services.status.update');

    Route::middleware('office')->group(function (): void {
        Route::get('/services/new', [ServiceController::class, 'create'])->name('services.create');
        Route::post('/services', [ServiceController::class, 'store'])->name('services.store');
        Route::get('/services/{service}/receipt', [ServiceDocumentController::class, 'receipt'])
            ->whereNumber('service')
            ->name('services.receipt');
        Route::get('/services/{service}/invoice', [ServiceDocumentController::class, 'invoice'])
            ->whereNumber('service')
            ->name('services.invoice');
        Route::post('/services/{service}/assign-technician', [ServiceController::class, 'assignTechnician'])
            ->whereNumber('service')
            ->name('services.assign-technician');
        Route::post('/services/{service}/items', [EstimateController::class, 'storeItem'])
            ->whereNumber('service')
            ->name('services.items.store');
        Route::put('/service-items/{item}', [EstimateController::class, 'updateItem'])
            ->whereNumber('item')
            ->name('service-items.update');
        Route::delete('/service-items/{item}', [EstimateController::class, 'destroyItem'])
            ->whereNumber('item')
            ->name('service-items.destroy');
        Route::post('/diagnoses/{diagnosis}/review', [EstimateController::class, 'reviewDiagnosis'])
            ->whereNumber('diagnosis')
            ->name('diagnoses.review');
        Route::post('/services/{service}/approvals', [ApprovalController::class, 'store'])
            ->whereNumber('service')
            ->name('services.approvals.store');
        Route::post('/services/{service}/payments', [PaymentController::class, 'store'])
            ->whereNumber('service')
            ->name('services.payments.store');
        Route::post('/services/{service}/ready-for-pickup', [ProgressController::class, 'readyForPickup'])
            ->whereNumber('service')
            ->name('services.ready-for-pickup');
        Route::post('/services/{service}/pickup', [ProgressController::class, 'pickup'])
            ->whereNumber('service')
            ->name('services.pickup');
        Route::post('/services/{service}/whatsapp/send', [ServiceWhatsappController::class, 'sendTicketEvent'])
            ->whereNumber('service')
            ->name('services.whatsapp.send');
        Route::post('/services/{service}/whatsapp/contact', [ServiceWhatsappController::class, 'sendContact'])
            ->whereNumber('service')
            ->name('services.whatsapp.contact');
        Route::post('/whatsapp/outbox/{message}/retry', [ServiceWhatsappController::class, 'retry'])
            ->whereNumber('message')
            ->name('whatsapp.outbox.retry');
        Route::get('/customers', [CustomerController::class, 'index'])->name('customers.index');
        Route::post('/customers', [CustomerController::class, 'store'])->name('customers.store');
        Route::put('/customers/{customer}', [CustomerController::class, 'update'])->name('customers.update');
        Route::get('/devices', [DeviceController::class, 'index'])->name('devices.index');
        Route::post('/devices', [DeviceController::class, 'store'])->name('devices.store');
        Route::put('/devices/{device}', [DeviceController::class, 'update'])->name('devices.update');
    });

    Route::middleware('kepala')->group(function (): void {
        Route::get('/users', [UserController::class, 'index'])->name('users.index');
        Route::post('/users', [UserController::class, 'store'])->name('users.store');
        Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
        Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');
        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/print', [ReportController::class, 'print'])->name('reports.print');
        Route::get('/reports/export/{type}', [ReportController::class, 'export'])
            ->whereIn('type', ['services', 'technicians', 'payments', 'reviews'])
            ->name('reports.export');
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
        Route::get('/settings/whatsapp/status', [SettingsController::class, 'status'])->name('settings.whatsapp.status');
        Route::post('/settings/whatsapp/connect', [SettingsController::class, 'connect'])->name('settings.whatsapp.connect');
        Route::post('/settings/whatsapp/disconnect', [SettingsController::class, 'disconnect'])->name('settings.whatsapp.disconnect');
        Route::put('/settings/whatsapp/settings', [SettingsController::class, 'updateSettings'])->name('settings.whatsapp.update');
        Route::post('/settings/whatsapp/test', [SettingsController::class, 'sendTest'])->name('settings.whatsapp.test');
    });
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
