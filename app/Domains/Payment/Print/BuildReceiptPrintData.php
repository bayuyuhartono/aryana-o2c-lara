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
     *     installment_number: int, is_settlement: bool,
     *     method: string, reference: string|null, back_url: string
     * }
     */
    public function handle(Payment $payment): array
    {
        $payment->loadMissing(['invoice.purchaseOrder', 'customer']);
        $invoice = $payment->invoice;
        $customer = $invoice->customer_snapshot ?? $payment->customer->only(['company_name']);

        // Earlier receipts of the same invoice (verified, or since voided) decide "installment n" and
        // whether this payment settled the invoice.
        $earlier = Payment::query()
            ->where('invoice_id', $invoice->id)
            ->whereNotNull('receipt_number')
            ->where('id', '<', $payment->id);
        $paidBefore = (int) (clone $earlier)->where('status', PaymentStatus::Verified)->sum('amount');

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
            'installment_number' => (clone $earlier)->count() + 1,
            'is_settlement' => $paidBefore + $payment->amount >= $invoice->amount_due,
            'method' => $payment->method->label(),
            'reference' => $payment->reference,
            'back_url' => route('payments.show', $payment),
        ];
    }
}
