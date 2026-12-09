<?php

namespace App\Domains\Payment\Http\Controllers;

use App\Domains\Customer\Models\Customer;
use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Actions\CalculatePaymentTotals;
use App\Domains\Payment\Actions\DeletePendingPayment;
use App\Domains\Payment\Actions\RecordPayment;
use App\Domains\Payment\Actions\RejectPayment;
use App\Domains\Payment\Actions\UpdatePendingPayment;
use App\Domains\Payment\Actions\VerifyPayment;
use App\Domains\Payment\Actions\VoidPayment;
use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Http\Requests\StorePaymentRequest;
use App\Domains\Payment\Http\Requests\UpdatePaymentRequest;
use App\Domains\Payment\Models\Payment;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Domains\Shared\Support\AuditLog;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

class PaymentController extends Controller
{
    public function __construct(private CalculatePaymentTotals $totals) {}

    public function index(Request $request): View
    {
        $text = fn (string $key): string => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $date = fn (string $key): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $text($key)) === 1 ? $text($key) : '';
        $digits = fn (string $key): string => ctype_digit($text($key)) ? $text($key) : '';
        $filters = [
            'receipt_number' => $text('receipt_number'),
            'invoice_number' => $text('invoice_number'),
            'invoice_id' => $digits('invoice_id'),
            'status' => PaymentStatus::tryFrom($text('status'))?->value ?? '',
            'method' => PaymentMethod::tryFrom($text('method'))?->value ?? '',
            'customer_id' => $digits('customer_id'),
            'date_from' => $date('date_from'),
            'date_to' => $date('date_to'),
        ];

        $payments = Payment::query()
            ->with(['invoice', 'customer'])
            ->when($filters['receipt_number'] !== '', fn (Builder $query) => $query->whereLike('receipt_number', "%{$filters['receipt_number']}%"))
            ->when($filters['invoice_number'] !== '', fn (Builder $query) => $query->whereHas('invoice', fn (Builder $invoice) => $invoice->whereLike('number', "%{$filters['invoice_number']}%")))
            ->when($filters['invoice_id'] !== '', fn (Builder $query) => $query->where('invoice_id', $filters['invoice_id']))
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['method'] !== '', fn (Builder $query) => $query->where('method', $filters['method']))
            ->when($filters['customer_id'] !== '', fn (Builder $query) => $query->where('customer_id', $filters['customer_id']))
            ->when($filters['date_from'] !== '', fn (Builder $query) => $query->whereDate('payment_date', '>=', $filters['date_from']))
            ->when($filters['date_to'] !== '', fn (Builder $query) => $query->whereDate('payment_date', '<=', $filters['date_to']))
            ->latest('payment_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('payment.index', [
            'payments' => $payments,
            'filters' => $filters,
            'statuses' => PaymentStatus::cases(),
            'methods' => PaymentMethod::cases(),
            'customers' => Customer::query()->orderBy('company_name')->get(['id', 'company_name']),
            'awaitingCount' => Payment::query()->where('status', PaymentStatus::Pending)->count(),
        ]);
    }

    public function create(Invoice $invoice): View|RedirectResponse
    {
        if (! in_array($invoice->status, [InvoiceDocumentStatus::Issued, InvoiceDocumentStatus::PartiallyPaid], true)) {
            return redirect()->route('invoices.show', $invoice)
                ->with('error', __('Payments can only be recorded for an issued or partially paid invoice.'));
        }

        return view('payment.create', $this->formData(new Payment(['payment_date' => today()]), $invoice));
    }

    public function store(StorePaymentRequest $request, Invoice $invoice, RecordPayment $recordPayment): RedirectResponse
    {
        $payment = $recordPayment->handle($invoice, $request->paymentData(), $request->user());

        return redirect()->route('payments.show', $payment)->with('success', __('The payment has been recorded and awaits verification.'));
    }

    public function show(Payment $payment): View
    {
        $payment->load(['invoice.purchaseOrder', 'customer', 'createdBy', 'verifiedBy', 'rejectedBy']);

        return view('payment.show', [
            'payment' => $payment,
            'activities' => Activity::query()->inLog(AuditLog::NAME)->forSubject($payment)->with('causer')->oldest('id')->get(),
        ]);
    }

    public function edit(Payment $payment): View|RedirectResponse
    {
        if ($payment->status !== PaymentStatus::Pending) {
            return redirect()->route('payments.show', $payment)
                ->with('error', InvalidStatusTransition::notEditable($payment->status)->getMessage());
        }

        if (! $payment->invoiceAcceptsPayments()) {
            return redirect()->route('payments.show', $payment)
                ->with('error', __('Payments can only be recorded for an issued or partially paid invoice.'));
        }

        return view('payment.edit', $this->formData($payment, $payment->invoice));
    }

    public function update(UpdatePaymentRequest $request, Payment $payment, UpdatePendingPayment $updatePayment): RedirectResponse
    {
        try {
            $updatePayment->handle($payment, $request->paymentData());
        } catch (InvalidStatusTransition $exception) {
            return redirect()->route('payments.show', $payment)->with('error', $exception->getMessage());
        }

        return redirect()->route('payments.show', $payment)->with('success', __('The payment has been saved.'));
    }

    public function destroy(Payment $payment, DeletePendingPayment $deletePayment): RedirectResponse
    {
        try {
            $deletePayment->handle($payment);
        } catch (InvalidStatusTransition $exception) {
            return redirect()->route('payments.show', $payment)->with('error', $exception->getMessage());
        }

        return redirect()->route('payments.index')->with('success', __('The pending payment has been deleted.'));
    }

    public function verify(Request $request, Payment $payment, VerifyPayment $verifyPayment): RedirectResponse
    {
        try {
            $verified = $verifyPayment->handle($payment, $request->user());
        } catch (InvalidStatusTransition $exception) {
            return redirect()->route('payments.show', $payment)->with('error', $exception->getMessage());
        }

        return redirect()->route('payments.show', $payment)->with('success', __('Payment verified with receipt :number.', ['number' => $verified->receipt_number]));
    }

    public function reject(Request $request, Payment $payment, RejectPayment $rejectPayment): RedirectResponse
    {
        $validated = $request->validate(
            ['rejection_reason' => ['required', 'string', 'max:2000']],
            attributes: ['rejection_reason' => __('rejection reason')],
        );

        try {
            $rejectPayment->handle($payment, $request->user(), $validated['rejection_reason']);
        } catch (InvalidStatusTransition $exception) {
            return redirect()->route('payments.show', $payment)->with('error', $exception->getMessage());
        }

        return redirect()->route('payments.show', $payment)->with('success', __('The payment has been rejected.'));
    }

    public function void(Request $request, Payment $payment, VoidPayment $voidPayment): RedirectResponse
    {
        $validated = $request->validate(
            ['void_reason' => ['required', 'string', 'max:2000']],
            attributes: ['void_reason' => __('void reason')],
        );

        try {
            $voidPayment->handle($payment, $request->user(), $validated['void_reason']);
        } catch (InvalidStatusTransition $exception) {
            return redirect()->route('payments.show', $payment)->with('error', $exception->getMessage());
        }

        return redirect()->route('payments.show', $payment)->with('success', __('The payment has been voided.'));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(Payment $payment, Invoice $invoice): array
    {
        return [
            'payment' => $payment,
            'invoice' => $invoice,
            'methods' => PaymentMethod::cases(),
            'recordable' => $this->totals->recordable($invoice, $payment->exists ? $payment->getKey() : null),
        ];
    }
}
