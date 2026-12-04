<?php

namespace Tests\Feature;

use App\Http\Middleware\EnforceStudentDeviceLock;
use App\Models\Registration;
use App\Models\ResourceGroupLink;
use App\Models\Student;
use App\Models\StudentAccessDenial;
use App\Models\SubjectResource;
use App\Models\VideoAccessLog;
use App\Support\StudentAccessError;
use App\Support\StudentDeviceLock;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\BuildsLibraryScenario;
use Tests\TestCase;

class StudentAccessDenialTest extends TestCase
{
    use BuildsLibraryScenario;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('protected_videos');
        // postJson/getJson omit cookies unless credentials are enabled.
        $this->withCredentials();
    }

    public function test_not_enrolled_student_gets_e_gate_06(): void
    {
        $s = $this->scenario();
        $resource = $this->placedVideo($s);
        $outsider = $this->verifiedStudent();

        $this->actingAs($outsider, 'student')
            ->getJson(route('student.resources.resolve', $resource))
            ->assertForbidden()
            ->assertJsonPath('code', StudentAccessError::GATE_NOT_ENROLLED);

        $this->assertDenial($outsider, $resource, StudentAccessError::GATE_NOT_ENROLLED);
    }

    public function test_student_waiting_for_a_group_gets_e_gate_02(): void
    {
        $s = $this->scenario();
        $resource = $this->placedVideo($s, [$s['groupA']], ['is_shared' => false]);
        $student = $this->verifiedStudent();
        Registration::factory()->create([
            'student_id' => $student->id,
            'subject_id' => $s['subject']->id,
            'group_id' => null,
            'status' => 'fully_paid',
        ]);

        $this->actingAs($student, 'student')
            ->getJson(route('student.resources.resolve', $resource))
            ->assertForbidden()
            ->assertJsonPath('code', StudentAccessError::GATE_UNGROUPED);

        $this->assertDenial($student, $resource, StudentAccessError::GATE_UNGROUPED);
    }

    public function test_paused_or_unshared_group_gets_e_gate_03(): void
    {
        $s = $this->scenario();
        $resource = $this->placedVideo($s, [$s['groupA']], ['is_shared' => false]);
        $student = $this->verified($s['students']['C']);

        $this->actingAs($student, 'student')
            ->getJson(route('student.resources.resolve', $resource))
            ->assertForbidden()
            ->assertJsonPath('code', StudentAccessError::GATE_AUDIENCE);

        $this->assertDenial($student, $resource, StudentAccessError::GATE_AUDIENCE);
    }

    public function test_excluded_student_gets_e_gate_04(): void
    {
        $s = $this->scenario();
        $resource = $this->placedVideo($s);
        $student = $this->verified($s['students']['A']);
        $this->exclude($resource, $s['subject']->id, [$student->id]);

        $this->actingAs($student, 'student')
            ->getJson(route('student.resources.resolve', $resource))
            ->assertForbidden()
            ->assertJsonPath('code', StudentAccessError::GATE_EXCLUDED);

        $this->assertDenial($student, $resource, StudentAccessError::GATE_EXCLUDED);
    }

    public function test_unplaced_resource_gets_e_gate_05(): void
    {
        $s = $this->scenario();
        $resource = SubjectResource::factory()->unplaced()->create([
            'subject_id' => $s['subject']->id,
            'is_shared' => true,
            'type' => 'video',
            'url' => 'resources/unplaced.mp4',
            'processing_status' => 'ready',
        ]);
        Storage::disk('protected_videos')->put($resource->url, 'bytes');
        $student = $this->verified($s['students']['A']);

        $this->actingAs($student, 'student')
            ->getJson(route('student.resources.resolve', $resource))
            ->assertForbidden()
            ->assertJsonPath('code', StudentAccessError::GATE_UNPLACED);

        $this->assertDenial($student, $resource, StudentAccessError::GATE_UNPLACED);
    }

    public function test_missing_device_cookie_on_start_gets_e_dev_01(): void
    {
        $s = $this->scenario();
        $resource = $this->placedVideo($s);
        $student = $this->verified($s['students']['A']);

        $this->actingAs($student, 'student')
            ->postJson(route('student.video.start', $resource))
            ->assertForbidden()
            ->assertJsonPath('code', StudentAccessError::DEV_UNKNOWN);

        $this->assertDenial($student, $resource, StudentAccessError::DEV_UNKNOWN);
    }

    public function test_unknown_device_on_start_gets_e_dev_02(): void
    {
        $s = $this->scenario();
        $resource = $this->placedVideo($s);
        $student = $this->verified($s['students']['A']);
        $student->update(['locked_device_id' => json_encode(['known-device'])]);

        $this->withoutMiddleware(EnforceStudentDeviceLock::class)
            ->actingAs($student, 'student')
            ->withUnencryptedCookie(StudentDeviceLock::COOKIE, 'other-device')
            ->postJson(route('student.video.start', $resource))
            ->assertForbidden()
            ->assertJsonPath('code', StudentAccessError::DEV_NOT_ALLOWED);

        $this->assertDenial($student, $resource, StudentAccessError::DEV_NOT_ALLOWED);
    }

    public function test_stream_without_session_gets_e_ses_01(): void
    {
        $s = $this->scenario();
        $resource = $this->placedVideo($s);
        $student = $this->verified($s['students']['A']);

        $this->actingAs($student, 'student')
            ->getJson(route('student.video.stream', $resource).'?st=missing')
            ->assertForbidden()
            ->assertJsonPath('code', StudentAccessError::SES_CLOSED);

        $this->assertDenial($student, $resource, StudentAccessError::SES_CLOSED);
    }

    public function test_expired_stream_token_gets_e_ses_02(): void
    {
        $s = $this->scenario();
        $resource = $this->placedVideo($s);
        $student = $this->verified($s['students']['A']);
        $device = (string) Str::uuid();

        VideoAccessLog::create([
            'subject_resource_id' => $resource->id,
            'student_id' => $student->id,
            'session_token' => 'expired-token',
            'device_id' => $device,
            'expires_at' => now()->subMinute(),
        ]);

        $this->actingAs($student, 'student')
            ->withUnencryptedCookie(StudentDeviceLock::COOKIE, $device)
            ->getJson(route('student.video.stream', $resource).'?st=expired-token')
            ->assertForbidden()
            ->assertJsonPath('code', StudentAccessError::SES_EXPIRED);

        $this->assertDenial($student, $resource, StudentAccessError::SES_EXPIRED);
    }

    public function test_stream_bound_to_another_device_gets_e_dev_03(): void
    {
        $s = $this->scenario();
        $resource = $this->placedVideo($s);
        $student = $this->verified($s['students']['A']);

        VideoAccessLog::create([
            'subject_resource_id' => $resource->id,
            'student_id' => $student->id,
            'session_token' => 'session-a',
            'device_id' => 'device-a',
            'expires_at' => now()->addHour(),
        ]);

        $this->actingAs($student, 'student')
            ->withUnencryptedCookie(StudentDeviceLock::COOKIE, 'device-b')
            ->getJson(route('student.video.stream', $resource).'?st=session-a')
            ->assertForbidden()
            ->assertJsonPath('code', StudentAccessError::DEV_SESSION_MISMATCH);

        $this->assertDenial($student, $resource, StudentAccessError::DEV_SESSION_MISMATCH);
    }

    public function test_admin_denials_index_shows_preview_modal_instead_of_a_path_column(): void
    {
        $s = $this->scenario();
        $s['admin']->givePermissionTo(Permission::firstOrCreate([
            'name' => 'admin.students_access_denials.view',
            'guard_name' => 'admin',
        ]));
        $student = $this->verified($s['students']['A']);
        $resource = $this->placedVideo($s);

        StudentAccessDenial::query()->create([
            'student_id' => $student->id,
            'subject_resource_id' => $resource->id,
            'code' => StudentAccessError::GATE_EXCLUDED,
            'message' => 'الطالب مستثنى من هذا المحتوى',
            'detail' => 'exclusion:unit:9',
            'path' => 'student/videos/12/stream',
            'ip_address' => '10.0.0.9',
            'user_agent' => 'Mozilla/5.0 Test',
        ]);

        $html = $this->actingAs($s['admin'], 'admin')
            ->get(route('students.access-denials'))
            ->assertOk()
            ->assertSee('سجل رفض الوصول', false)
            ->assertSee('معاينة', false)
            ->assertSee('denialPreviewModal', false)
            ->assertSee('مميزات الشاشة', false)
            ->assertSee('js-denial-preview', false)
            ->getContent();

        $this->assertDoesNotMatchRegularExpression('/<thead>[\s\S]*المسار[\s\S]*<\/thead>/u', $html);
        $this->assertStringContainsString('student/videos/12/stream', $html);
        $this->assertStringContainsString('data-payload', $html);
    }

    public function test_foreign_referer_is_rejected_and_empty_referer_is_accepted(): void
    {
        $s = $this->scenario();
        $resource = $this->placedVideo($s);
        $student = $this->verified($s['students']['A']);

        $this->actingAs($student, 'student')
            ->withHeaders(['Referer' => 'https://evil.example/steal'])
            ->getJson(route('student.video.stream', $resource).'?st=x')
            ->assertForbidden()
            ->assertJsonPath('code', StudentAccessError::REF_FOREIGN);

        $this->assertDenial($student, $resource, StudentAccessError::REF_FOREIGN);

        StudentAccessDenial::query()->delete();

        $this->flushHeaders();

        $this->actingAs($student, 'student')
            ->withHeaders(['Referer' => ''])
            ->getJson(route('student.video.stream', $resource).'?st=missing')
            ->assertForbidden()
            ->assertJsonPath('code', StudentAccessError::SES_CLOSED);
    }

    public function test_download_without_permission_gets_e_dl_01(): void
    {
        $s = $this->scenario();
        $resource = $this->placedVideo($s, [], ['allow_download' => false, 'type' => 'document', 'url' => 'resources/notes.pdf']);
        Storage::disk('protected_videos')->put($resource->url, 'pdf');
        $student = $this->verified($s['students']['A']);

        $this->actingAs($student, 'student')
            ->getJson(route('student.resources.download', $resource))
            ->assertForbidden()
            ->assertJsonPath('code', StudentAccessError::DL_FORBIDDEN);

        $this->assertDenial($student, $resource, StudentAccessError::DL_FORBIDDEN);
    }

    public function test_student_routes_send_referrer_policy_header(): void
    {
        $s = $this->scenario();
        $student = $this->verified($s['students']['A']);

        $this->actingAs($student, 'student')
            ->get(route('student.resources'))
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_paused_link_on_shared_resource_is_audience_not_hidden(): void
    {
        $s = $this->scenario();
        $resource = $this->placedVideo($s);
        ResourceGroupLink::create([
            'subject_resource_id' => $resource->id,
            'group_id' => $s['groupA']->id,
            'is_active' => false,
        ]);
        $student = $this->verified($s['students']['A']);

        $this->actingAs($student, 'student')
            ->getJson(route('student.resources.resolve', $resource))
            ->assertForbidden()
            ->assertJsonPath('code', StudentAccessError::GATE_AUDIENCE);
    }

    /**
     * @param  array<int, \App\Models\Group>  $groups
     * @param  array<string, mixed>  $attributes
     */
    private function placedVideo(array $s, array $groups = [], array $attributes = []): SubjectResource
    {
        $resource = $this->makeResource($s, $s['lesson1'], $groups, array_merge([
            'type' => 'video',
            'url' => 'resources/'.$this->fakerUuid().'.mp4',
            'processing_status' => 'ready',
            'is_shared' => $groups === [],
        ], $attributes));

        Storage::disk('protected_videos')->put($resource->url, 'bytes');

        return $resource;
    }

    private function fakerUuid(): string
    {
        return (string) Str::uuid();
    }

    private function verifiedStudent(): Student
    {
        return $this->verified(Student::factory()->create());
    }

    private function verified(Student $student): Student
    {
        $student->forceFill(['email_verified_at' => now(), 'status' => 1])->save();

        return $student->fresh();
    }

    private function assertDenial(Student $student, SubjectResource $resource, string $code): void
    {
        $this->assertDatabaseHas('student_access_denials', [
            'student_id' => $student->id,
            'subject_resource_id' => $resource->id,
            'code' => $code,
        ]);
    }
}
