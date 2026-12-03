<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentAccessDenial extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'student_id',
        'subject_resource_id',
        'code',
        'message',
        'detail',
        'path',
        'ip_address',
        'user_agent',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function resource(): BelongsTo
    {
        return $this->belongsTo(SubjectResource::class, 'subject_resource_id');
    }
}
