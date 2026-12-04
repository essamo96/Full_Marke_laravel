@extends('layouts.student')

@section('title', 'تأكيد بدء الاختبار')

@section('content')
<div class="container py-10" style="max-width: 32rem;">
    <div class="card shadow-sm">
        <div class="card-body p-6">
            <h1 class="fs-3 fw-bold mb-3">تأكيد إضافي قبل الاختبار</h1>
            <p class="text-muted">ظهر نشاط غير معتاد على حساب تيليجرام المرتبط. أدخل رمز التحقق المرسل إلى البوت. هذا لا يمنع دراستك المعتادة، ويُطلب فقط للإجراءات الحساسة.</p>
            <form method="post" action="{{ route('student.exams.telegram-challenge.verify', $exam) }}">
                @csrf
                <label class="form-label" for="code">رمز التحقق</label>
                <input id="code" name="code" class="form-control mb-4" inputmode="numeric" autocomplete="one-time-code" required>
                @error('code')
                    <div class="text-danger fs-7 mb-3">{{ $message }}</div>
                @enderror
                <button class="btn btn-primary" type="submit">متابعة الاختبار</button>
            </form>
        </div>
    </div>
</div>
@endsection
