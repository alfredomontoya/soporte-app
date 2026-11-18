<?php

namespace App\Models;

use Database\Factories\QuotationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quotation extends Model
{
    /** @use HasFactory<QuotationFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'code',
        'service_request_id',
        'customer_id',
        'version',
        'status',
        'currency',
        'subtotal',
        'discount_total',
        'manual_discount_amount',
        'manual_discount_reason',
        'manual_discount_authorized_by',
        'coupon_id',
        'transport_total',
        'home_visit_total',
        'tax_total',
        'total',
        'valid_until',
        'accepted_at',
        'approved_by',
        'created_by',
        'notes',
        'calculation_snapshot',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'manual_discount_amount' => 'decimal:2',
            'transport_total' => 'decimal:2',
            'home_visit_total' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'total' => 'decimal:2',
            'valid_until' => 'datetime',
            'accepted_at' => 'datetime',
            'calculation_snapshot' => 'array',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ServiceRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class, 'service_request_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Coupon, $this> */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /** @return BelongsTo<User, $this> */
    public function manualDiscountAuthorizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manual_discount_authorized_by');
    }

    /** @return HasMany<QuotationItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(QuotationItem::class);
    }

    /** @return HasMany<QuotationApproval, $this> */
    public function approvals(): HasMany
    {
        return $this->hasMany(QuotationApproval::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
