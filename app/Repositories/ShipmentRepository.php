<?php

namespace App\Repositories;

use App\Models\Package;
use App\Models\Shipment;
use Illuminate\Support\Facades\DB;

class ShipmentRepository
{
    public function getTodayAssignedShipments($deliveryId)
    {
        return Package::where('delivery_id', $deliveryId)
            ->whereDate('delivery_date', today())
            ->where('status', 5)->with('customer')->with('Area')
            ->get();
    }

    public function updateShipmentStatus($shipmentId, $status, $additionalData = [])
    {
        return Package::where('id', $shipmentId)->update(array_merge([
            'status' => $status,
        ], $additionalData));
    }

    public function getTotalCost($shipmentId)
    {
        $pakcage = Package::where('id', $shipmentId)->first();
        return $pakcage->package_cost + $pakcage->delivery_cost;
    }

    public function getDeliveryCost($shipmentId)
    {
        $pakcage = Package::where('id', $shipmentId)->first();
        return $pakcage->delivery_cost;
    }

    public function saveOldDeliveryDate($shipmentId, $oldDate)
    {
        $package = Package::where('id', $shipmentId)->first();
        $canceled = false;
        if ($package->number_of_attempts >= 3) {
            $canceled = true;
            $package->status = 3; // Cancelled
            $package->failure_reason = 'too_many_attempts';
        } else {
            $this->rememberDeliveryDate($package, $package->delivery_date);
        }
        $package->number_of_attempts += 1;
        $package->save();

        return $canceled;
    }

    /**
     * Keep an old delivery date in delivery_date_1/2/3. Never overwrites a date while a slot is free;
     * when all three are used, the oldest one is dropped.
     */
    private function rememberDeliveryDate(Package $package, $date)
    {
        $slots = [$package->delivery_date_1, $package->delivery_date_2, $package->delivery_date_3];

        if (!$date || in_array($date, $slots)) {
            return;
        }

        $free = array_search(null, $slots, true);

        if ($free === false) {
            array_shift($slots);
            $slots[] = $date;
        } else {
            $slots[$free] = $date;
        }

        [$package->delivery_date_1, $package->delivery_date_2, $package->delivery_date_3] = $slots;
    }

    /**
     * The driver's shipments that can be brought back: recent cancelled / RTO ones,
     * and pending ones that were postponed or are overdue.
     */
    public function restorableShipments($deliveryId)
    {
        $today = today()->toDateString();

        return Package::where('delivery_id', $deliveryId)
            ->whereDate('delivery_date', '>=', today()->subDays(30)->toDateString())
            ->where(function ($query) use ($today) {
                $query->where(function ($failed) {
                    $failed->whereIn('status', ['2', '3'])
                        ->where(function ($reason) {
                            $reason->whereNull('failure_reason')
                                ->orWhere('failure_reason', '!=', 'cancelled_by_third_party');
                        });
                })->orWhere(function ($pending) use ($today) {
                    $pending->where('status', '5')
                        ->whereDate('delivery_date', '!=', $today)
                        ->where(function ($q) use ($today) {
                            $q->whereDate('delivery_date', '<', $today)->orWhereNotNull('failure_reason');
                        });
                });
            });
    }

    public function restore($shipmentId, $newDate)
    {
        $package = Package::where('id', $shipmentId)->first();

        // Only a day that has already arrived counts as one the shipment was on.
        if ($package->delivery_date !== $newDate && $package->delivery_date <= today()->toDateString()) {
            $this->rememberDeliveryDate($package, $package->delivery_date);
        }

        $package->status = 5;
        $package->delivery_date = $newDate;
        // failure_reason stays: the old day's row shows why the package left that day.
        $package->reschedule_date = null;
        $package->receipt_date = null;
        $package->paid_amount = 0;
        $package->delivered_pieces_count = 0;
        // Leaves at least one more postponement before the automatic cancellation.
        $package->number_of_attempts = min((int) $package->number_of_attempts, 2);

        return $package->save();
    }

}
