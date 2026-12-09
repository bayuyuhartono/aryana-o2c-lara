<?php

namespace App\Domains\Invoice\Print;

use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Invoice\Models\InvoiceItem;
use App\Domains\Shared\Print\CompanyProfile;
use App\Domains\Shared\Support\Terbilang;
use Carbon\CarbonInterface;

/**
 * The single source for what a printed invoice says, used by both the dot matrix page and the A4
 * PDF. Amounts are the raw whole-rupiah values of the invoice columns; the views only format them.
 */
class BuildInvoicePrintData
{
    /**
     * @return array{
     *     company: array<string, mixed>, title: string, number: string, date: CarbonInterface, due_date: CarbonInterface|null,
     *     voided: array{at: CarbonInterface|null, reason: string|null}|null,
     *     purchase_order_number: string|null, customer_po_number: string|null, delivery_note_numbers: list<string>,
     *     customer: array{name: string, npwp: string|null, address: string},
     *     items: list<array{no: int, name: string, quantity: int, unit_price: int, line_total: int}>,
     *     totals: array{subtotal: int, discount: int, dpp: int, vat_rate: string|null, vat: int, total: int, income_tax23_rate: string|null, income_tax23: int, amount_due: int},
     *     in_words: string, bank_accounts: list<string>, notes: string|null, back_url: string
     * }
     */
    public function handle(Invoice $invoice): array
    {
        $invoice->loadMissing(['items', 'deliveryNotes', 'purchaseOrder', 'customer']);
        $customer = $invoice->customer_snapshot ?? $invoice->customer->only(['company_name', 'npwp']);
        $company = CompanyProfile::toArray();

        return [
            'company' => $company,
            'title' => __('INVOICE'),
            'number' => (string) $invoice->number,
            'date' => $invoice->document_date,
            'due_date' => $invoice->due_date,
            'voided' => $invoice->status === InvoiceDocumentStatus::Voided
                ? ['at' => $invoice->voided_at, 'reason' => $invoice->void_reason]
                : null,
            'purchase_order_number' => $invoice->purchaseOrder->display_number,
            'customer_po_number' => $invoice->purchaseOrder->customer_po_number,
            'delivery_note_numbers' => $invoice->deliveryNotes->pluck('number')->all(),
            'customer' => [
                'name' => (string) $customer['company_name'],
                'npwp' => $customer['npwp'] ?? null,
                'address' => $invoice->billing_address,
            ],
            'items' => $invoice->items->values()->map(fn (InvoiceItem $item, int $index): array => [
                'no' => $index + 1,
                'name' => $item->product_code.' · '.$item->product_name,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'line_total' => $item->line_total,
            ])->all(),
            'totals' => [
                'subtotal' => $invoice->subtotal,
                'discount' => $invoice->discount_amount,
                'dpp' => $invoice->dpp,
                'vat_rate' => $invoice->vat_rate,
                'vat' => $invoice->vat_amount,
                'total' => $invoice->grand_total,
                'income_tax23_rate' => $invoice->income_tax23_rate,
                'income_tax23' => $invoice->income_tax23_amount,
                'amount_due' => $invoice->amount_due,
            ],
            'in_words' => Terbilang::rupiah($invoice->amount_due),
            'bank_accounts' => $company['bank_accounts'],
            'notes' => $invoice->notes,
            'back_url' => route('invoices.show', $invoice),
        ];
    }
}
