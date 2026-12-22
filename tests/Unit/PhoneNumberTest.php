<?php

namespace Tests\Unit;

use App\Services\PhoneNumber;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class PhoneNumberTest extends TestCase
{
    #[TestWith(['(512) 555-0142', '1', '+15125550142'])]
    #[TestWith(['1-512-555-0142', '1', '+15125550142'])]
    #[TestWith(['+44 20 7946 0958', '1', '+442079460958'])]
    #[TestWith(['0917 555 0142', '63', '+639175550142'])]
    #[TestWith(['123', '1', null])]
    #[TestWith([null, '1', null])]
    public function test_it_normalizes_numbers(?string $raw, string $countryCode, ?string $expected): void
    {
        $this->assertSame($expected, PhoneNumber::normalize($raw, $countryCode));
    }
}
