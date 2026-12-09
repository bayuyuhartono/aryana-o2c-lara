<?php

namespace App\Domains\Quotation\Http\Controllers;

use App\Domains\Customer\Models\Customer;
use App\Domains\Product\Models\Product;
use App\Domains\Quotation\Actions\CreateQuotationDraft;
use App\Domains\Quotation\Actions\DeleteQuotationDraft;
use App\Domains\Quotation\Actions\DuplicateQuotation;
use App\Domains\Quotation\Actions\UpdateQuotationDraft;
use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Quotation\Http\Requests\StoreQuotationRequest;
use App\Domains\Quotation\Http\Requests\UpdateQuotationRequest;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Quotation\Models\QuotationItem;
use App\Domains\Shared\Enums\DiscountType;
use App\Domains\Shared\Exceptions\InvalidStatusTransition;
use App\Domains\Shared\Support\AuditLog;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

class QuotationController extends Controller
{
    public function index(Request $request): View
    {
        $text = fn (string $key): string => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $date = fn (string $key): string => preg_match('/^\d{4}-\d{2}-\d{2}$/', $text($key)) === 1 ? $text($key) : '';
        $filters = [
            'search' => $text('search'),
            'status' => QuotationStatus::tryFrom($text('status'))?->value ?? '',
            'customer_id' => ctype_digit($text('customer_id')) ? $text('customer_id') : '',
            'date_from' => $date('date_from'),
            'date_to' => $date('date_to'),
        ];

        $quotations = Quotation::query()
            ->with('customer')
            ->when($filters['search'] !== '', fn (Builder $query) => $query->whereLike('number', "%{$filters['search']}%"))
            ->when($filters['status'] !== '', fn (Builder $query) => $query->where('status', $filters['status']))
            ->when($filters['customer_id'] !== '', fn (Builder $query) => $query->where('customer_id', $filters['customer_id']))
            ->when($filters['date_from'] !== '', fn (Builder $query) => $query->whereDate('document_date', '>=', $filters['date_from']))
            ->when($filters['date_to'] !== '', fn (Builder $query) => $query->whereDate('document_date', '<=', $filters['date_to']))
            ->latest('document_date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('quotation.index', [
            'quotations' => $quotations,
            'filters' => $filters,
            'statuses' => QuotationStatus::cases(),
            'customers' => Customer::query()->orderBy('company_name')->get(['id', 'company_name']),
        ]);
    }

    public function create(): View
    {
        return view('quotation.create', $this->formData(new Quotation([
            'document_date' => today(),
            'valid_until' => today()->addDays(DuplicateQuotation::DEFAULT_VALIDITY_DAYS),
        ])));
    }

    public function store(StoreQuotationRequest $request, CreateQuotationDraft $createDraft): RedirectResponse
    {
        $quotation = $createDraft->handle($request->validated(), $request->user());

        return redirect()->route('quotations.show', $quotation)->with('success', __('The quotation draft has been saved.'));
    }

    public function show(Quotation $quotation): View
    {
        $quotation->load(['items', 'customer', 'createdBy']);

        return view('quotation.show', [
            'quotation' => $quotation,
            'customer' => $quotation->customer_snapshot ?? $quotation->customer->only([
                'code', 'company_name', 'npwp', 'pic_name', 'pic_phone', 'pic_email', 'shipping_address', 'billing_address',
            ]),
            'activities' => Activity::query()
                ->inLog(AuditLog::NAME)
                ->forSubject($quotation)
                ->with('causer')
                ->oldest('id')
                ->get(),
        ]);
    }

    public function edit(Quotation $quotation): View|RedirectResponse
    {
        if ($quotation->status !== QuotationStatus::Draft) {
            return redirect()->route('quotations.show', $quotation)
                ->with('error', InvalidStatusTransition::notEditable($quotation->status)->getMessage());
        }

        return view('quotation.edit', $this->formData($quotation));
    }

    public function update(UpdateQuotationRequest $request, Quotation $quotation, UpdateQuotationDraft $updateDraft): RedirectResponse
    {
        try {
            $updateDraft->handle($quotation, $request->validated());
        } catch (InvalidStatusTransition $exception) {
            return redirect()->route('quotations.show', $quotation)->with('error', $exception->getMessage());
        }

        return redirect()->route('quotations.show', $quotation)->with('success', __('The quotation draft has been saved.'));
    }

    public function destroy(Quotation $quotation, DeleteQuotationDraft $deleteDraft): RedirectResponse
    {
        try {
            $deleteDraft->handle($quotation);
        } catch (InvalidStatusTransition $exception) {
            return redirect()->route('quotations.show', $quotation)->with('error', $exception->getMessage());
        }

        return redirect()->route('quotations.index')->with('success', __('The quotation draft has been deleted.'));
    }

    /**
     * Active customers and products, plus the ones already on this draft.
     *
     * @return array<string, mixed>
     */
    private function formData(Quotation $quotation): array
    {
        $items = $quotation->exists ? $quotation->items()->get() : collect();

        return [
            'quotation' => $quotation,
            'customers' => Customer::query()
                ->where(fn (Builder $query) => $query->where('is_active', true)->orWhere('id', $quotation->customer_id))
                ->orderBy('company_name')
                ->get(['id', 'code', 'company_name', 'is_active']),
            'products' => Product::query()
                ->where(fn (Builder $query) => $query->where('is_active', true)->orWhereIn('id', $items->pluck('product_id')))
                ->orderBy('code')
                ->get(['id', 'code', 'name', 'standard_price', 'is_active']),
            'itemRows' => $items->map(fn (QuotationItem $item): array => $item->only(['product_id', 'quantity', 'unit_price', 'notes']))->all(),
            'discountTypes' => DiscountType::cases(),
        ];
    }
}
