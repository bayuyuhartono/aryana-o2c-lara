<?php

namespace App\Domains\Invoice\Models;

use App\Domains\Customer\Models\Customer;
use App\Domains\Delivery\Models\DeliveryNote;
use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Concerns\LogsAuditTrail;
use App\Domains\Shared\Support\AuditLog;
use App\Models\User;
use Database\Factories\Invoice\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Invoice. Quantities and prices come from the chosen delivery notes and the order, never from
 * the user. Only drafts are editable; status, number, snapshot, totals and paid_amount are written
 * by actions only.
 *
 * grand_total is value plus VAT; amount_due is grand_total minus the income tax withheld by the customer.
 *
 * @property string|null $number
 * @property Carbon $document_date
 * @property Carbon|null $due_date
 * @property InvoiceDocumentStatus $status
 * @property int $purchase_order_id
 * @property int $customer_id
 * @property array<string, string|null>|null $customer_snapshot
 * @property string $billing_address
 * @property int $paid_amount
 */
#[Fillable(['document_date', 'billing_address', 'notes'])]
#[UseFactory(InvoiceFactory::class)]
class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory, LogsAuditTrail;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'document_date' => 'date',
            'due_date' => 'date',
            'status' => InvoiceDocumentStatus::class,
            'customer_snapshot' => 'array',
            'payment_term_days' => 'integer',
            'vat_rate' => 'decimal:2',
            'income_tax23_rate' => 'decimal:2',
            'subtotal' => 'integer',
            'discount_amount' => 'integer',
            'dpp' => 'integer',
            'vat_amount' => 'integer',
            'income_tax23_amount' => 'integer',
            'grand_total' => 'integer',
            'amount_due' => 'integer',
            'paid_amount' => 'integer',
            'pending_payment_count' => 'integer',
            'issued_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * Can still be voided: issued and unpaid with no payment waiting for verification, or closed because
     * there was nothing to pay (amount due 0).
     */
    public function isVoidable(): bool
    {
        return $this->paid_amount === 0 && $this->pending_payment_count === 0 && match ($this->status) {
            InvoiceDocumentStatus::Issued => true,
            InvoiceDocumentStatus::Closed => $this->amount_due === 0,
            default => false,
        };
    }

    /**
     * Past its due date and still waiting for payment.
     */
    public function isOverdue(): bool
    {
        return $this->due_date !== null
            && in_array($this->status, [InvoiceDocumentStatus::Issued, InvoiceDocumentStatus::PartiallyPaid], true)
            && $this->due_date->lt(today());
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsToMany<DeliveryNote, $this>
     */
    public function deliveryNotes(): BelongsToMany
    {
        return $this->belongsToMany(DeliveryNote::class, 'invoice_delivery_notes')->orderBy('delivery_notes.id');
    }

    /**
     * @return HasMany<InvoiceItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class)->orderBy('id');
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
            ->logOnly([...$this->getFillable(), 'status', 'subtotal', 'discount_amount', 'grand_total'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
