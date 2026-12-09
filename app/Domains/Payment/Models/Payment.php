<?php

namespace App\Domains\Payment\Models;

use App\Domains\Customer\Models\Customer;
use App\Domains\Invoice\Enums\InvoiceDocumentStatus;
use App\Domains\Invoice\Models\Invoice;
use App\Domains\Payment\Enums\PaymentMethod;
use App\Domains\Payment\Enums\PaymentStatus;
use App\Domains\Shared\Concerns\LogsAuditTrail;
use App\Domains\Shared\Support\AuditLog;
use App\Models\User;
use Database\Factories\Payment\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A payment against an invoice. Only pending payments are editable; status, receipt number and the
 * verification fields are written by the lifecycle actions only.
 *
 * @property int $invoice_id
 * @property int $customer_id
 * @property Carbon $payment_date
 * @property int $amount
 * @property PaymentMethod $method
 * @property PaymentStatus $status
 * @property string|null $receipt_number
 */
#[Fillable(['payment_date', 'amount', 'method', 'reference', 'notes'])]
#[UseFactory(PaymentFactory::class)]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory, LogsAuditTrail;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'amount' => 'integer',
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'verified_at' => 'datetime',
            'rejected_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * The invoice can still take payments, so this one may be edited or verified. Rejecting and
     * deleting a pending payment stay possible whatever the invoice status is.
     */
    public function invoiceAcceptsPayments(): bool
    {
        return in_array($this->invoice->status, [InvoiceDocumentStatus::Issued, InvoiceDocumentStatus::PartiallyPaid], true);
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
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
