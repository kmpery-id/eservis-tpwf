<?php

namespace Tests\Feature;

use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

class PaginationViewTest extends TestCase
{
    public function test_first_page_of_ten_displays_range_and_disables_prev(): void
    {
        $paginator = new LengthAwarePaginator(
            array_fill(0, 15, null),
            150,
            15,
            1,
            ['path' => '/services'],
        );

        $html = $paginator->links()->toHtml();

        $this->assertStringContainsString('Menampilkan 1-15 dari 150 data', $html);
        $this->assertMatchesRegularExpression('/<button[^>]*disabled[^>]*>.*Prev<\/button>/', $html);
        $this->assertStringContainsString('class="pagination-ellipsis"', $html);
        $this->assertStringContainsString('href="/services?page=2"', $html);
        $this->assertStringContainsString('href="/services?page=10"', $html);
    }

    public function test_middle_page_renders_window_with_both_ellipses(): void
    {
        $paginator = new LengthAwarePaginator(
            array_fill(0, 15, null),
            150,
            15,
            5,
            ['path' => '/services'],
        );

        $html = $paginator->links()->toHtml();

        $this->assertStringContainsString('Menampilkan 61-75 dari 150 data', $html);
        $this->assertSame(2, substr_count($html, 'class="pagination-ellipsis"'));
        $this->assertStringContainsString('href="/services?page=4"', $html);
        $this->assertStringContainsString('href="/services?page=6"', $html);
        $this->assertStringContainsString('rel="prev"', $html);
        $this->assertStringContainsString('rel="next"', $html);
    }

    public function test_last_page_disables_next_button(): void
    {
        $paginator = new LengthAwarePaginator(
            array_fill(0, 15, null),
            150,
            15,
            10,
            ['path' => '/services'],
        );

        $html = $paginator->links()->toHtml();

        $this->assertStringContainsString('Menampilkan 136-150 dari 150 data', $html);
        $this->assertMatchesRegularExpression('/<button[^>]*disabled[^>]*>Next.*<\/button>/', $html);
    }
}
