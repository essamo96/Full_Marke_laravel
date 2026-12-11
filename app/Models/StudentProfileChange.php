<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    protected $fillable = [
        'student_id',
        'old_values',
        'new_values',
        'changed_fields',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'changed_fields' => 'array',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public static function record(Student $student, array $before, array $after): ?self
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

        if ($changed === []) {
            return null;
        }

        return self::query()->create([
            'student_id' => $student->id,
            'old_values' => $old,
            'new_values' => $new,
            'changed_fields' => $changed,
        ]);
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
}
