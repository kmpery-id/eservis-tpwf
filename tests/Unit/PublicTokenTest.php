<?php

namespace Tests\Unit;

use App\Support\PublicToken;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class PublicTokenTest extends TestCase
{
    public function test_generates_alphanumeric_token_with_default_and_custom_length(): void
    {
        $defaultToken = PublicToken::generate();
        $this->assertSame(18, strlen($defaultToken));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{18}$/', $defaultToken);

        $customToken = PublicToken::generate(32);
        $this->assertSame(32, strlen($customToken));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{32}$/', $customToken);
    }

    public function test_generated_tokens_are_unique(): void
    {
        $tokens = [];
        for ($i = 0; $i < 100; $i++) {
            $tokens[] = PublicToken::generate();
        }

        $this->assertCount(100, array_unique($tokens));
    }

    public function test_throws_exception_for_non_positive_length(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PublicToken::generate(0);
    }

    public function test_generates_48_char_hex_photo_token(): void
    {
        $first = PublicToken::generatePhotoToken();
        $second = PublicToken::generatePhotoToken();

        $this->assertSame(48, strlen($first));
        $this->assertMatchesRegularExpression('/^[a-f0-9]{48}$/', $first);
        $this->assertNotSame($first, $second);
    }
}
