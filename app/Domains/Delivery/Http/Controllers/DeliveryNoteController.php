<?php

namespace App\Domains\Delivery\Http\Controllers;

use App\Domains\Customer\Models\Customer;
use App\Domains\Delivery\Actions\CalculateDeliveredQuantities;
use App\Domains\Delivery\Actions\CreateDeliveryNoteDraft;
use App\Domains\Delivery\Actions\DeleteDeliveryNoteDraft;
use App\Domains\Delivery\Actions\IssueDeliveryNote;
use App\Domains\Delivery\Actions\UpdateDeliveryNoteDraft;
use App\Domains\Delivery\Actions\VoidDeliveryNote;
use App\Domains\Delivery\Enums\DeliveryNoteStatus;
use App\Domains\Delivery\Enums\InvoiceStatus;
use App\Domains\Delivery\Http\Requests\StoreDeliveryNoteRequest;
use App\Domains\Delivery\Http\Requests\UpdateDeliveryNoteRequest;
use App\Domains\Delivery\Models\DeliveryNote;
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

class DeliveryNoteController extends Controller
{
    public function __construct(private CalculateDeliveredQuantities $delivered) {}

    public function index(Request $request): View
    {
        $text = fn (string $key): string => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $date = fn (string $key): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $text($key)) === 1 ? $text($key) : '';
        $digits = fn (string $key): string => ctype_digit($text($key)) ? $text($key) : '';
        $filters = [
            'search' => $text('search'),
            'po_number' => $text('po_number'),
            'purchase_order_id' => $digits('purchase_order_id'),
            'status' => DeliveryNoteStatus::tryFrom($text('status'))?->value ?? '',
            'invoice_status' => InvoiceStatus::tryFrom($text('invoice_status'))?->value ?? '',
            'customer_id' => $digits('customer_id'),
            'date_from' => $date('date_from'),
            'date_to' => $date('date_to'),
        ];

