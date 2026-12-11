<?php

namespace Tests\Unit;

use Tests\TestCase;

class VideoQueueConfigTest extends TestCase
{
    public function test_database_videos_retry_after_outlives_the_worker_timeout(): void
    {
        $jobTimeout = (int) config('resource_library.video.timeout');
        $retryAfter = (int) config('queue.connections.database_videos.retry_after');
        $workerTimeout = $jobTimeout + 100;

        $this->assertSame(14400, $jobTimeout);
        $this->assertSame(14600, $retryAfter);
        $this->assertGreaterThan($workerTimeout, $retryAfter);
        $this->assertSame('videos', config('queue.connections.database_videos.queue'));
    }

    public function test_video_encoder_defaults_to_veryfast_for_shared_hosting(): void
    {
        $this->assertSame('veryfast', config('resource_library.video.encoder.preset'));
        $this->assertSame('veryfast', config('resource_library.video.common.preset'));
    }

    public function test_phpunit_clears_video_queue_connection_so_jobs_stay_on_sync(): void
    {
        $this->assertNull(config('resource_library.video.connection'));
        $this->assertSame('sync', config('queue.default'));
    }
}
