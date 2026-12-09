<?php

namespace App\Domains\Delivery\Models;

use App\Domains\Customer\Models\Customer;
use App\Domains\Delivery\Enums\DeliveryNoteStatus;
use App\Domains\Delivery\Enums\InvoiceStatus;
use App\Domains\PurchaseOrder\Models\PurchaseOrder;
use App\Domains\Shared\Concerns\LogsAuditTrail;
use App\Domains\Shared\Support\AuditLog;
use App\Models\User;
use Database\Factories\Delivery\DeliveryNoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Delivery note (Surat Jalan). It carries no prices. Only drafts are editable; status, number,
 * snapshot and invoice_status are written by the lifecycle actions only.
 *
 * @property string|null $number
 * @property Carbon $document_date
 * @property DeliveryNoteStatus $status
 * @property InvoiceStatus $invoice_status
 * @property int $purchase_order_id
 * @property int $customer_id
 * @property array<string, string|null>|null $customer_snapshot
 * @property string $shipping_address
 */
#[Fillable(['document_date', 'shipping_address', 'vehicle_number', 'driver_name', 'recipient_name', 'notes'])]
#[UseFactory(DeliveryNoteFactory::class)]
class DeliveryNote extends Model
{
    /** @use HasFactory<DeliveryNoteFactory> */
    use HasFactory, LogsAuditTrail;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'invoice_status' => 'uninvoiced',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'document_date' => 'date',
            'status' => DeliveryNoteStatus::class,
            'invoice_status' => InvoiceStatus::class,
            'customer_snapshot' => 'array',
            'issued_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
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
     * @return HasMany<DeliveryNoteItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(DeliveryNoteItem::class)->orderBy('id');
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
            ->logOnly([...$this->getFillable(), 'status'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
