<?php

namespace Tests\Feature\ResourceLibrary;

use App\Support\Library\ChunkUploads;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Pion\Laravel\ChunkUpload\Storage\ChunkStorage;
use Tests\Concerns\BuildsLibraryScenario;
use Tests\TestCase;

/**
 * Chunked uploads on a bad line: parts out of order, a lost answer after the merge, a cancelled
 * upload, stale parts, and the logs that explain what happened.
 */
class ChunkedUploadReliabilityTest extends TestCase
{
    use BuildsLibraryScenario;
    use DatabaseTransactions;

    private const PART = 2048;

    private ?string $sessionCookie = null;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('protected_videos');
        Storage::fake(config('chunk-upload.storage.disk', 'local'));
    }

    private function t(string $name): string
    {
        return route('teacher.library.'.$name);
    }

    /** @return array<string, mixed> */
    private function fields(int $number, int $total, string $identifier, ?int $totalSize = null): array
    {
        return [
            'resumableChunkNumber' => $number,
            'resumableTotalChunks' => $total,
            'resumableChunkSize' => self::PART,
            'resumableCurrentChunkSize' => self::PART,
            'resumableTotalSize' => $totalSize ?? $total * self::PART,
            'resumableType' => 'video/mp4',
            'resumableIdentifier' => $identifier,
            'resumableFilename' => 'lecture.mp4',
            'resumableRelativePath' => 'lecture.mp4',
        ];
    }

    /** Sends part `$number` (filled with its own digit) in the same login session as the previous requests. */
    private function sendPart(array $s, int $number, int $total, string $identifier, ?int $totalSize = null)
    {
        // a plain temp file: UploadedFile::fake() sits on tmpfile(), which Windows deletes once pion moves it
        $tmp = tempnam(sys_get_temp_dir(), 'chunk');
        file_put_contents($tmp, str_repeat((string) $number, self::PART));

        $response = $this->client($s)->post(
            $this->t('upload-chunk'),
            $this->fields($number, $total, $identifier, $totalSize) + ['file' => new UploadedFile($tmp, 'lecture.mp4', 'video/mp4', null, true)],
            ['Accept' => 'application/json'],
        );
        $this->keepSession($response);

        return $response;
    }

    private function client(array $s)
    {
        $client = $this->actingAs($s['teacher'], 'teacher');

        return $this->sessionCookie ? $client->withCookie(config('session.cookie'), $this->sessionCookie) : $client;
    }

    private function keepSession($response): void
    {
        $cookie = $response->getCookie(config('session.cookie'));
        if ($cookie && ! $this->sessionCookie) {
            $this->sessionCookie = $cookie->getValue();
        }
    }

    private function chunkFiles(): array
    {
        return Storage::disk(config('chunk-upload.storage.disk', 'local'))->allFiles('chunks');
    }

    public function test_parts_arriving_out_of_order_are_merged_complete_by_the_request_that_brings_the_last_one(): void
    {
        $s = $this->scenario();

        // the highest chunk overtakes the others: the stock handler merged a file with holes here
        $this->sendPart($s, 3, 3, 'ooo-1')->assertOk()->assertJsonMissingPath('path');
        $this->sendPart($s, 1, 3, 'ooo-1')->assertOk()->assertJsonMissingPath('path');
        $path = $this->sendPart($s, 2, 3, 'ooo-1')->assertOk()->json('path');

        $this->assertNotNull($path);
        $this->assertSame(
            str_repeat('1', self::PART).str_repeat('2', self::PART).str_repeat('3', self::PART),
            Storage::disk('protected_videos')->get($path),
        );
        $this->assertSame([], $this->chunkFiles(), 'no part or empty directory is left behind');
    }

    public function test_a_part_sent_again_after_the_merge_gets_the_same_answer_instead_of_a_new_upload(): void
    {
        $s = $this->scenario();

        $this->sendPart($s, 1, 2, 'lost-answer');
        $path = $this->sendPart($s, 2, 2, 'lost-answer')->json('path');

        // the answer to the last part was lost on the way: resumable.js sends it again
        $this->sendPart($s, 2, 2, 'lost-answer')
            ->assertOk()
            ->assertJsonPath('path', $path)
            ->assertJsonPath('resumed', true);
        $this->assertSame([], $this->chunkFiles());

        // and a reload that probes the parts is handed the result as well
        $this->client($s)
            ->get($this->t('upload-chunk.status').'?'.http_build_query($this->fields(1, 2, 'lost-answer')))
            ->assertOk()
            ->assertJsonPath('path', $path);
    }

    public function test_a_merge_that_does_not_add_up_to_the_announced_size_is_refused_and_cleaned(): void
    {
        $s = $this->scenario();
        Log::spy();

        $this->sendPart($s, 1, 2, 'short', 5000);
        $this->sendPart($s, 2, 2, 'short', 5000)
            ->assertStatus(422)
            ->assertJsonValidationErrors('file');

        $this->assertSame([], $this->chunkFiles());
        $this->assertSame([], Storage::disk('protected_videos')->files('incoming'));
        Log::shouldHaveReceived('error')->with('library.upload.size-mismatch', Mockery::on(
            fn (array $context) => $context['upload_id'] === 'short' && $context['merged_bytes'] === 2 * self::PART && $context['file_bytes'] === 5000
        ));
    }

    public function test_cancelling_an_upload_deletes_its_parts_and_directories(): void
    {
        $s = $this->scenario();

        $this->sendPart($s, 1, 3, 'cancel-me');
        $this->sendPart($s, 2, 3, 'cancel-me');
        $this->assertCount(2, $this->chunkFiles());

        $this->client($s)
            ->withCredentials()
            ->deleteJson($this->t('upload-chunk.parts.discard'), [
                'resumableIdentifier' => 'cancel-me',
                'resumableFilename' => 'lecture.mp4',
            ])
            ->assertOk()
            ->assertJsonPath('parts', 2);

        $this->assertSame([], $this->chunkFiles());
        $this->assertSame([], Storage::disk(config('chunk-upload.storage.disk', 'local'))->allDirectories('chunks'));
    }

    public function test_stale_parts_and_empty_directories_are_pruned_but_recent_uploads_are_kept(): void
    {
        $disk = Storage::disk(config('chunk-upload.storage.disk', 'local'));
        $disk->put('chunks/rjs-/old/aaaa/1.part', 'old');
        $disk->put('chunks/rjs-/new/bbbb/1.part', 'new');
        $disk->makeDirectory('chunks/rjs-/empty/cccc');

        $prefix = ChunkStorage::storage()->getDiskPathPrefix();
        $old = time() - 30 * 3600;
        touch($prefix.'chunks/rjs-/old/aaaa/1.part', $old);
        foreach (['chunks/rjs-/old/aaaa', 'chunks/rjs-/old', 'chunks/rjs-/empty/cccc', 'chunks/rjs-/empty'] as $directory) {
            @touch($prefix.$directory, $old);
        }

        $this->artisan('library:prune-chunks', ['--dry-run' => true])->assertSuccessful();
        $this->assertTrue($disk->exists('chunks/rjs-/old/aaaa/1.part'), 'a dry run deletes nothing');
        $this->assertSame(
            ['files' => 1, 'bytes' => 3, 'directories' => 4],
            ChunkUploads::prune(24, dryRun: true),
        );

        $this->artisan('library:prune-chunks')->assertSuccessful();

        $this->assertFalse($disk->exists('chunks/rjs-/old/aaaa/1.part'));
        $this->assertTrue($disk->exists('chunks/rjs-/new/bbbb/1.part'));
        // whole branches go in one pass, even though deleting their contents refreshed their mtime
        $this->assertEqualsCanonicalizing(
            ['chunks/rjs-', 'chunks/rjs-/new', 'chunks/rjs-/new/bbbb'],
            $disk->allDirectories('chunks'),
        );
    }

    public function test_the_upload_area_is_pruned_once_an_hour_even_without_cron(): void
    {
        $s = $this->scenario();
        $disk = Storage::disk(config('chunk-upload.storage.disk', 'local'));
        $disk->put('chunks/rjs-/abandoned/x/1.part', 'old');
        touch(ChunkStorage::storage()->getDiskPathPrefix().'chunks/rjs-/abandoned/x/1.part', time() - 30 * 3600);

        $this->sendPart($s, 1, 2, 'trigger')->assertOk();

        $this->assertFalse($disk->exists('chunks/rjs-/abandoned/x/1.part'));
        $this->assertCount(1, $this->chunkFiles(), 'the upload in progress is kept');
    }

    public function test_refused_chunks_and_browser_reported_problems_reach_the_log_with_upload_context(): void
    {
        $s = $this->scenario();
        Log::spy();

        $payload = $this->fields(1, 1, 'bad-type');
        $payload['resumableFilename'] = 'clip.avi';
        $this->client($s)->post($this->t('upload-chunk'), $payload, ['Accept' => 'application/json'])->assertStatus(422);

        Log::shouldHaveReceived('warning')->with('library.upload.chunk-rejected', Mockery::on(
            fn (array $context) => $context['upload_id'] === 'bad-type' && $context['chunk'] === 1 && $context['total_chunks'] === 1
        ));

        $this->client($s)->postJson($this->t('upload-chunk.report'), [
            'reason' => 'stalled',
            'resumableIdentifier' => 'slow-line',
            'resumableFilename' => 'lecture.mp4',
            'resumableChunkNumber' => 4,
            'resumableTotalChunks' => 11,
            'resumableTotalSize' => 60611646,
            'attempt' => 2,
        ])->assertNoContent();

        Log::shouldHaveReceived('warning')->with('library.upload.client-stalled', Mockery::on(
            fn (array $context) => $context['upload_id'] === 'slow-line' && $context['chunk'] === 4 && $context['total_chunks'] === 11 && $context['file_bytes'] === 60611646
        ));
    }

    public function test_upload_ids_are_scoped_to_the_session_so_two_users_never_share_parts(): void
    {
        $s = $this->scenario();
        $this->sendPart($s, 1, 2, 'same-id');

        $this->sessionCookie = null;
        $this->sendPart($s, 1, 2, 'same-id');

        $this->assertCount(2, $this->chunkFiles());
        $this->assertNotNull(ChunkUploads::staleHours());
    }
}
