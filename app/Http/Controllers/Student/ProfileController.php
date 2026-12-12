<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Http\Requests\Student\UpdateProfileRequest;
use App\Models\Admin;
use App\Models\StudentProfileChange;
use App\Notifications\StudentProfileUpdatedNotification;
use App\Support\StudentIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

class ProfileController extends Controller
{
    public function edit()
    {
        $student = Auth::guard('student')->user();
        $student->load('passkeys');
        $pending = StudentProfileChange::query()
            ->where('student_id', $student->id)
            ->pending()
            ->latest('id')
            ->first();

        return view('student.profile.edit', ['student' => $student, 'pending' => $pending]);
    }

    public function checkUnique(Request $request): JsonResponse
    {
        $student = Auth::guard('student')->user();
        $phone = StudentIdentity::normalizePhone($request->input('phone'));
        $email = StudentIdentity::normalizeEmail($request->input('email'));

        $phoneAvailable = $phone === '' || ! StudentIdentity::phoneTaken($phone, (int) $student->id);
        $emailAvailable = $email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)
            || ! StudentIdentity::emailTaken($email, (int) $student->id);

        return response()->json([
            'phone' => [
                'available' => $phoneAvailable,
                'message' => $phoneAvailable ? null : 'رقم الجوال مستخدم لحساب آخر.',
            ],
            'email' => [
                'available' => $emailAvailable,
                'message' => $emailAvailable ? null : 'البريد الإلكتروني مستخدم لحساب آخر.',
            ],
        ]);
    }

    public function update(UpdateProfileRequest $request)
    {
        $student = Auth::guard('student')->user();
        $data = $request->safe()->only([
            'full_name_en',
            'full_name_ar',
            'email',
            'phone',
            'address',
        ]);

        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image')->store('students', 'public');
        }

        $proposed = array_merge($student->only(StudentProfileChange::TRACKED), $data);

        try {
            $change = StudentProfileChange::submit($student, $proposed);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['full_name_ar' => $e->getMessage()])->withInput();
        }

        if ($change) {
            try {
                $admins = Admin::permission('admin.students_profile_updates.view')->get();
                if ($admins->isNotEmpty()) {
                    Notification::send($admins, new StudentProfileUpdatedNotification($change));
                }
            } catch (\Throwable $e) {
                logger()->error('Profile update notify failed: '.$e->getMessage());
            }

            return back()->with('success', __('app.profile_update_submitted'));
        }

        return back()->with('success', __('app.update_success'));
    }

    public function updatePassword(Request $request)
    {
        $student = Auth::guard('student')->user();

        $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        if (! Hash::check($request->current_password, $student->password)) {
            return back()->withErrors(['current_password' => __('app.invalid_current_password')]);
        }

        $student->update(['password' => Hash::make($request->password)]);

        return back()->with('success', __('app.update_success'));
    }
}
