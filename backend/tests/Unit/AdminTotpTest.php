<?php

namespace Tests\Unit;

use App\Identity\AdminIdentity;
use PHPUnit\Framework\TestCase;

final class AdminTotpTest extends TestCase
{
    public function test_rfc_6238_sha1_known_answers_keep_the_six_rightmost_digits(): void
    {
        // RFC 6238 Appendix B, SHA-1 column, published eight-digit vectors.
        $vectors = [
            59 => '94287082',
            1111111109 => '07081804',
            1111111111 => '14050471',
            1234567890 => '89005924',
            2000000000 => '69279037',
            20000000000 => '65353130',
        ];
        foreach ($vectors as $time => $expected) {
            self::assertSame(substr($expected, -6), AdminIdentity::totpForStep('12345678901234567890', intdiv($time, 30)));
        }
    }
}
