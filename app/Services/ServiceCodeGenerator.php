<?php

namespace App\Services;

use App\Models\ServiceCounter;
use Illuminate\Support\Facades\DB;

class ServiceCodeGenerator
{
    public function next(?int $year = null): string
    {
        $targetYear = $year ?? (int) now()->year;

        $generate = function () use ($targetYear): string {
            DB::table('service_counters')->insertOrIgnore([
                'year' => $targetYear,
                'last_number' => 0,
                'updated_at' => now(),
            ]);

            /** @var ServiceCounter $counter */
            $counter = ServiceCounter::query()
                ->where('year', $targetYear)
                ->lockForUpdate()
                ->firstOrFail();

            $nextNumber = $counter->last_number + 1;
            $counter->forceFill(['last_number' => $nextNumber])->save();

            return sprintf('SRV-%d-%04d', $targetYear, $nextNumber);
        };

        if (DB::transactionLevel() > 0) {
            return $generate();
        }

        return DB::transaction($generate);
    }
}
