<?php

namespace App\Http\Controllers\Admin;

use App\Models\TelegramAccount;
use App\Models\TelegramSessionLog;
use App\Services\Telegram\TelegramSessionRiskService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class TelegramSecurityController extends AdminController
{
    public function index(Request $request)
    {
        $query = TelegramAccount::query()
            ->with('student:id,full_name_ar,full_name_en,email,telegram_user_id')
            ->whereNotNull('telegram_user_id')
            ->where(function ($q) {
                $q->whereIn('security_level', [
                    TelegramSessionRiskService::LEVEL_MEDIUM,
                    TelegramSessionRiskService::LEVEL_HIGH,
                ])->orWhere(function ($inner) {
                    $inner->whereNotNull('security_flagged_at')->whereNull('security_reviewed_at');
                });
            })
            ->orderByDesc('security_score')
            ->orderByDesc('security_flagged_at');

        if ($request->filled('level')) {
            $query->where('security_level', $request->string('level'));
        }

        $accounts = $query->paginate(30)->withQueryString();

        return view('admin.students.telegram_security', self::$data + [
            'active_menu' => 'students_telegram_security',
            'accounts' => $accounts,
        ]);
    }

    public function show(string $id)
    {
        try {
            $studentId = Crypt::decrypt($id);
        } catch (\Throwable) {
            return redirect()->route('students.telegram-security')->with('danger', __('app.not_found'));
        }

        $account = TelegramAccount::query()
            ->with('student:id,full_name_ar,full_name_en,email,phone,telegram_user_id')
            ->where('student_id', $studentId)
            ->first();

        if (! $account) {
            return redirect()->route('students.telegram-security')->with('danger', __('app.not_found'));
        }

        $logs = TelegramSessionLog::query()
            ->where('telegram_user_id', $account->telegram_user_id)
            ->latest('id')
            ->limit(80)
            ->get();

        return view('admin.students.telegram_security_show', self::$data + [
            'active_menu' => 'students_telegram_security',
            'account' => $account,
            'logs' => $logs,
        ]);
    }

    public function markReviewed(Request $request, TelegramSessionRiskService $risk)
    {
        $account = $this->accountFromRequest($request);
        if (! $account) {
            return response()->json(['success' => false, 'message' => __('app.not_found')], 404);
        }

        $risk->markReviewed($account, auth('admin')->id());

        return response()->json([
            'success' => true,
            'message' => 'تم تأكيد المراجعة.',
            'data' => ['level' => $account->fresh()->security_level],
            'error_code' => null,
        ]);
    }

    public function resetRisk(Request $request, TelegramSessionRiskService $risk)
    {
        $account = $this->accountFromRequest($request);
        if (! $account) {
            return response()->json(['success' => false, 'message' => __('app.not_found')], 404);
        }

        $risk->resetRisk($account, auth('admin')->id());

        return response()->json([
            'success' => true,
            'message' => 'تم تصفير مؤشر الاشتباه.',
            'data' => ['level' => 'low'],
            'error_code' => null,
        ]);
    }

    private function accountFromRequest(Request $request): ?TelegramAccount
    {
        $id = $request->input('id');
        if (! is_numeric($id)) {
            try {
                $id = Crypt::decrypt($id);
            } catch (\Throwable) {
                return null;
            }
        }

        return TelegramAccount::query()->where('student_id', $id)->first();
    }
}
