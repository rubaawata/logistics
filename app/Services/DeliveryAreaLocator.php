<?php

namespace App\Services;
/**
 * يحدد منطقة التوصيل (areas.id) من إحداثيات lat/lng.
 * متوافق مع PHP 7.2 وما فوق، بدون أي مكتبات.
 *
 * ترتيب القرار:
 *  0) نقطة يدوية من جدول areas ضمن manualSnapKm -> method = manual_point
 *  1) حي (مضلع) من ملف الأحياء            -> method = neighborhood
 *  2) أقرب نقطة مسجّلة ضمن snapKm         -> method = point
 *  3) ناحية/مركز (مضلع admin3)            -> method = district  (أو fallback لو "دمشق")
 *  4) أقرب نقطة ضمن maxKm                 -> method = nearest
 *  5) داخل ريف دمشق                       -> method = fallback  (ruralFallbackId)
 *  6) غير ذلك                             -> null
 */
class DeliveryAreaLocator
{
    private $z;
    private $points = [];
    private $manual = [];
    private $manualSnapKm;
    private $snapKm;
    private $maxKm;
    private $ruralFallbackId;

    /**
     * @param string|array $zonesPath  مسار zones.json أو مصفوفة جاهزة
     * @param array  $extraPoints     [['area_id'=>..,'lat'=>..,'lng'=>..], ...] من جدول areas
     * @param float  $snapKm          نصف قطر الالتصاق بنقطة منطقة معروفة
     * @param float  $manualSnapKm    نصف قطر الأولوية لنقاط جدول areas اليدوية (قبل المضلعات)
     * @param float  $maxKm           أقصى مسافة لأقرب نقطة
     * @param int    $ruralFallbackId areas.id الافتراضي لريف دمشق (207 = ريف دمشق - 1)
     */
    public function __construct($zonesPath, array $extraPoints = [], $snapKm = 1.5, $maxKm = 6.0, $ruralFallbackId = 207, $manualSnapKm = 0.3)
    {
        $this->z = is_array($zonesPath) ? $zonesPath : json_decode(file_get_contents($zonesPath), true);
        foreach ($this->z['points'] as $p) {
            $this->points[] = [(int)$p['id'], (float)$p['lat'], (float)$p['lng']];
        }
        foreach ($extraPoints as $p) {
            if (isset($p['lat'], $p['lng'], $p['area_id']) && $p['lat'] !== '' && $p['lng'] !== '') {
                $pt = [(int)$p['area_id'], (float)$p['lat'], (float)$p['lng']];
                $this->points[] = $pt;
                $this->manual[] = $pt;
            }
        }
        $this->manualSnapKm = $manualSnapKm;
        $this->snapKm = $snapKm;
        $this->maxKm = $maxKm;
        $this->ruralFallbackId = $ruralFallbackId;
    }

    /** @return array|null ['area_id'=>int,'method'=>string,'distance_m'=>int|null] */
    public function locate($lat, $lng)
    {
        $lat = (float)$lat;
        $lng = (float)$lng;
        if ($lat < 32.0 || $lat > 37.5 || $lng < 35.5 || $lng > 42.5) {
            return null; // خارج سوريا تقريباً
        }

        // 0) نقاط جدول areas اليدوية القريبة جداً لها الأولوية على المضلعات
        $best = null;
        $bestD = INF;
        foreach ($this->manual as $m) {
            $d = $this->haversineKm($lat, $lng, $m[1], $m[2]);
            if ($d < $bestD) {
                $bestD = $d;
                $best = $m[0];
            }
        }
        if ($best !== null && $bestD <= $this->manualSnapKm) {
            return ['area_id' => $best, 'method' => 'manual_point', 'distance_m' => (int)round($bestD * 1000)];
        }

        // 1) الأحياء
        $hit = $this->smallestContaining($this->z['neighborhoods'], $lat, $lng);
        if ($hit) {
            return ['area_id' => (int)$hit['id'], 'method' => 'neighborhood', 'distance_m' => null];
        }

        // 2) أقرب نقطة قريبة جداً
        list($pid, $dist) = $this->nearestPoint($lat, $lng);
        if ($pid !== null && $dist <= $this->snapKm) {
            return ['area_id' => $pid, 'method' => 'point', 'distance_m' => (int)round($dist * 1000)];
        }

        // 3) النواحي
        $hit = $this->smallestContaining($this->z['districts'], $lat, $lng);
        if ($hit) {
            return [
                'area_id'    => (int)$hit['id'],
                'method'     => !empty($hit['fb']) ? 'fallback' : 'district',
                'distance_m' => null,
            ];
        }

        // 4) أقرب نقطة بمدى أبعد
        if ($pid !== null && $dist <= $this->maxKm) {
            return ['area_id' => $pid, 'method' => 'nearest', 'distance_m' => (int)round($dist * 1000)];
        }

        // 5) ضمن ريف دمشق ولا شي مطابق
        $r = $this->z['rural'];
        if ($this->inBbox($r['bb'], $lat, $lng) && $this->inPolygons($r['p'], $lat, $lng)) {
            return ['area_id' => $this->ruralFallbackId, 'method' => 'fallback', 'distance_m' => null];
        }

        return null;
    }

    private function smallestContaining(array $zones, $lat, $lng)
    {
        $best = null;
        $bestArea = INF;
        foreach ($zones as $zone) {
            if (!$this->inBbox($zone['bb'], $lat, $lng)) {
                continue;
            }
            if ($this->inPolygons($zone['p'], $lat, $lng)) {
                $a = $this->bboxArea($zone['bb']);
                if ($a < $bestArea) {
                    $bestArea = $a;
                    $best = $zone;
                }
            }
        }
        return $best;
    }

    private function nearestPoint($lat, $lng)
    {
        $bestId = null;
        $best = INF;
        foreach ($this->points as $p) {
            $d = $this->haversineKm($lat, $lng, $p[1], $p[2]);
            if ($d < $best) {
                $best = $d;
                $bestId = $p[0];
            }
        }
        return [$bestId, $best];
    }

    private function inBbox($bb, $lat, $lng)
    {
        return $lng >= $bb[0] && $lat >= $bb[1] && $lng <= $bb[2] && $lat <= $bb[3];
    }

    private function bboxArea($bb)
    {
        return ($bb[2] - $bb[0]) * ($bb[3] - $bb[1]);
    }

    private function inPolygons(array $polygons, $lat, $lng)
    {
        foreach ($polygons as $rings) {
            if (!$this->inRing($rings[0], $lat, $lng)) {
                continue;
            }
            $inHole = false;
            for ($i = 1, $n = count($rings); $i < $n; $i++) {
                if ($this->inRing($rings[$i], $lat, $lng)) {
                    $inHole = true;
                    break;
                }
            }
            if (!$inHole) {
                return true;
            }
        }
        return false;
    }

    /** Ray casting. الحلقة بصيغة [[lng,lat],...] */
    private function inRing(array $ring, $lat, $lng)
    {
        $inside = false;
        for ($i = 0, $j = count($ring) - 1, $n = count($ring); $i < $n; $j = $i++) {
            $xi = $ring[$i][0]; $yi = $ring[$i][1];
            $xj = $ring[$j][0]; $yj = $ring[$j][1];
            if ((($yi > $lat) !== ($yj > $lat)) &&
                ($lng < ($xj - $xi) * ($lat - $yi) / (($yj - $yi) ?: 1e-12) + $xi)) {
                $inside = !$inside;
            }
        }
        return $inside;
    }

    private function haversineKm($lat1, $lng1, $lat2, $lng2)
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return 2 * $r * asin(min(1, sqrt($a)));
    }
}