<?php

namespace App\Support;

use App\Models\Student;
use App\Models\StudentProfileChange;
use Illuminate\Database\Eloquent\Builder;

class StudentIdentity
{
    public static function normalizePhone(?string $phone): string
    {
        return preg_replace('/\s+/u', '', trim((string) $phone)) ?? '';
    }

    public static function normalizeEmail(?string $email): string
    {
        return strtolower(trim((string) $email));
    }

    /**
     * True when a "name" is empty, punctuation, or Arabic diacritics only
     * (e.g. a lone fatha that renders as "-" in the admin list).
     */
    public static function isBlankName(?string $name): bool
    {
        $stripped = preg_replace(
            '/[\s\p{Cf}\p{Mn}\-_–—ـ.،,]+/u',
            '',
            (string) $name
        );

        return $stripped === null || $stripped === '';
    }

    /**
     * Full student names must have at least three whitespace-separated parts,
     * and every part must contain a letter so "-", diacritics-only, and
     * two-word names are rejected.
     */
    public static function isTripartiteName(?string $name): bool
    {
        $normalized = trim(preg_replace('/[\s\p{Z}]+/u', ' ', (string) $name) ?? '');
        if ($normalized === '') {
            return false;
        }

        $parts = explode(' ', $normalized);
        if (count($parts) < 3) {
            return false;
        }

        foreach ($parts as $part) {
            $letters = preg_replace('/[^\p{L}]/u', '', $part) ?? '';
            if ($letters === '') {
                return false;
            }
        }

        return true;
    }

    public static function tripartiteNameMessage(): string
    {
        return __('app.tripartite_full_name');
    }

    public static function displayName(Student $student): string
    {
        $preferred = app()->getLocale() === 'ar'
            ? [$student->full_name_ar, $student->full_name_en]
            : [$student->full_name_en, $student->full_name_ar];

        foreach ($preferred as $candidate) {
            if (! self::isBlankName($candidate)) {
                return trim((string) $candidate);
            }
        }

        return (string) ($student->email ?: '—');
    }

    public static function phoneTaken(string $phone, ?int $ignoreId = null): bool
    {
        $normalized = self::normalizePhone($phone);
        if ($normalized === '') {
            return false;
        }

        if (Student::query()
            ->when($ignoreId, fn (Builder $q) => $q->where('id', '!=', $ignoreId))
            ->whereRaw("REPLACE(COALESCE(phone, ''), ' ', '') = ?", [$normalized])
            ->exists()) {
            return true;
        }

        return StudentProfileChange::pendingUses('phone', $normalized, $ignoreId);
    }

    public static function emailTaken(string $email, ?int $ignoreId = null): bool
    {
        $normalized = self::normalizeEmail($email);
        if ($normalized === '' || ! filter_var($normalized, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        if (Student::query()
            ->when($ignoreId, fn (Builder $q) => $q->where('id', '!=', $ignoreId))
            ->whereRaw('LOWER(email) = ?', [$normalized])
            ->exists()) {
            return true;
        }

        return StudentProfileChange::pendingUses('email', $normalized, $ignoreId);
    }
}
