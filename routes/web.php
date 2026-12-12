<?php

use App\Http\Controllers\GuestExamController;
use App\Http\Controllers\QrCodeController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SiteLocaleController;
use App\Models\Faq;
use App\Models\News;
use App\Models\Page;
use App\Models\PosPoint;
use App\Models\Program;
use App\Models\Slider;
use App\Models\Team;
use App\Models\Testimonial;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

// Language is switched server-side via session (no /ar or /en prefix in the
// URL) — see App\Http\Middleware\SetSiteLocale and SiteLocaleController.
Route::middleware(['site.locale', 'site.maintenance'])->group(function () {
    Route::get('/', function () {
        $sliders = Slider::active()->orderBy('sort')->get();
        $pages = Page::active()->with('translations')->get()->keyBy('slug');
        $teams = Team::where('status', 1)->with('translations')->orderBy('display_order')->get();
        $faqs = Faq::where('status', 1)->with('translations')->orderBy('id')->get();
        $testimonials = Testimonial::where('status', 1)->with('translations')->orderBy('display_order')->get();
        $latestNews = News::where('status', 1)->with('translations')->latest()->take(6)->get();
        $programs = Program::where('is_active', true)->orderBy('sort_order')->get();
        $posPoints = PosPoint::active()->orderBy('sort_order')->get();

        return view('site.home', compact('sliders', 'pages', 'teams', 'faqs', 'testimonials', 'latestNews', 'programs', 'posPoints'));
    })->name('site.home');

    Route::get('/lang/{locale}', [SiteLocaleController::class, 'switch'])->name('site.lang');
    Route::get('/news/{id}', [SiteController::class, 'newsDetails'])->name('site.news.show');
    Route::get('/qr/subject/{subject}', [QrCodeController::class, 'subject'])->name('qr.subject');
    Route::get('/qr/exam/{exam}', [QrCodeController::class, 'exam'])->name('qr.exam');
    // Hit automatically by the deploy workflow after every FTP sync, since
    // compiled Blade views in storage/framework/views are never touched by
    // the deploy (excluded so runtime-generated files aren't clobbered) and
    // would otherwise keep serving a stale/incompatible compiled template
    // until someone cleared it by hand. Requires DEPLOY_CACHE_TOKEN to be
    // set in .env — the route 404s if it isn't, so this can't be left open.
    Route::get('/deploy/clear-cache', function (Request $request) {
        $token = env('DEPLOY_CACHE_TOKEN');
        if (! $token || ! hash_equals($token, (string) $request->query('token'))) {
            abort(404);
        }
        Artisan::call('migrate', ['--force' => true]);
        $migrate = Artisan::output();
        Artisan::call('view:clear');
        Artisan::call('cache:clear');
        Artisan::call('config:clear');

        return response("Cache cleared.\n\n{$migrate}", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    });

    Route::middleware(['student.verified'])->group(function () {
        Route::get('/programs/{program:slug}', [SiteController::class, 'programDetails'])->name('programs.show');
        Route::get('/apply-now', [SiteController::class, 'applyNow'])->name('apply.create');
        Route::post('/apply-now', [SiteController::class, 'storeApplication'])->name('apply.store');
    });
    Route::post('/apply-now/verify', [SiteController::class, 'verifyApplication'])->name('apply.verify');

    Route::post('/contact/submit', [SiteController::class, 'storeContact'])->name('contact.store');

    // /login redirects to the admin panel login (no duplicate login page needed)
    Route::redirect('/login', '/admin/login', 301)->name('login');

    Route::get('lang/{locale}/datatables.json', function ($locale) {
        $path = base_path("lang/{$locale}/datatables.json");

        if (! file_exists($path)) {
            abort(404, 'Language file not found.');
        }

        return response()->file($path, [
            'Content-Type' => 'application/json',
        ]);
    })->name('datatables.lang');

    Route::prefix('exam/guest')->name('guest.exam.')->group(function () {
        Route::get('/{exam}', [GuestExamController::class, 'enter'])->name('enter');
        Route::get('/{exam}/preview', [GuestExamController::class, 'preview'])->name('preview');
        Route::get('/{exam}/blank-pdf', [GuestExamController::class, 'blankPdf'])->name('blank-pdf');
        Route::post('/{exam}/register', [GuestExamController::class, 'register'])->name('register');
        Route::get('/{exam}/take', [GuestExamController::class, 'take'])->name('take');
        Route::post('/{exam}/violation', [GuestExamController::class, 'recordViolation'])->name('violation');
        Route::post('/{exam}/submit', [GuestExamController::class, 'submit'])->name('submit');
        Route::get('/result/{submission}', [GuestExamController::class, 'result'])->name('result');
    });

    require __DIR__.'/student.php';
    require __DIR__.'/teacher.php';
    require __DIR__.'/guardian.php';
});

require __DIR__.'/telegram.php';

require __DIR__.'/admin.php';
