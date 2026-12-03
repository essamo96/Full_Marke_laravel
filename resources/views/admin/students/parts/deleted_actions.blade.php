@php($name = $student->full_name_ar ?: $student->full_name_en)
<div class="d-flex flex-wrap justify-content-start gap-2">
    <button type="button" class="btn btn-sm btn-light-success restore-student-btn"
            data-id="{{ Crypt::encrypt($student->id) }}" data-name="{{ $name }}">
        <i class="bi bi-arrow-counterclockwise fs-5"></i> استرجاع
    </button>
    <button type="button" class="btn btn-sm btn-light-danger force-delete-student-btn"
            data-id="{{ Crypt::encrypt($student->id) }}" data-name="{{ $name }}"
            data-registrations="{{ $student->registrations_count }}" data-payments="{{ $student->payments_count }}">
        <i class="bi bi-trash3-fill fs-5"></i> حذف نهائي
    </button>
</div>
