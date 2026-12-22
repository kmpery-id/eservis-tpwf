<?php

namespace Tests\Unit;

use App\Support\BackUrl;
use PHPUnit\Framework\TestCase;

class BackUrlTest extends TestCase
{
    public function test_allows_valid_internal_services_paths(): void
    {
        $this->assertSame('/services', BackUrl::sanitize('/services'));
        $this->assertSame('/services?q=asus&page=2', BackUrl::sanitize('/services?q=asus&page=2'));
        $this->assertSame(
            '/services?status=MENUNGGU_REVIEW_ADMIN%2CSELESAI&owner=me',
            BackUrl::sanitize('/services?status=MENUNGGU_REVIEW_ADMIN%2CSELESAI&owner=me'),
        );
        $this->assertSame('/services/15', BackUrl::sanitize('/services/15'));
        $this->assertSame('/services', BackUrl::sanitize('  /services  '));
    }

    public function test_rejects_malicious_external_and_non_services_urls(): void
    {
        $invalidUrls = [
            null,
            '',
            '   ',
            'https://evil.example/services',
            'http://evil.example/services?q=1',
            '//evil.example/services',
            '///evil.example/services',
            'javascript:alert(1)',
            '/dashboard',
            '/users',
            '/services-evil',
            '/services/../users',
            '/services/./12',
            '/services\\..\\users',
            "/services?q=1\r\nSet-Cookie: a=b",
            'services?q=1',
        ];

        foreach ($invalidUrls as $url) {
            $this->assertSame(
                '/services',
                BackUrl::sanitize($url),
                'Seharusnya menolak URL: '.var_export($url, true),
            );
        }
    }
}
