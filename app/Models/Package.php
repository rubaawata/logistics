<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Package extends Model
{
    protected $fillable = [
        'third_party_application_id',
        'reference_number',
        'seller_cost',
        'seller_id',
        'customer_id',
        'area_id',
        'delivery_cost',
        'package_cost',
        'paid_amount',
        'delivery_date',
        'delivery_date_1',
        'receipt_date',
        'location_link',
        'location_text',
        'building_number',
        'floor_number',
        'apartment_number',
        'description',
        'notes',
        'open_package',
        'pieces_count',
        'status',
        'number_of_attempts',
        'delivery_fee_payer',
        'package_enter_Hub',
        'failure_reason',
        'shipments_company_name',
        'cost_of_shipments',
        'is_testing',
    ];

    protected $casts = [
        'paid_amount' => 'decimal:2',
        'delivery_cost' => 'decimal:2',
        'package_cost' => 'decimal:2',
        'seller_cost' => 'decimal:2',
    ];

    protected static function booted()
    {
        static::addGlobalScope('exclude_testing_third_party', function (Builder $builder) {
            $builder->where(function ($query) {
                $query->where('is_testing', false);
            });
        });
    }
    
    /** Dates this package was postponed from. */
    public function previousDeliveryDates(): array
    {
        return collect([$this->delivery_date_1, $this->delivery_date_2, $this->delivery_date_3])
            ->filter()
            ->unique()
            ->reject(function ($date) {
                return $date === $this->delivery_date;
            })
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Rows of a daily report: the packages due on $date, plus those moved off it. A moved row is
     * only information, so its money and pieces are zeroed in memory. Never save these rows.
     */
    public function scopeDailyReportRows(Builder $query, string $date)
    {
        return $query
            ->where(function ($q) use ($date) {
                $q->whereDate('delivery_date', $date)
                    ->orWhereDate('delivery_date_1', $date)
                    ->orWhereDate('delivery_date_2', $date)
                    ->orWhereDate('delivery_date_3', $date);
            })
            ->get()
            ->each(function (Package $package) use ($date) {
                $package->postponed_row = $package->delivery_date !== $date;

                if (!$package->postponed_row) {
                    return;
                }

                foreach (['paid_amount', 'package_cost', 'delivery_cost', 'seller_cost', 'cost_of_shipments', 'pieces_count', 'delivered_pieces_count'] as $field) {
                    $package->{$field} = 0;
                }
                // Not the current outcome: a later delivery must not show on this day.
                $package->status = 5;
            });
    }

    public function postponedLabel(): string
    {
        return 'مؤجلة إلى ' . ($this->delivery_date ?: '---');
    }

    /** Why it was not delivered, for reports. A delivered row has no reason to show. */
    public function reportReason(): string
    {
        return $this->failure_reason && $this->status != 1 ? getReasonMessage($this->failure_reason) : '---';
    }

    public function Seller()
    {
        return $this->belongsTo(Seller::class, 'seller_id', 'id');
    }

    public function Customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }

    public function Delivery()
    {
        return $this->belongsTo(Delivery::class, 'delivery_id', 'id');
    }


    public function Area()
    {
        return $this->belongsTo(Area::class, 'area_id', 'id');
    }

    public function ThirdPartyApplication()
    {
        return $this->belongsTo(ThirdPartyApplication::class, 'third_party_application_id', 'id');
    }
    public function items()
    {
        return $this->hasMany(PackageItem::class, 'package_id')->orderBy('sort_order');
    }
}
