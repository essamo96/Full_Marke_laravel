<?php

namespace Tests\Feature\ResourceLibrary;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsLibraryScenario;
use Tests\TestCase;

class LibraryFaststartTest extends TestCase
{
    use BuildsLibraryScenario;
    use DatabaseTransactions;

    public function test_dry_run_lists_mp4s_whose_moov_is_at_the_end(): void
    {
        Storage::fake('protected_videos');
        $s = $this->scenario();

        $needs = 'resources/needs-faststart.mp4';
        $ok = 'resources/already-faststart.mp4';
        $this->writeMp4($needs, mdatFirst: true);
        $this->writeMp4($ok, mdatFirst: false);

        $video = $this->makeResource($s, $s['lesson1'], [], ['type' => 'video', 'url' => $needs, 'title' => 'يحتاج']);
        $this->makeResource($s, $s['lesson2'], [], ['type' => 'video', 'url' => $ok, 'title' => 'جاهز']);

        $this->artisan('library:faststart', ['--all' => true, '--dry-run' => true])
            ->assertSuccessful()
            ->expectsOutputToContain("would rewrite #{$video->id}");
    }

    public function test_command_requires_id_or_all(): void
    {
        $this->artisan('library:faststart')->assertFailed();
    }

    private function writeMp4(string $relative, bool $mdatFirst): void
    {
        $boxes = $mdatFirst
            ? [$this->box('ftyp', 'isom'), $this->box('mdat', str_repeat('v', 32)), $this->box('moov', 'x')]
            : [$this->box('ftyp', 'isom'), $this->box('moov', 'x'), $this->box('mdat', str_repeat('v', 32))];

        Storage::disk('protected_videos')->put($relative, implode('', $boxes));
    }

    private function box(string $type, string $payload): string
    {
        return pack('N', 8 + strlen($payload)).$type.$payload;
    }
}
