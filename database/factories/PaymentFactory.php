<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'service_id' => Service::factory(),
            'amount' => fake()->randomElement([50000, 100000, 150000, 250000]),
            'payment_type' => PaymentType::PAYMENT,
            'payment_method' => fake()->randomElement(PaymentMethod::cases()),
            'note' => 'Pembayaran diterima di loket servis.',
            'received_by' => User::factory()->adminService(),
            'paid_at' => now(),
        ];
    }

    public function dp(): static
    {
        return $this->state(fn () => [
            'payment_type' => PaymentType::DP,
            'note' => 'Uang muka (DP) penerimaan servis.',
        ]);
    }

    public function finalPayment(): static
    {
        return $this->state(fn () => [
            'payment_type' => PaymentType::FINAL_PAYMENT,
            'note' => 'Pelunasan saat pengambilan unit.',
        ]);
    }

    public function refund(): static
    {
        return $this->state(fn () => [
            'payment_type' => PaymentType::REFUND,
            'note' => 'Pengembalian kelebihan pembayaran.',
        ]);
    }
}
