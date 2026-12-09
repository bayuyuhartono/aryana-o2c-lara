<?php

namespace App\Domains\PurchaseOrder\Http\Controllers;

use App\Domains\Customer\Models\Customer;
use App\Domains\PurchaseOrder\Actions\CreatePurchaseOrderDraft;
use App\Domains\PurchaseOrder\Actions\DeletePurchaseOrderDraft;
use App\Domains\PurchaseOrder\Actions\IssuePurchaseOrder;
use App\Domains\PurchaseOrder\Actions\UpdatePurchaseOrderDraft;
use App\Domains\PurchaseOrder\Actions\VoidPurchaseOrder;
use App\Domains\PurchaseOrder\Enums\DeliveryStatus;
use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\PurchaseOrder\Http\Requests\StorePurchaseOrderRequest;
use App\Domains\PurchaseOrder\Http\Requests\UpdatePurchaseOrderRequest;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Domains\Shared\Support\AuditLog;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

class PurchaseOrderController extends Controller
{
    use BuildsPurchaseOrderForm;

    public function index(Request $request): View
    {
        $text = fn (string $key): string => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $date = fn (string $key): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $text($key)) === 1 ? $text($key) : '';
        $filters = [
            'search' => $text('search'),
            'status' => PurchaseOrderStatus::tryFrom($text('status'))?->value ?? '',
            'delivery_status' => DeliveryStatus::tryFrom($text('delivery_status'))?->value ?? '',
            'customer_id' => ctype_digit($text('customer_id')) ? $text('customer_id') : '',
            'date_from' => $date('date_from'),
            'date_to' => $date('date_to'),
        ];

        $purchaseOrders = PurchaseOrder::query()
            ->with('customer')
            // "-REV2" is not stored, so search the base number only.
            ->when($filters['search'] !== '', fn (Builder $query) => $query->whereLike('number', '%'.preg_replace('/-REV\d*$/i', '', $filters['search']).'%'))
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['delivery_status'] !== '', fn (Builder $query) => $query->where('delivery_status', $filters['delivery_status']))
            ->when($filters['customer_id'] !== '', fn (Builder $query) => $query->where('customer_id', $filters['customer_id']))
            ->when($filters['date_from'] !== '', fn (Builder $query) => $query->whereDate('document_date', '>=', $filters['date_from']))
            ->when($filters['date_to'] !== '', fn (Builder $query) => $query->whereDate('document_date', '<=', $filters['date_to']))
            ->latest('document_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('purchase-order.index', [
            'purchaseOrders' => $purchaseOrders,
            'filters' => $filters,
            'statuses' => PurchaseOrderStatus::cases(),
            'deliveryStatuses' => DeliveryStatus::cases(),
            'customers' => Customer::query()->orderBy('company_name')->get(['id', 'company_name']),
        ]);
    }

    public function create(Request $request): View
    {
        return view('purchase-order.create', $this->formData(new PurchaseOrder(['document_date' => today()]), $request->user()));
    }

    public function store(StorePurchaseOrderRequest $request, CreatePurchaseOrderDraft $createDraft): RedirectResponse
    {
        $purchaseOrder = $createDraft->handle($request->orderData(), $request->user());

        return redirect()->route('purchase-orders.show', $purchaseOrder)->with('success', __('The purchase order draft has been saved.'));
    }

    public function show(PurchaseOrder $purchaseOrder): View
    {
        $purchaseOrder->load(['items.materials', 'customer', 'createdBy', 'quotation', 'revisions.revisedBy']);

        return view('purchase-order.show', [
            'purchaseOrder' => $purchaseOrder,
            'customer' => $purchaseOrder->customer_snapshot ?? $purchaseOrder->customer->only([
                'code', 'company_name', 'npwp', 'pic_name', 'pic_phone', 'pic_email', 'shipping_address', 'billing_address',
            ]),
            'activities' => Activity::query()->inLog(AuditLog::NAME)->forSubject($purchaseOrder)->with('causer')->oldest('id')->get(),
        ]);
    }

    public function edit(Request $request, PurchaseOrder $purchaseOrder): View|RedirectResponse
    {
        if ($purchaseOrder->status !== PurchaseOrderStatus::Draft) {
            return $this->back($purchaseOrder)->with('error', InvalidStatusTransition::notEditable($purchaseOrder->status)->getMessage());
        }

        return view('purchase-order.edit', $this->formData($purchaseOrder, $request->user()));
    }

    public function update(UpdatePurchaseOrderRequest $request, PurchaseOrder $purchaseOrder, UpdatePurchaseOrderDraft $updateDraft): RedirectResponse
    {
        try {
            $updateDraft->handle($purchaseOrder, $request->orderData(), $request->user());
        } catch (InvalidStatusTransition $exception) {
            return $this->back($purchaseOrder)->with('error', $exception->getMessage());
        }

        return $this->back($purchaseOrder)->with('success', __('The purchase order draft has been saved.'));
    }

    public function destroy(Request $request, PurchaseOrder $purchaseOrder, DeletePurchaseOrderDraft $deleteDraft): RedirectResponse
    {
        try {
            $deleteDraft->handle($purchaseOrder, $request->user());
        } catch (InvalidStatusTransition $exception) {
            return $this->back($purchaseOrder)->with('error', $exception->getMessage());
        }

        return redirect()->route('purchase-orders.index')->with('success', __('The purchase order draft has been deleted.'));
    }

    public function issue(Request $request, PurchaseOrder $purchaseOrder, IssuePurchaseOrder $issue): RedirectResponse
    {
        try {
            $issued = $issue->handle($purchaseOrder, $request->user());
        } catch (InvalidStatusTransition $exception) {
            return $this->back($purchaseOrder)->with('error', $exception->getMessage());
        }

        return $this->back($purchaseOrder)->with('success', __('Purchase order :number has been issued.', ['number' => $issued->display_number]));
    }

    public function void(Request $request, PurchaseOrder $purchaseOrder, VoidPurchaseOrder $void): RedirectResponse
    {
        $validated = $request->validate(
            ['void_reason' => ['required', 'string', 'max:2000']],
            attributes: ['void_reason' => __('void reason')],
        );

        try {
            $void->handle($purchaseOrder, $request->user(), $validated['void_reason']);
        } catch (InvalidStatusTransition $exception) {
            return $this->back($purchaseOrder)->with('error', $exception->getMessage());
        }

        return $this->back($purchaseOrder)->with('success', __('The purchase order has been voided.'));
    }

    private function back(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        return redirect()->route('purchase-orders.show', $purchaseOrder);
    }
}
