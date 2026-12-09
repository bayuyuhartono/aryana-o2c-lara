<?php

namespace App\Domains\Payment\Print;

use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Payment\Models\Payment;
use App\Domains\Shared\Print\CompanyProfile;
use App\Domains\Shared\Support\Terbilang;
use Carbon\CarbonInterface;

/**
 * The single source for what a printed receipt (kwitansi) says, used by both print modes.
 */
class BuildReceiptPrintData
{
    /**
     * @return array{
     *     company: array<string, mixed>, title: string, number: string, date: CarbonInterface,
     *     voided: array{at: CarbonInterface|null, reason: string|null}|null,
     *     received_from: string, amount: int, in_words: string,
     *     invoice_number: string|null, purchase_order_number: string|null,
     *     installment_number: int (position in verification order), is_settlement: bool,
     *     method: string, reference: string|null, back_url: string
     * }
     */
    public function handle(Payment $payment): array
    {
        $payment->loadMissing(['invoice.purchaseOrder', 'customer']);
        $invoice = $payment->invoice;
        $customer = $invoice->customer_snapshot ?? $payment->customer->only(['company_name']);

        // Position and settlement follow the order of VERIFICATION (verified_at, then id when equal), and
        // only payments that are still verified count. A voided receipt keeps the position it had when it
        // was verified, so its own amount is added to the verified payments that came before it.
        $before = Payment::query()
            ->where('invoice_id', $invoice->id)
            ->where('status', PaymentStatus::Verified)
            ->where(fn ($query) => $query
                ->where('verified_at', '<', $payment->verified_at)
                ->orWhere(fn ($same) => $same->where('verified_at', $payment->verified_at)->where('id', '<', $payment->id)));

        return [
            'company' => CompanyProfile::toArray(),
            'title' => __('RECEIPT'),
            'number' => (string) $payment->receipt_number,
            'date' => $payment->payment_date,
            'voided' => $payment->status === PaymentStatus::Voided
                ? ['at' => $payment->voided_at, 'reason' => $payment->void_reason]
                : null,
            'received_from' => (string) $customer['company_name'],
            'amount' => $payment->amount,
            'in_words' => Terbilang::rupiah($payment->amount),
            'invoice_number' => $invoice->number,
            'purchase_order_number' => $invoice->purchaseOrder->display_number,
            'installment_number' => (clone $before)->count() + 1,
            'is_settlement' => (int) (clone $before)->sum('amount') + $payment->amount >= $invoice->amount_due,
            'method' => $payment->method->label(),
            'reference' => $payment->reference,
            'back_url' => route('payments.show', $payment),
        ];
    }
}
