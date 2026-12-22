<?php

namespace Tests\Unit;

use App\Services\UrgencyDetector;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class UrgencyDetectorTest extends TestCase
{
    #[TestWith(['I can smell gas in the kitchen', true])]
    #[TestWith(['Water is pouring through the ceiling', true])]
    #[TestWith(['We have no heat', true])]
    #[TestWith(['The smoke detector battery is chirping', false])]
    #[TestWith(['The dishwasher is making a noise', false])]
    #[TestWith(['Is the gas bill included in the rent?', false])]
    public function test_it_spots_emergencies(string $message, bool $expected): void
    {
        $this->assertSame($expected, (new UrgencyDetector)->isUrgent($message));
    }
}
