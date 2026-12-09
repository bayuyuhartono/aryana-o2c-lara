<?php

namespace App\Domains\PurchaseOrder\Models;

use App\Domains\Customer\Models\Customer;
use App\Domains\PurchaseOrder\Enums\DeliveryStatus;
use App\Domains\PurchaseOrder\Enums\PurchaseOrderStatus;
use App\Domains\Quotation\Models\Quotation;
use App\Domains\Shared\Concerns\LogsAuditTrail;
use App\Domains\Shared\Enums\DiscountType;
use App\Domains\Shared\Support\AuditLog;
use App\Models\User;
use Database\Factories\PurchaseOrder\PurchaseOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Purchase order header. Drafts are edited directly; issued orders change only through a revision.
 * number is the base number; display_number adds the revision suffix.
 *
 * @property string|null $number
 * @property int $revision
 * @property-read string|null $display_number
 * @property Carbon $document_date
 * @property PurchaseOrderStatus $status
 * @property DeliveryStatus $delivery_status
 * @property int|null $quotation_id
 * @property int $customer_id
 * @property array<string, string|null>|null $customer_snapshot
 * @property DiscountType|null $discount_type
 */
#[Fillable([
    'document_date', 'customer_id', 'customer_po_number', 'payment_term_days', 'payment_terms_note',
    'discount_type', 'discount_value', 'apply_vat', 'apply_income_tax23', 'notes',
])]
#[UseFactory(PurchaseOrderFactory::class)]
class PurchaseOrder extends Model
{
    /** @use HasFactory<PurchaseOrderFactory> */
    use HasFactory, LogsAuditTrail;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'revision' => 0,
        'delivery_status' => 'not_delivered',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'document_date' => 'date',
            'revision' => 'integer',
            'status' => PurchaseOrderStatus::class,
            'delivery_status' => DeliveryStatus::class,
            'customer_snapshot' => 'array',
            'payment_term_days' => 'integer',
            'discount_type' => DiscountType::class,
            'discount_value' => 'decimal:2',
            'apply_vat' => 'boolean',
            'apply_income_tax23' => 'boolean',
            'vat_rate' => 'decimal:2',
            'income_tax23_rate' => 'decimal:2',
            'subtotal' => 'integer',
            'discount_amount' => 'integer',
            'tax_base' => 'integer',
            'vat_amount' => 'integer',
            'income_tax23_amount' => 'integer',
            'grand_total' => 'integer',
            'amount_due' => 'integer',
            'material_cost_total' => 'integer',
            'invoiced_subtotal' => 'integer',
            'invoiced_discount' => 'integer',
            'open_invoice_count' => 'integer',
            'issued_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function displayNumber(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->number === null || $this->revision === 0
            ? $this->number
            : "{$this->number}-REV{$this->revision}");
    }

    /**
     * Value before tax minus the material cost.
     */
    public function margin(): int
    {
        return $this->tax_base - $this->material_cost_total;
    }

    /**
     * Something was delivered or invoiced, so the order can no longer be voided.
     */
    public function hasFulfilment(): bool
    {
        return $this->items()
            ->where(fn ($query) => $query->where('delivered_quantity', '>', 0)->orWhere('invoiced_quantity', '>', 0))
            ->exists();
    }

    public function hasInvoicedItems(): bool
    {
        return $this->items()->where('invoiced_quantity', '>', 0)->exists();
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Quotation, $this>
     */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /**
     * @return HasMany<PurchaseOrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class)->orderBy('position');
    }

    /**
     * @return HasMany<PurchaseOrderRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(PurchaseOrderRevision::class)->orderBy('revision');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected function auditLogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName(AuditLog::NAME)
            ->logOnly([...$this->getFillable(), 'status', 'subtotal', 'grand_total', 'amount_due', 'material_cost_total'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
