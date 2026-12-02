<?php

use App\Http\Controllers\Admin\Auth\LoginController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\LocaleController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;

Route::prefix('admin')->name('admin.')->middleware('admin.locale')->group(function () {
    Route::get('/', function () {
        if (Auth::guard('admin')->check()) {
            return redirect()->route('admin.dashboard');
        }
        return redirect()->route('admin.login');
    })->name('home');

    Route::get('login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('login', [LoginController::class, 'login'])->name('login.submit');
    Route::post('logout', [LoginController::class, 'logout'])->name('logout');
    Route::get('lang/{locale}', [LocaleController::class, 'switch'])->name('lang');

    Route::middleware('auth:admin')->group(function () {
        Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
        Route::get('qr-code', [\App\Http\Controllers\QrCodeController::class, 'admin'])->name('qr.admin');
    });
    
    Route::get('/clear-cache', [\App\Http\Controllers\Admin\AdminController::class, 'clearCache'])->name('clear-cache');
});

// Admin management modules (Settings, Users, Permissions, Sidebar) — route names are
// bare `{module}.{action}` per docs/PATTERN_DESIGN.md #4, not prefixed with `admin.`.
Route::prefix('admin')->middleware(['auth:admin', 'admin.locale'])->group(function () {
    // شاشة اعدادات الموقع
    require __DIR__.'/users.php';
    require __DIR__.'/socials.php';
    require __DIR__.'/sliders.php';
    require __DIR__.'/settings.php';
    require __DIR__.'/site-settings.php';
    require __DIR__.'/permissions.php';
    require __DIR__.'/permissions_group.php';
    require __DIR__.'/role.php';

    // Academy management modules (see academy_system_analysis.md)
    require __DIR__.'/news_categories.php';
    require __DIR__.'/news_articles.php';
    require __DIR__.'/static_pages.php';
    require __DIR__.'/paper_editions.php';
    require __DIR__.'/contact_messages.php';
    require __DIR__.'/partners.php';

    require __DIR__.'/pages.php';
    require __DIR__.'/faqs.php';
    require __DIR__.'/announcements.php';
    require __DIR__.'/teams.php';
    require __DIR__.'/news.php';
    require __DIR__.'/testimonials.php';
    require __DIR__.'/pos-points.php';
    require __DIR__.'/contacts.php';
    require __DIR__.'/regions.php';
    require __DIR__.'/branches.php';
    require __DIR__.'/programs.php';
    require __DIR__.'/subjects.php';
    require __DIR__.'/groups.php';
    require __DIR__.'/scheduling.php';
    require __DIR__.'/teachers.php';
    require __DIR__.'/students.php';
    require __DIR__.'/payment-methods.php';
    require __DIR__.'/registrations.php';
    require __DIR__.'/approvals.php';
    require __DIR__.'/pending_requests.php';
    require __DIR__.'/payments.php';
    require __DIR__.'/financial-reports.php';
    require __DIR__.'/file-manager.php';
    require __DIR__.'/enrolments.php';
    require __DIR__.'/exams.php';
    Route::get('/exams-results', [\App\Http\Controllers\Admin\ExamController::class, 'allResults'])->name('exams_results.view');
    Route::get('/students-results', [\App\Http\Controllers\Admin\ExamController::class, 'allResults'])->name('students_results.view');
    // Student Inquiries Main Screen
    Route::get('/student-inquiry', [\App\Http\Controllers\Admin\StudentInquiryController::class, 'index'])->name('student_inquiry.view');
    Route::get('/student-inquiry/search', [\App\Http\Controllers\Admin\StudentInquiryController::class, 'search'])->name('student_inquiry.search');
    Route::get('/student-inquiry/details/{id}', [\App\Http\Controllers\Admin\StudentInquiryController::class, 'details'])->name('student_inquiry.details');

    // Subject Content (Educational Content) Screen
    Route::get('/subject-content', [\App\Http\Controllers\Admin\SubjectContentController::class, 'index'])->name('subject_content.view');
    Route::get('/subject-content/{id}', [\App\Http\Controllers\Admin\SubjectContentController::class, 'manage'])->name('subject_content.manage');

    // Resource library JSON API (shared with the teacher side, see routes/library-api.php)
    Route::prefix('library')->name('library.')
        // anyone with a library permission reads; only "subject_content.edit" may change (EnsureLibraryEditAccess)
        ->middleware(['permission:admin.resource-library.view|admin.subject_content.view|admin.subject_content.edit', \App\Http\Middleware\EnsureLibraryEditAccess::class])
        ->group(function () {
            (require __DIR__.'/library-api.php')(\App\Http\Controllers\Admin\LibraryApiController::class);
        });

    // Resource Library
    Route::get('/resource-library', [\App\Http\Controllers\Admin\ResourceLibraryController::class, 'index'])->name('resource-library.view');
    Route::get('resource-archive', [\App\Http\Controllers\Admin\ResourceArchiveController::class, 'index'])->name('resource-archive.view');
    Route::post('resource-archive/{id}/restore', [\App\Http\Controllers\Admin\ResourceArchiveController::class, 'restore'])->name('resource-archive.restore');
    Route::delete('resource-archive/{id}/force-delete', [\App\Http\Controllers\Admin\ResourceArchiveController::class, 'forceDelete'])->name('resource-archive.force-delete');
});
