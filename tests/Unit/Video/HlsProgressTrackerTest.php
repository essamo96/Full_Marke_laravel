<?php

namespace Tests\Unit\Video;

use App\Services\Video\HlsProgressTracker;
use PHPUnit\Framework\TestCase;

class HlsProgressTrackerTest extends TestCase
{
    public function test_reports_at_most_every_five_percent_and_never_one_hundred(): void
    {
        $seen = [];
        $tracker = new HlsProgressTracker(100.0, 5, function (int $percent) use (&$seen) {
            $seen[] = $percent;
        });

        $tracker->ingest($this->block(4.9));
        $this->assertSame([], $seen);

        $tracker->ingest($this->block(5.0));
        $this->assertSame([5], $seen);

        $tracker->ingest($this->block(7.0));
        $this->assertSame([5], $seen);

        $tracker->ingest($this->block(10.2));
        $this->assertSame([5, 10], $seen);

        $tracker->ingest($this->block(100.0));
        $this->assertSame([5, 10, 95], $seen);
        $this->assertNotContains(100, $seen);
    }

    private function block(float $seconds): string
    {
        $us = (int) round($seconds * 1_000_000);

        return "out_time_us={$us}\nprogress=continue\n";
    }
}
