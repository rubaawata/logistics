<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DeliveryCostService
{
    private static function zones()
    {
        // الملف بيتقرا مرة وحدة وبينحط بالكاش
        return Cache::rememberForever('delivery_zones', function () {
            $path = storage_path('app/zones.json');
            if (!file_exists($path)) {
                throw new \RuntimeException('zones.json not found at ' . $path);
            }
            return json_decode(file_get_contents($path), true);
        });
    }

    /**
     * @return array|null ['area_id','name','delivery_cost','method']
     */
    public static function forCoordinates($lat, $lng)
    {
        // نقاط إضافية من جدول areas (فقط إذا أضفتي عمودين lat/lng)
        $extra = [];
        if (\Schema::hasColumn('areas', 'lat')) {
            $extra = DB::table('areas')->whereNotNull('lat')->whereNotNull('lng')
                ->get(['id as area_id', 'lat', 'lng'])
                ->map(function ($r) { return (array)$r; })->all();
        }

        $hit = (new DeliveryAreaLocator(self::zones(), $extra))->locate($lat, $lng);
        if (!$hit) {
            return null;
        }

        $area = DB::table('areas')->where('id', $hit['area_id'])->first();
        if (!$area) {
            return null;
        }

        return [
            'area_id'       => $area->id,
            'name'          => $area->name,
            'delivery_cost' => $area->delivery_cost,
            'method'        => $hit['method'],
        ];
    }
}