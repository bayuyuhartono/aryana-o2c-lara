<?php

namespace App\Domains\Invoice\Http\Controllers;

use App\Domains\Customer\Models\Customer;
use App\Domains\Delivery\Enums\DeliveryNoteStatus;
use App\Domains\Delivery\Enums\InvoiceStatus as DeliveryInvoiceStatus;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Invoice\Actions\BuildInvoiceLines;
use App\Domains\Invoice\Actions\CreateInvoiceDraft;
use App\Domains\Invoice\Actions\DeleteInvoiceDraft;
use App\Domains\Invoice\Actions\IssueInvoice;
use App\Domains\Invoice\Actions\UpdateInvoiceDraft;
use App\Domains\Invoice\Actions\VoidInvoice;
use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Http\Requests\StoreInvoiceRequest;
use App\Domains\Invoice\Http\Requests\UpdateInvoiceRequest;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Domains\Shared\Support\AuditLog;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

class InvoiceController extends Controller
{
    public function __construct(private BuildInvoiceLines $buildLines) {}

    public function index(Request $request): View
    {
        $text = fn (string $key): string => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $date = fn (string $key): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $text($key)) === 1 ? $text($key) : '';
        $digits = fn (string $key): string => ctype_digit($text($key)) ? $text($key) : '';
        $filters = [
            'search' => $text('search'),
            'po_number' => $text('po_number'),
            'purchase_order_id' => $digits('purchase_order_id'),
            'status' => InvoiceDocumentStatus::tryFrom($text('status'))?->value ?? '',
            'overdue' => $text('overdue') === '1' ? '1' : '',
            'customer_id' => $digits('customer_id'),
            'date_from' => $date('date_from'),
            'date_to' => $date('date_to'),
        ];

