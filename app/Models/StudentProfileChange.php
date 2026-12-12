<?php

namespace App\Models;

use App\Support\StudentIdentity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class StudentProfileChange extends Model
{
    public const TRACKED = [
        'full_name_ar',
        'full_name_en',
        'email',
        'phone',
        'address',
        'image',
    ];

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'student_id',
        'old_values',
        'new_values',
        'changed_fields',
        'status',
        'rejection_reason',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'changed_fields' => 'array',
        'reviewed_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reviewed_by');
    }

    public static function hasReviewColumns(): bool
    {
        static $ready = null;

        if ($ready !== null) {
            return $ready;
        }

        try {
            $ready = Schema::hasColumn((new static)->getTable(), 'status');
        } catch (\Throwable) {
            $ready = false;
        }

        return $ready;
    }

    public function scopePending(Builder $query): Builder
    {
        if (! self::hasReviewColumns()) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('status', self::STATUS_PENDING);
    }

    public function isPending(): bool
    {
        return self::hasReviewColumns() && $this->status === self::STATUS_PENDING;
    }

    public static function pendingCount(): int
    {
        if (! self::hasReviewColumns()) {
            return 0;
        }

        return self::query()->pending()->count();
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public static function record(Student $student, array $before, array $after): ?self
    {
        return self::submit($student, $after, $before);
    }

    /**
     * Store a pending request without changing the live student row.
     *
     * @param  array<string, mixed>  $proposed
     * @param  array<string, mixed>|null  $before
     */
    public static function submit(Student $student, array $proposed, ?array $before = null): ?self
    {
        $before ??= $student->only(self::TRACKED);
        [$changed, $old, $new] = self::diff($before, $proposed);
        if ($changed === []) {
            return null;
        }

        if (! self::hasReviewColumns()) {
            throw new RuntimeException('تعذر حفظ طلب التحديث. نفّذ php artisan migrate على السيرفر.');
        }

        $pending = self::query()
            ->where('student_id', $student->id)
            ->pending()
            ->latest('id')
            ->first();

        if ($pending) {
            $pending->discardUnusedImage($new['image'] ?? null);
            $pending->forceFill([
                'old_values' => $old,
                'new_values' => $new,
                'changed_fields' => $changed,
                'status' => self::STATUS_PENDING,
                'rejection_reason' => null,
                'reviewed_by' => null,
                'reviewed_at' => null,
            ])->save();

            return $pending->fresh();
        }

        return self::query()->create([
            'student_id' => $student->id,
            'old_values' => $old,
            'new_values' => $new,
            'changed_fields' => $changed,
            'status' => self::STATUS_PENDING,
        ]);
    }

    public function approve(Admin $admin): void
    {
        if (! $this->isPending()) {
            throw new RuntimeException('هذا الطلب تمت مراجعته مسبقاً.');
        }

        $student = $this->student;
        if (! $student) {
            throw new RuntimeException('الطالب غير موجود.');
        }

        $payload = [];
        foreach (self::TRACKED as $field) {
            if (! array_key_exists($field, $this->new_values ?? [])) {
                continue;
            }
            $payload[$field] = $this->new_values[$field];
        }

        if (isset($payload['email']) && StudentIdentity::emailTaken((string) $payload['email'], (int) $student->id)) {
            throw new RuntimeException('البريد الإلكتروني أصبح مستخدماً لحساب آخر.');
        }
        if (isset($payload['phone']) && StudentIdentity::phoneTaken((string) $payload['phone'], (int) $student->id)) {
            throw new RuntimeException('رقم الجوال أصبح مستخدماً لحساب آخر.');
        }

        DB::transaction(function () use ($admin, $student, $payload) {
            if ($payload !== []) {
                $student->update($payload);
            }

            $this->forceFill([
                'status' => self::STATUS_APPROVED,
                'rejection_reason' => null,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ])->save();
        });
    }

    public function reject(Admin $admin, string $reason): void
    {
        if (! $this->isPending()) {
            throw new RuntimeException('هذا الطلب تمت مراجعته مسبقاً.');
        }

        $reason = trim($reason);
        if ($reason === '') {
            throw new RuntimeException('سبب الرفض مطلوب.');
        }

        $this->discardUnusedImage($this->student?->image);

        $this->forceFill([
            'status' => self::STATUS_REJECTED,
            'rejection_reason' => $reason,
            'reviewed_by' => $admin->id,
            'reviewed_at' => now(),
        ])->save();
    }

    public static function pendingUses(string $field, string $value, ?int $exceptStudentId = null): bool
    {
        if ($value === '' || ! in_array($field, ['email', 'phone'], true) || ! self::hasReviewColumns()) {
            return false;
        }

        return self::query()
            ->pending()
            ->when($exceptStudentId, fn (Builder $q) => $q->where('student_id', '!=', $exceptStudentId))
            ->where('new_values->'.$field, $value)
            ->exists();
    }

    public static function fieldLabel(string $field): string
    {
        return match ($field) {
            'full_name_ar' => 'الاسم بالعربية',
            'full_name_en' => 'الاسم بالإنجليزية',
            'email' => 'البريد الإلكتروني',
            'phone' => 'رقم الجوال',
            'address' => 'العنوان',
            'image' => 'الصورة',
            default => $field,
        };
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{0: list<string>, 1: array<string, string>, 2: array<string, string>}
     */
    private static function diff(array $before, array $after): array
    {
        $changed = [];
        $old = [];
        $new = [];

        foreach (self::TRACKED as $field) {
            $from = (string) ($before[$field] ?? '');
            $to = (string) ($after[$field] ?? '');
            if ($from === $to) {
                continue;
            }
            $changed[] = $field;
            $old[$field] = $from;
            $new[$field] = $to;
        }

        return [$changed, $old, $new];
    }

    private function discardUnusedImage(?string $keepPath): void
    {
        $pendingImage = (string) ($this->new_values['image'] ?? '');
        if ($pendingImage === '' || $pendingImage === (string) $keepPath) {
            return;
        }

        $liveImage = (string) ($this->student?->image ?? '');
        if ($pendingImage === $liveImage) {
            return;
        }

        Storage::disk('public')->delete($pendingImage);
    }
}
