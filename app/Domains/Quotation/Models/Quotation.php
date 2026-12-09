<?php

namespace App\Domains\Quotation\Models;

use App\Domains\Customer\Models\Customer;
use App\Domains\Quotation\Enums\QuotationStatus;
use App\Domains\Shared\Concerns\LogsAuditTrail;
use App\Domains\Shared\Enums\DiscountType;
use App\Domains\Shared\Support\AuditLog;
use App\Models\User;
use Database\Factories\Quotation\QuotationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Quotation header. Only drafts are editable. Status, number, snapshot and totals are not fillable:
 * they are written by the lifecycle actions only.
 *
 * @property string|null $number
 * @property Carbon $document_date
 * @property Carbon $valid_until
 * @property QuotationStatus $status
 * @property int $customer_id
 * @property array<string, string|null>|null $customer_snapshot
 * @property DiscountType|null $discount_type
 */
#[Fillable([
    'document_date', 'valid_until', 'customer_id', 'payment_term_days', 'payment_terms_note',
    'discount_type', 'discount_value', 'apply_vat', 'apply_income_tax23', 'notes',
])]
#[UseFactory(QuotationFactory::class)]
class Quotation extends Model
{
    /** @use HasFactory<QuotationFactory> */
    use HasFactory, LogsAuditTrail;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'document_date' => 'date',
            'valid_until' => 'date',
            'status' => QuotationStatus::class,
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
            'issued_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * Past its validity date: it can no longer be approved.
     */
    public function isPastValidity(): bool
    {
        return $this->valid_until->lt(today());
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return HasMany<QuotationItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class)->orderBy('position');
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
            ->logOnly([...$this->getFillable(), 'status', 'subtotal', 'grand_total', 'amount_due'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