        $invoices = Invoice::query()
            ->with(['customer', 'purchaseOrder'])
            ->when($filters['search'] !== '', fn (Builder $query) => $query->whereLike('number', "%{$filters['search']}%"))
            ->when($filters['po_number'] !== '', fn (Builder $query) => $query->whereHas('purchaseOrder', fn (Builder $order) => $order->whereLike('number', '%'.preg_replace('/-REV\d*$/i', '', $filters['po_number']).'%')))
            ->when($filters['purchase_order_id'] !== '', fn (Builder $query) => $query->where('purchase_order_id', $filters['purchase_order_id']))
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['overdue'] === '1', fn (Builder $query) => $query
                ->whereIn('status', [InvoiceDocumentStatus::Issued, InvoiceDocumentStatus::PartiallyPaid])
                ->whereDate('due_date', '<', today()))
            ->when($filters['customer_id'] !== '', fn (Builder $query) => $query->where('customer_id', $filters['customer_id']))
            ->when($filters['date_from'] !== '', fn (Builder $query) => $query->whereDate('document_date', '>=', $filters['date_from']))
            ->when($filters['date_to'] !== '', fn (Builder $query) => $query->whereDate('document_date', '<=', $filters['date_to']))
            ->latest('document_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('invoice.index', [
            'invoices' => $invoices,
            'filters' => $filters,
            'statuses' => InvoiceDocumentStatus::cases(),
            'customers' => Customer::query()->orderBy('company_name')->get(['id', 'company_name']),
        ]);
    }

    public function create(PurchaseOrder $purchaseOrder): View|RedirectResponse
    {
        if ($purchaseOrder->status !== PurchaseOrderStatus::Issued) {
            return redirect()->route('purchase-orders.show', $purchaseOrder)
                ->with('error', __('Invoices can only be made for an issued purchase order.'));
        }

        return view('invoice.create', $this->formData(new Invoice([
            'document_date' => today(),
            'billing_address' => $purchaseOrder->customer->billing_address,
        ]), $purchaseOrder));
    }

    public function store(StoreInvoiceRequest $request, PurchaseOrder $purchaseOrder, CreateInvoiceDraft $createDraft): RedirectResponse
    {
        $invoice = $createDraft->handle($purchaseOrder, $request->invoiceData(), $request->user());

        return redirect()->route('invoices.show', $invoice)->with('success', __('The invoice draft has been saved.'));
    }

    public function show(Invoice $invoice): View
    {
        $invoice->load(['items', 'deliveryNotes', 'customer', 'purchaseOrder', 'createdBy']);

        return view('invoice.show', [
            'invoice' => $invoice,
            'customer' => $invoice->customer_snapshot ?? $invoice->customer->only(['code', 'company_name', 'npwp', 'pic_name', 'billing_address']),
            'activities' => Activity::query()->inLog(AuditLog::NAME)->forSubject($invoice)->with('causer')->oldest('id')->get(),
        ]);
    }

    public function edit(Invoice $invoice): View|RedirectResponse
    {
        if ($invoice->status !== InvoiceDocumentStatus::Draft) {
            return redirect()->route('invoices.show', $invoice)
                ->with('error', InvalidStatusTransition::notEditable($invoice->status)->getMessage());
        }

        return view('invoice.edit', $this->formData($invoice, $invoice->purchaseOrder));
    }

    public function update(UpdateInvoiceRequest $request, Invoice $invoice, UpdateInvoiceDraft $updateDraft): RedirectResponse
    {
        try {
            $updateDraft->handle($invoice, $request->invoiceData());
        } catch (InvalidStatusTransition $exception) {
            return redirect()->route('invoices.show', $invoice)->with('error', $exception->getMessage());
        }

        return redirect()->route('invoices.show', $invoice)->with('success', __('The invoice draft has been saved.'));
    }

    public function destroy(Invoice $invoice, DeleteInvoiceDraft $deleteDraft): RedirectResponse
    {
        try {
            $deleteDraft->handle($invoice);
        } catch (InvalidStatusTransition $exception) {
            return redirect()->route('invoices.show', $invoice)->with('error', $exception->getMessage());
        }

        return redirect()->route('invoices.index')->with('success', __('The invoice draft has been deleted.'));
    }

    public function issue(Request $request, Invoice $invoice, IssueInvoice $issue): RedirectResponse
    {
        try {
            $issued = $issue->handle($invoice, $request->user());
        } catch (InvalidStatusTransition $exception) {
            return redirect()->route('invoices.show', $invoice)->with('error', $exception->getMessage());
        }

        return redirect()->route('invoices.show', $invoice)->with('success', __('Invoice :number has been issued.', ['number' => $issued->number]));
    }

    public function void(Request $request, Invoice $invoice, VoidInvoice $void): RedirectResponse
    {
        $validated = $request->validate(
            ['void_reason' => ['required', 'string', 'max:2000']],
            attributes: ['void_reason' => __('void reason')],
        );

        try {
            $void->handle($invoice, $request->user(), $validated['void_reason']);
        } catch (InvalidStatusTransition $exception) {
            return redirect()->route('invoices.show', $invoice)->with('error', $exception->getMessage());
        }

        return redirect()->route('invoices.show', $invoice)->with('success', __('The invoice has been voided.'));
    }

    /**
     * The delivery notes that can still be billed (plus the ones chosen on this draft), each with its
     * lines and subtotal at the order's current prices, for the preview.
     *
     * @return array<string, mixed>
     */
    private function formData(Invoice $invoice, PurchaseOrder $purchaseOrder): array
    {
        $chosen = $invoice->exists ? $invoice->deliveryNotes()->pluck('delivery_notes.id')->all() : [];
        $notes = DeliveryNote::query()
            ->where('purchase_order_id', $purchaseOrder->id)
            ->where('status', DeliveryNoteStatus::Issued)
            ->where(fn (Builder $query) => $query->where('invoice_status', DeliveryInvoiceStatus::Uninvoiced)->orWhereIn('id', $chosen))
            ->orderBy('id')
            ->get();

        return [
            'invoice' => $invoice,
            'purchaseOrder' => $purchaseOrder,
            'chosen' => $chosen,
            'noteRows' => $notes->map(fn (DeliveryNote $note): array => [
                'note' => $note,
                'lines' => collect($this->buildLines->handle($purchaseOrder, collect([$note]))),
            ])->all(),
        ];
    }
}
