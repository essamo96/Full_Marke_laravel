<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Registration;
use App\Models\PaymentMethod;
use App\Services\PaymentService;
use App\Services\StudentContentGate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class RegistrationsController extends Controller
{
    public function index(Request $request)
    {
        $student = Auth::guard('student')->user();

        $query = Registration::with(['subject.program', 'group'])
            ->where('student_id', $student->id)
            ->latest();

        if ($request->filled('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        $registrations = $query->paginate(10)->withQueryString();

        return view('student.registrations.index', compact('registrations'));
    }

    public function show(Registration $registration, StudentContentGate $gate)
    {
        $this->authorizeOwnership($registration);

        $registration->load(['subject.program', 'group', 'paymentItems.payment']);

        // Only what THIS student may open. This page used to list every active resource of
        // the subject (and print external links as raw <a href>), which showed excluded
        // students - and students of other groups - the videos they must not see.
        $resources = $registration->status === 'fully_paid'
            ? $gate->visibleResources((int) $registration->student_id, (int) $registration->subject_id)
                ->orderBy('subject_resources.title')
                ->get(['subject_resources.id', 'subject_resources.title', 'subject_resources.type'])
            : collect();

        $paymentMethods = PaymentMethod::active()->orderBy('sort_order')->get();

        return view('student.registrations.show', compact('registration', 'paymentMethods', 'resources'));
    }

    public function payRemaining(Request $request, Registration $registration, PaymentService $service)
    {
        $this->authorizeOwnership($registration);

        $data = $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'payment_method_id' => 'required|exists:payment_methods,id',
            'receipt' => 'required|file|mimes:png,jpg,jpeg,pdf|max:5120',
            'notes' => 'nullable|string|max:1000',
        ]);

        $receiptPath = $request->file('receipt')->store('receipts', 'local');

        try {
            $service->payRemaining(
                $registration,
                (float) $data['amount'],
                (int) $data['payment_method_id'],
                $receiptPath,
                $data['notes'] ?? null
            );
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        // Submitted from the portal-wide quick-pay modal: stay on the page the
        // student was on and let the modal show its own confirmation.
        if ($request->boolean('from_quick_pay')) {
            return back()->with('quick_pay_success', $registration->subject?->name ?? true);
        }

        return redirect()->route('student.registrations.show', $registration)->with('success', __('app.checkout_success'));
    }

    protected function authorizeOwnership(Registration $registration): void
    {
        $student = Auth::guard('student')->user();

        if ($registration->student_id !== $student->id) {
            abort(403);
        }
    }
}
