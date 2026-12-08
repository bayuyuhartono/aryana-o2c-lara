<?php

namespace App\Domains\Customer\Models;

use App\Domains\Customer\Support\Npwp;
use App\Domains\Shared\Concerns\LogsAuditTrail;
use Database\Factories\Customer\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Customer master data. NPWP is stored as digits only (15 or 16 digits); display it via formatted_npwp.
 *
 * @property string $code
 * @property string $company_name
 * @property string|null $npwp
 * @property-read string|null $formatted_npwp
 * @property string $pic_name
 * @property string|null $pic_phone
 * @property string|null $pic_email
 * @property string $shipping_address
 * @property string $billing_address
 * @property bool $is_active
 */
#[Fillable(['code', 'company_name', 'npwp', 'pic_name', 'pic_phone', 'pic_email', 'shipping_address', 'billing_address', 'is_active'])]
#[UseFactory(CustomerFactory::class)]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory, LogsAuditTrail;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return Attribute<string, string>
     */
    protected function code(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => mb_strtoupper(trim($value)));
    }

    /**
     * @return Attribute<string|null, string|null>
     */
    protected function npwp(): Attribute
    {
        return Attribute::make(set: fn (?string $value): ?string => Npwp::digits($value));
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function formattedNpwp(): Attribute
    {
        return Attribute::get(fn (): ?string => Npwp::format($this->npwp));
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