        $deliveryNotes = DeliveryNote::query()
            ->with(['customer', 'purchaseOrder'])
            ->when($filters['search'] !== '', fn (Builder $query) => $query->whereLike('number', "%{$filters['search']}%"))
            ->when($filters['po_number'] !== '', fn (Builder $query) => $query->whereHas('purchaseOrder', fn (Builder $order) => $order->whereLike('number', '%'.preg_replace('/-REV\d*$/i', '', $filters['po_number']).'%')))
            ->when($filters['purchase_order_id'] !== '', fn (Builder $query) => $query->where('purchase_order_id', $filters['purchase_order_id']))
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['invoice_status'] !== '', fn (Builder $query) => $query->where('invoice_status', $filters['invoice_status']))
            ->when($filters['customer_id'] !== '', fn (Builder $query) => $query->where('customer_id', $filters['customer_id']))
            ->when($filters['date_from'] !== '', fn (Builder $query) => $query->whereDate('document_date', '>=', $filters['date_from']))
            ->when($filters['date_to'] !== '', fn (Builder $query) => $query->whereDate('document_date', '<=', $filters['date_to']))
            ->latest('document_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('delivery-note.index', [
            'deliveryNotes' => $deliveryNotes,
            'filters' => $filters,
            'statuses' => DeliveryNoteStatus::cases(),
            'invoiceStatuses' => InvoiceStatus::cases(),
            'customers' => Customer::query()->orderBy('company_name')->get(['id', 'company_name']),
        ]);
    }

    public function create(PurchaseOrder $purchaseOrder): View|RedirectResponse
    {
        if ($purchaseOrder->status !== PurchaseOrderStatus::Issued) {
            return redirect()->route('purchase-orders.show', $purchaseOrder)
                ->with('error', __('Delivery notes can only be made for an issued purchase order.'));
        }

        return view('delivery-note.create', $this->formData(new DeliveryNote([
            'document_date' => today(),
            'shipping_address' => $purchaseOrder->customer->shipping_address,
        ]), $purchaseOrder, defaultToRemaining: true));
    }

    public function store(StoreDeliveryNoteRequest $request, PurchaseOrder $purchaseOrder, CreateDeliveryNoteDraft $createDraft): RedirectResponse
    {
        $note = $createDraft->handle($purchaseOrder, $request->noteData(), $request->user());

        return redirect()->route('delivery-notes.show', $note)->with('success', __('The delivery note draft has been saved.'));
    }

    public function show(DeliveryNote $deliveryNote): View
    {
        $deliveryNote->load(['items', 'customer', 'purchaseOrder', 'createdBy']);

        return view('delivery-note.show', [
            'deliveryNote' => $deliveryNote,
            'customer' => $deliveryNote->customer_snapshot ?? $deliveryNote->customer->only(['code', 'company_name', 'pic_name', 'pic_phone']),
            'activities' => Activity::query()->inLog(AuditLog::NAME)->forSubject($deliveryNote)->with('causer')->oldest('id')->get(),
        ]);
    }

    public function edit(DeliveryNote $deliveryNote): View|RedirectResponse
    {
        if ($deliveryNote->status !== DeliveryNoteStatus::Draft) {
            return redirect()->route('delivery-notes.show', $deliveryNote)
                ->with('error', InvalidStatusTransition::notEditable($deliveryNote->status)->getMessage());
        }

        return view('delivery-note.edit', $this->formData($deliveryNote, $deliveryNote->purchaseOrder));
    }

    public function update(UpdateDeliveryNoteRequest $request, DeliveryNote $deliveryNote, UpdateDeliveryNoteDraft $updateDraft): RedirectResponse
    {
        try {
            $updateDraft->handle($deliveryNote, $request->noteData());
        } catch (InvalidStatusTransition $exception) {
            return redirect()->route('delivery-notes.show', $deliveryNote)->with('error', $exception->getMessage());
        }

        return redirect()->route('delivery-notes.show', $deliveryNote)->with('success', __('The delivery note draft has been saved.'));
    }

    public function destroy(DeliveryNote $deliveryNote, DeleteDeliveryNoteDraft $deleteDraft): RedirectResponse
    {
        try {
            $deleteDraft->handle($deliveryNote);
        } catch (InvalidStatusTransition $exception) {
            return redirect()->route('delivery-notes.show', $deliveryNote)->with('error', $exception->getMessage());
        }

        return redirect()->route('delivery-notes.index')->with('success', __('The delivery note draft has been deleted.'));
    }

    public function issue(Request $request, DeliveryNote $deliveryNote, IssueDeliveryNote $issue): RedirectResponse
    {
        try {
            $issued = $issue->handle($deliveryNote, $request->user());
        } catch (InvalidStatusTransition $exception) {
            return redirect()->route('delivery-notes.show', $deliveryNote)->with('error', $exception->getMessage());
        }

        return redirect()->route('delivery-notes.show', $deliveryNote)
            ->with('success', __('Delivery note :number has been issued.', ['number' => $issued->number]));
    }

    public function void(Request $request, DeliveryNote $deliveryNote, VoidDeliveryNote $void): RedirectResponse
    {
        $validated = $request->validate(
            ['void_reason' => ['required', 'string', 'max:2000']],
            attributes: ['void_reason' => __('void reason')],
        );

        try {
            $void->handle($deliveryNote, $request->user(), $validated['void_reason']);
        } catch (InvalidStatusTransition $exception) {
            return redirect()->route('delivery-notes.show', $deliveryNote)->with('error', $exception->getMessage());
        }

        return redirect()->route('delivery-notes.show', $deliveryNote)->with('success', __('The delivery note has been voided.'));
    }

    /**
     * Every order line with what was ordered, delivered and is left, and the quantity of this note.
     *
     * @return array<string, mixed>
     */
    private function formData(DeliveryNote $note, PurchaseOrder $purchaseOrder, bool $defaultToRemaining = false): array
    {
        $delivered = $this->delivered->delivered($purchaseOrder);
        $noteLines = $note->exists ? $note->items()->get()->keyBy('purchase_order_item_id') : collect();

        return [
            'deliveryNote' => $note,
            'purchaseOrder' => $purchaseOrder,
            'rows' => $purchaseOrder->items()->get()->map(function ($item) use ($delivered, $noteLines, $defaultToRemaining): array {
                $remaining = max(0, $item->quantity - $delivered[$item->id]);
                $line = $noteLines->get($item->id);

                return [
                    'purchase_order_item_id' => $item->id,
                    'product' => $item->product_code.' · '.$item->product_name,
                    'ordered' => $item->quantity,
                    'delivered' => $delivered[$item->id],
                    'remaining' => $remaining,
                    'quantity' => $line?->quantity ?? ($defaultToRemaining ? $remaining : 0),
                    'notes' => $line?->notes,
                ];
            })->all(),
        ];
    }
}
