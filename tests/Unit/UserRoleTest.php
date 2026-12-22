<?php

namespace Tests\Unit;

use App\Enums\Role;
use App\Enums\ServiceStatus;
use App\Models\User;
use PHPUnit\Framework\TestCase;

class UserRoleTest extends TestCase
{
    public function test_user_role_helpers_for_all_three_roles(): void
    {
        $kepalaToko = new User(['role' => Role::KEPALA_TOKO]);
        $admin = new User(['role' => Role::ADMIN_SERVICE]);
        $teknisi = new User(['role' => Role::TEKNISI]);

        $this->assertTrue($kepalaToko->isOffice());
        $this->assertTrue($kepalaToko->isKepalaToko());
        $this->assertFalse($kepalaToko->isTechnician());

        $this->assertTrue($admin->isOffice());
        $this->assertFalse($admin->isKepalaToko());
        $this->assertFalse($admin->isTechnician());

        $this->assertFalse($teknisi->isOffice());
        $this->assertFalse($teknisi->isKepalaToko());
        $this->assertTrue($teknisi->isTechnician());
    }

    public function test_enum_labels_match_specification(): void
    {
        $this->assertSame('Kepala Toko', Role::KEPALA_TOKO->label());
        $this->assertSame('Admin Service', Role::ADMIN_SERVICE->label());
        $this->assertSame('Teknisi', Role::TEKNISI->label());

        $this->assertSame('Menunggu Komponen', ServiceStatus::MENUNGGU_SPAREPART->label());
        $this->assertSame('Sedang Diperiksa', ServiceStatus::DICEK->label());
        $this->assertSame('Claim Garansi', ServiceStatus::CLAIM_GARANSI->label());
    }
}
