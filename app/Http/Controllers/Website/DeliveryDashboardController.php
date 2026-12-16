<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Models\Delivery;
use App\Models\Package;
use App\Models\Seller;
use App\Models\ThirdPartyApplication;
use App\Services\DeliveryAuthService;
use App\Services\ShipmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Mpdf\Mpdf;

class DeliveryDashboardController extends Controller
{
    protected DeliveryAuthService $authService;
    protected ShipmentService $shipmentService;

    public function __construct(DeliveryAuthService $authService, ShipmentService $shipmentService)
    {
        $this->authService = $authService;
        $this->shipmentService = $shipmentService;
    }

    public function dashboard()
    {
        $delivery = $this->authService->getAuthUser();
        $amountToCollect = function ($shipment) {
            if ($shipment->delivery_fee_payer !== 'customer') {
                $shipment->delivery_cost = 0;
            }

            return $shipment;
        };
        $shipments = $this->shipmentService->getTodayShipments($delivery->id)->map($amountToCollect);
        // Only today's: due today, or moved off today.
        $today = today()->toDateString();
        $restorable = $this->shipmentService->getRestorableShipments($delivery->id)
            ->filter(function ($shipment) use ($today) {
                return in_array($today, [
                    $shipment->delivery_date, $shipment->delivery_date_1,
                    $shipment->delivery_date_2, $shipment->delivery_date_3,
                ]);
            })
            ->map($amountToCollect);

        return view('deliveries.dashboard', compact('delivery', 'shipments', 'restorable'));
    }

    public function markAsDelivered(Request $request, $shipmentId)
    {
        $validated = $request->validate([
            'total_cost' => 'required|numeric',
            'delivered_pieces_count' => 'required|integer|min:1'
        ]);
        //$this->shipmentService->validateTotalCost($shipmentId, $request->total_cost);
        $this->onOwnTodayShipment($shipmentId, function () use ($shipmentId, $validated) {
            $this->shipmentService->markAsDelivered($shipmentId, $validated['total_cost'], $validated['delivered_pieces_count']);
        });
        return response()->json([
            'success' => true,
            'message' => 'تم تحديث حالة الشحنة وإزالتها من القائمة بنجاح.',
        ]);
    }

    public function markAsFailed(Request $request, $shipmentId)
    {
        $validated = $request->validate([
            'reason' => 'required|string',
            'new_date' => 'nullable|date',
            'custom_reason' => 'nullable|string',
            'cancel_total_cost' => 'required|numeric',
        ]);

        $this->onOwnTodayShipment($shipmentId, function () use ($shipmentId, $validated) {
            if ($validated['reason'] === 'rescheduled') {
                $this->shipmentService->markAsDelayed($shipmentId, $validated);
            } elseif (in_array($validated['reason'], ['no_answer', 'client_wrong_data'])) {
                $this->shipmentService->markAsDelayedForTomorrow($shipmentId, $validated);
            } elseif ($validated['reason'] === 'client_refuse_to_accept_order') {
                $this->shipmentService->markAsFailedBecauseOfSeller($shipmentId, $validated);
            } else {
                $this->shipmentService->markAsFailed($shipmentId, $validated);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'تم الإبلاغ عن تعذر التوصيل.',
        ]);
    }

    public function restore(Request $request, $shipmentId)
    {
        $validated = $request->validate([
            'delivery_date' => 'required|date_format:Y-m-d|after_or_equal:today',
        ]);

        DB::transaction(function () use ($shipmentId, $validated) {
            $shipment = $this->shipmentService->findRestorableForUpdate($shipmentId, $this->authService->getAuthUser()->id);
            abort_unless($shipment, 403, 'لا يمكنك استرجاع هذه الشحنة.');

            $this->shipmentService->restore($shipment->id, $validated['delivery_date']);
        });

        return response()->json([
            'success' => true,
            'message' => 'تم استرجاع الشحنة.',
        ]);
    }

    /** A driver acts only on their own pending shipment of today, and only once. */
    private function onOwnTodayShipment($shipmentId, callable $action)
    {
        DB::transaction(function () use ($shipmentId, $action) {
            $shipment = Package::where('id', $shipmentId)->lockForUpdate()->first();
            abort_unless($shipment && $shipment->delivery_id == $this->authService->getAuthUser()->id, 403, 'هذه الشحنة غير مسندة إليك.');
            abort_unless(
                $shipment->status == 5 && $shipment->delivery_date === today()->toDateString(),
                409,
                'لم تعد هذه الشحنة ضمن شحنات اليوم. حدّث الصفحة.'
            );

            $action();
        });
    }

    public function profile()
    {
        $delivery = $this->authService->getAuthUser();
        return view('deliveries.profile', compact('delivery'));
    }

    // TODO
    public function report($id)
    {
        $delivery = Delivery::where('id', '=', $id)->first();
        /*$package = Package::where('delivery_id', $delivery->id)->whereDate('delivery_date', today())->with('Customer')->with('Seller')
            ->get();*/
        $package = Package::where('delivery_id', $delivery->id)
            
            ->with(['Customer', 'Seller'])
            ->dailyReportRows(today()->toDateString());
        $data = [
            'packages' => $package,
            'delivery_name' => $delivery->name,
            'report_date' => now()->format('Y-m-d H:i:s'),
        ];
        return view('pdf.delivery_report', $data);
    }

    //TODO
    public function seller($id)
    {
        $seller = Seller::where('id', '=', $id)->first();
        /*$package = Package::where('seller_id', $seller->id)->whereDate('delivery_date', today())->with('Customer')->with('Seller')
            ->get();*/
        $package = Package::where('seller_id', $seller->id)
            
            ->with(['Customer', 'Seller'])
            ->dailyReportRows(today()->toDateString());

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'default_font' => 'dejavusans',
            'format' => [200, 180],
            'directionality' => 'rtl',
        ]);
        $data = [
            'packages' => $package,
            'seller_name' => $seller->seller_name,
            'report_date' => now()->format('Y-m-d H:i:s'),
        ];


        return view('pdf.seller_report', $data);
    }

    public function thirdParty($id, $date = null)
    {
        $selectedDate = $date ?: today()->toDateString();
        $third_Party= ThirdPartyApplication::where('id', '=', $id)->first();
     
        $package = Package::where('third_party_application_id', $third_Party->id)
            
            ->with(['Customer', 'ThirdPartyApplication'])
            ->dailyReportRows($selectedDate);

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'default_font' => 'dejavusans',
            'format' => [200, 180],
            'directionality' => 'rtl',
        ]);
        $data = [
            'id' => $id,
            'packages' => $package,
            'third_party_name' => $third_Party->company_name,
            'report_date' => $selectedDate,
        ];


        return view('pdf.third_party_report', $data);
    }
}
