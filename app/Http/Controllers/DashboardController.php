<?php

namespace App\Http\Controllers;

use App\Models\Service;
use App\Models\User;
use App\Services\DashboardService;
use App\Services\ServiceIntakeService;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, DashboardService $dashboardService): View
    {
        /** @var User $actor */
        $actor = $request->user();

        if ($actor->isTechnician()) {
            $data = $dashboardService->forTechnician($actor);

            return view('dashboard.technician', [
                'data' => $data,
                'monthLabel' => Format::monthLabel($data['period']),
            ]);
        }

        $data = $dashboardService->forOffice($actor);

        $rawQueue = is_scalar($request->query('queue'))
            ? trim((string) $request->query('queue'))
            : '';
        $activeQueue = in_array($rawQueue, DashboardService::QUEUE_TABS, true)
            ? $rawQueue
            : 'all';

        $technicians = User::query()
            ->activeTechnicians()
            ->get(['id', 'name', 'username', 'role']);

        return view('dashboard.office', [
            'data' => $data,
            'monthLabel' => Format::monthLabel($data['period']),
            'activeQueue' => $activeQueue,
            'queueFilters' => DashboardService::QUEUE_FILTERS,
            'lateMinutes' => DashboardService::LATE_MINUTES,
            'isKepalaToko' => $actor->isKepalaToko(),
            'isMine' => $data['queueScope'] === 'MINE',
            'technicians' => $technicians,
            'deviceTypes' => ServiceIntakeService::DEVICE_TYPES,
            'serviceTypes' => ServiceIntakeService::SERVICE_TYPES,
            'claimServiceType' => Service::TYPE_WARRANTY_CLAIM,
        ]);
    }
}
