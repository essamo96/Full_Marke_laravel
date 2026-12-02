<?php

namespace App\Providers;

use App\Http\Responses\StudentPasskeyLoginResponse;
use App\Models\Student;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // One journal per request: batched actions (e.g. "fix everything") share its state so
        // twenty small changes end up as a single undoable entry.
        $this->app->singleton(\App\Services\ResourceLibrary\LibraryJournal::class);
        $this->app->singleton(PasskeyLoginResponse::class, StudentPasskeyLoginResponse::class);
        Passkeys::useUserModel(Student::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Exam autosave: limited per student, never per IP - a whole classroom often shares
        // one public IP, and a per-IP limit would throttle (and so delay saving) their answers.
        RateLimiter::for('exam-draft', fn (Request $request) => Limit::perMinute(120)
            ->by('exam-draft:'.(auth('student')->id() ?: $request->ip())));

        Passkeys::authorizeLoginUsing(function (Request $request, PasskeyUser $user, Passkey $passkey): bool {
            if (! $user instanceof Student) {
                return false;
            }
            if (! $user->status) {
                throw ValidationException::withMessages([
                    'credential' => ['هذا الحساب موقوف. تواصل مع الإدارة.'],
                ]);
            }
            if (! $user->isEmailVerified()) {
                throw ValidationException::withMessages([
                    'credential' => ['يرجى تفعيل البريد الإلكتروني أولاً.'],
                ]);
            }

            return true;
        });

        \Illuminate\Support\Facades\View::composer(['layouts.partials.admin-header', 'layouts.partials.admin-sidebar'], function ($view) {
            $view->with('pending_applications', \App\Models\Application::where('status', 'new')->latest()->take(5)->get());
            $view->with('pending_applications_count', \App\Models\Application::where('status', 'new')->count());
        });
    }
}
