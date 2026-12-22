<?php

namespace Tests\Unit;

use App\Enums\Role;
use App\Models\User;
use App\Support\ActorLabel;
use PHPUnit\Framework\TestCase;

class ActorLabelTest extends TestCase
{
    private function makeUser(int $id, string $name, Role $role): User
    {
        $user = new User(['name' => $name, 'role' => $role]);
        $user->id = $id;

        return $user;
    }

    public function test_kepala_toko_continuing_admin_ticket_formats_with_owner_name_and_role(): void
    {
        $kepala = $this->makeUser(1, 'Budi Kepala', Role::KEPALA_TOKO);
        $adminOwner = $this->makeUser(2, 'Siti Admin', Role::ADMIN_SERVICE);

        $resolved = ActorLabel::format($kepala, $adminOwner);

        $this->assertSame('Siti Admin (dilanjutkan Kepala Toko: Budi Kepala)', $resolved['name']);
        $this->assertSame(Role::ADMIN_SERVICE, $resolved['role']);
        $this->assertSame(
            'Admin · Siti Admin (dilanjutkan Kepala Toko: Budi Kepala)',
            ActorLabel::timelineActor($kepala, $adminOwner),
        );
    }

    public function test_kepala_toko_on_own_or_other_kepala_ticket_uses_own_name_and_role(): void
    {
        $kepala1 = $this->makeUser(1, 'Budi Kepala', Role::KEPALA_TOKO);
        $kepala2 = $this->makeUser(3, 'Dedi Kepala', Role::KEPALA_TOKO);

        $own = ActorLabel::format($kepala1, $kepala1);
        $this->assertSame('Budi Kepala', $own['name']);
        $this->assertSame(Role::KEPALA_TOKO, $own['role']);
        $this->assertSame('Kepala Toko · Budi Kepala', ActorLabel::timelineActor($kepala1, $kepala1));

        $otherKepala = ActorLabel::format($kepala1, $kepala2);
        $this->assertSame('Budi Kepala', $otherKepala['name']);
        $this->assertSame(Role::KEPALA_TOKO, $otherKepala['role']);
    }

    public function test_admin_and_technician_keep_their_own_name_and_role(): void
    {
        $adminOwner = $this->makeUser(2, 'Siti Admin', Role::ADMIN_SERVICE);
        $teknisi = $this->makeUser(4, 'Andi Teknisi', Role::TEKNISI);

        $adminResult = ActorLabel::format($adminOwner, $adminOwner);
        $this->assertSame('Siti Admin', $adminResult['name']);
        $this->assertSame(Role::ADMIN_SERVICE, $adminResult['role']);
        $this->assertSame('Admin · Siti Admin', ActorLabel::timelineActor($adminOwner, $adminOwner));

        $techResult = ActorLabel::format($teknisi, $adminOwner);
        $this->assertSame('Andi Teknisi', $techResult['name']);
        $this->assertSame(Role::TEKNISI, $techResult['role']);
        $this->assertSame('Teknisi · Andi Teknisi', ActorLabel::timelineActor($teknisi, $adminOwner));
    }

    public function test_null_actor_and_role_labels(): void
    {
        $this->assertSame(['name' => '', 'role' => null], ActorLabel::format(null, null));
        $this->assertSame('Sistem', ActorLabel::roleLabel(null));
        $this->assertSame('Admin Service', ActorLabel::roleLabel(Role::ADMIN_SERVICE));
        $this->assertSame('Kepala Toko', ActorLabel::roleLabel(Role::KEPALA_TOKO));
        $this->assertSame('Teknisi', ActorLabel::roleLabel(Role::TEKNISI));
        $this->assertSame('Admin', ActorLabel::shortRoleLabel(Role::ADMIN_SERVICE));
    }
}
