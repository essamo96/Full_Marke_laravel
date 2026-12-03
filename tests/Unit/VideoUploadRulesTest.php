<?php

namespace Tests\Unit;

use App\Models\SubjectResource;
use App\Services\ResourceLibrary\LibraryException;
use App\Support\Library\VideoUploadRules;
use Tests\TestCase;

class VideoUploadRulesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'telegram.chat_video_max_bytes' => 48 * 1024 * 1024,
            'resource_library.upload.max_mp4_video_bytes' => 48 * 1024 * 1024,
            'resource_library.upload.max_encrypted_video_bytes' => 500 * 1024 * 1024,
            'resource_library.upload.max_video_bytes' => 500 * 1024 * 1024,
        ]);
    }

    public function test_mp4_mode_rejects_non_mp4_and_oversize(): void
    {
        VideoUploadRules::assert(SubjectResource::STORAGE_MP4, 1024, 'clip.mp4', 'video/mp4');

        try {
            VideoUploadRules::assert(SubjectResource::STORAGE_MP4, 1024, 'clip.mov', 'video/quicktime');
            $this->fail('MOV must not pass MP4 mode');
        } catch (LibraryException $e) {
            $this->assertSame('video_format', $e->errorCode);
            $this->assertStringContainsString('mp4', $e->getMessage());
        }

        try {
            VideoUploadRules::assert(SubjectResource::STORAGE_MP4, 49 * 1024 * 1024, 'clip.mp4', 'video/mp4');
            $this->fail('49 MB must not pass the 48 MB MP4 cap');
        } catch (LibraryException $e) {
            $this->assertSame('video_too_large', $e->errorCode);
            $this->assertStringContainsString('48 MB', $e->getMessage());
        }
    }

    public function test_encrypted_mode_allows_safe_formats_and_rejects_the_rest(): void
    {
        foreach (['clip.mp4', 'clip.mov', 'clip.mkv', 'clip.webm'] as $name) {
            VideoUploadRules::assert(SubjectResource::STORAGE_ENCRYPTED, 1024, $name);
        }

        try {
            VideoUploadRules::assert(SubjectResource::STORAGE_ENCRYPTED, 1024, 'clip.avi');
            $this->fail('AVI must not pass encrypted mode');
        } catch (LibraryException $e) {
            $this->assertSame('video_format', $e->errorCode);
        }

        try {
            VideoUploadRules::assert(SubjectResource::STORAGE_ENCRYPTED, 501 * 1024 * 1024, 'clip.mp4');
            $this->fail('501 MB must not pass the encrypted cap');
        } catch (LibraryException $e) {
            $this->assertSame('video_too_large', $e->errorCode);
            $this->assertStringContainsString('500 MB', $e->getMessage());
        }
    }

    public function test_legacy_max_video_bytes_still_caps_encrypted_uploads(): void
    {
        config(['resource_library.upload.max_video_bytes' => 10 * 1024 * 1024]);

        $this->assertSame(10 * 1024 * 1024, VideoUploadRules::encryptedMaxBytes());
    }
}
