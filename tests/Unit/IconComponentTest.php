<?php

namespace Tests\Unit;

use App\Support\Icons;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;
use Tests\TestCase;

class IconComponentTest extends TestCase
{
    public function test_valid_icon_renders_svg_with_expected_class_and_regular_path(): void
    {
        $regularPath = Icons::get('LayoutDashboard')['regular'][0];

        $html = Blade::render('<x-icon name="LayoutDashboard" :size="18" class="extra-cls" />');

        $this->assertStringContainsString('<svg', $html);
        $this->assertStringContainsString('fl-icon fl-icon--layout-dashboard extra-cls', $html);
        $this->assertStringContainsString('viewBox="0 0 24 24"', $html);
        $this->assertStringContainsString('fill="currentColor"', $html);
        $this->assertStringContainsString($regularPath, $html);
        $this->assertStringNotContainsString('data-filled="true"', $html);
    }

    public function test_filled_icon_uses_filled_path_and_data_filled_attribute(): void
    {
        $filledPath = Icons::get('LayoutDashboard')['filled'][0];
        $regularPath = Icons::get('LayoutDashboard')['regular'][0];

        $html = Blade::render('<x-icon name="LayoutDashboard" :filled="true" :size="18" />');

        $this->assertStringContainsString('data-filled="true"', $html);
        $this->assertStringContainsString($filledPath, $html);
        $this->assertStringNotContainsString($regularPath, $html);
    }

    public function test_unknown_icon_throws_clear_exception(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Ikon tidak dikenal: UnknownIconName');

        Icons::get('UnknownIconName');
    }

    public function test_unknown_icon_in_blade_component_throws_exception(): void
    {
        try {
            Blade::render('<x-icon name="UnknownIconName" />');
            $this->fail('Seharusnya melempar exception untuk ikon tak dikenal.');
        } catch (ViewException $exception) {
            $root = $exception;
            while ($root->getPrevious() !== null) {
                $root = $root->getPrevious();
            }

            $this->assertInstanceOf(InvalidArgumentException::class, $root);
            $this->assertStringContainsString('Ikon tidak dikenal: UnknownIconName', $root->getMessage());
        }
    }
}
