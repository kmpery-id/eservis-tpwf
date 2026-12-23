<?php

namespace Tests\Unit;

use App\Enums\AdminServiceRating;
use App\Enums\ReviewResolution;
use App\Enums\ServiceStatus;
use App\Models\Service;
use App\Models\ServiceReview;
use App\Models\User;
use App\Services\ReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\TestCase;

class ReviewServiceTest extends TestCase
{
    use RefreshDatabase;

    private ReviewService $reviewService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->reviewService = app(ReviewService::class);
    }

    public function test_submits_review_on_diambil_ticket_and_records_technician_id(): void
    {
        $tech = User::factory()->teknisi()->create();
        $service = Service::factory()->create([
            'status' => ServiceStatus::DIAMBIL,
            'technician_id' => $tech->id,
        ]);

        $review = $this->reviewService->submit($service, [
            'rating' => 5,
            'resolution' => ReviewResolution::RESOLVED->value,
            'admin_service' => AdminServiceRating::GOOD->value,
            'comment' => '  Layanan cepat dan sangat rapi.  ',
        ]);

        $this->assertSame($service->id, $review->service_id);
        $this->assertSame(5, $review->rating);
        $this->assertSame(ReviewResolution::RESOLVED, $review->resolution);
        $this->assertSame(AdminServiceRating::GOOD, $review->admin_service);
        $this->assertSame('Layanan cepat dan sangat rapi.', $review->comment);
        $this->assertSame($tech->id, $review->technician_id);
    }

    public function test_rejects_review_when_ticket_not_diambil(): void
    {
        $service = Service::factory()->create([
            'status' => ServiceStatus::MENUNGGU_DIAMBIL,
        ]);

        try {
            $this->reviewService->submit($service, [
                'rating' => 4,
                'resolution' => 'RESOLVED',
                'admin_service' => 'GOOD',
            ]);
            $this->fail('Expected ConflictHttpException');
        } catch (ConflictHttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
            $this->assertSame('Ulasan dapat diberikan setelah perangkat diambil.', $e->getMessage());
        }

        $this->assertSame(0, ServiceReview::query()->where('service_id', $service->id)->count());
    }

    public function test_rejects_duplicate_review_with_409(): void
    {
        $service = Service::factory()->create([
            'status' => ServiceStatus::DIAMBIL,
        ]);

        $this->reviewService->submit($service, [
            'rating' => 5,
            'resolution' => 'RESOLVED',
            'admin_service' => 'GOOD',
            'comment' => 'Pertama',
        ]);

        try {
            $this->reviewService->submit($service, [
                'rating' => 3,
                'resolution' => 'PARTIAL',
                'admin_service' => 'FAIR',
                'comment' => 'Kedua',
            ]);
            $this->fail('Expected ConflictHttpException on duplicate review');
        } catch (ConflictHttpException $e) {
            $this->assertSame(409, $e->getStatusCode());
            $this->assertSame('Ulasan untuk tiket ini sudah dikirim.', $e->getMessage());
        }

        $this->assertSame(1, ServiceReview::query()->where('service_id', $service->id)->count());
    }
}
