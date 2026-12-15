<?php
namespace App\Http\Controllers;

use Exception;
use Illuminate\Support\Facades\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use crocodicstudio\crudbooster\helpers\CRUDBooster;
use crocodicstudio\crudbooster\controllers\CBController;
use Illuminate\Support\Carbon;
use Carbon\CarbonPeriod;

use App\Models\Package;
use App\Models\Delivery;
use App\Models\Seller;
use App\Models\Area;
use App\Models\Customer;
use App\Models\ThirdPartyApplication;
use App\Services\ShipmentService;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;


class AdminController extends CBController
{
    protected ShipmentService $shipmentService;

    public function __construct(ShipmentService $shipmentService)
    {
        $this->shipmentService = $shipmentService;
    }

    private function notLoggedIn()
    {
        return response()->json(['success' => false, 'error' => 'يرجى تسجيل الدخول من جديد.'], 401);
    }

    public function getHome(Request $request)
    {
        if (!CRUDBooster::myId()) {
            return redirect(CRUDBooster::adminPath('login'));
        }

        $dateRange = request('datefilter');

        if ($dateRange) {
            [$startDate, $endDate] = explode(' - ', $dateRange);

            $selected_date_from = Carbon::createFromFormat('m/d/Y', trim($startDate))->startOfDay();
            $selected_date_to = Carbon::createFromFormat('m/d/Y', trim($endDate))->endOfDay();
        } else {
            // Use today's date for both start and end
            $selected_date_from = Carbon::today()->startOfDay();
            $selected_date_to = Carbon::today()->endOfDay();
        }
        $selected_date_filter = $selected_date_from . '-' . $selected_date_to;
        /*$date_from = $request->input('date_from');

        if ($date_from && $date_from != null) {
            $selected_date_from = new Carbon($date_from);
        } else {
            $selected_date_from = Carbon::today();
        }*/

        $selected_area = $request->input('area_id');
        $selected_customer = $request->input('customer_id');
        $selected_seller = $request->input('seller_id');
        $selected_delivery = $request->input('delivery_id');
        $selected_package_id = $request->input('package_id');
        $selected_status = $request->input('package_status');
        $selected_shipments_packages_only = $request->input('shipments_packages_only');

        //$selected_date_to = $request->input('date_to');

        $delivery_workers = $this->getDeliveryDailyReport($selected_date_from, $selected_date_to);
        //$sellers = $this->getSellerDailyReport($selected_date);
        //$packages = $this->getTodayPackages($selected_date);
        $packages = Package::with(['Seller', 'Customer', 'Delivery', 'Area'])
                            ->where(function ($q) use ($selected_date_from, $selected_date_to) {

            $start = Carbon::parse($selected_date_from)->startOfDay();

            $end = $selected_date_to 
                ? Carbon::parse($selected_date_to)->endOfDay()
                : null;

            if ($end) {
                $q->whereBetween('delivery_date', [$start, $end])
                ->orWhereBetween('delivery_date_1', [$start, $end])
                ->orWhereBetween('delivery_date_2', [$start, $end])
                ->orWhereBetween('delivery_date_3', [$start, $end]);
            } else {
                $q->where('delivery_date', '>=', $start)
                ->orWhere('delivery_date_1', '>=', $start)
                ->orWhere('delivery_date_2', '>=', $start)
                ->orWhere('delivery_date_3', '>=', $start);
            }
        });


        if (!is_null($selected_area) && $selected_area !== 'null') {
            $packages->whereHas('Area', function ($query) use ($selected_area) {
                $query->where('id', $selected_area);
            });
        }

        if (!is_null($selected_customer) && $selected_customer !== 'null') {
            $packages->whereHas('Customer', function ($query) use ($selected_customer) {
                $query->where('id', $selected_customer);
            });
        }

        if (!is_null($selected_seller) && $selected_seller !== 'null') {
            $packages->whereHas('Seller', function ($query) use ($selected_seller) {
                $query->where('id', $selected_seller);
            });
        }

        if (!is_null($selected_delivery) && $selected_delivery !== 'null') {
            $packages->whereHas('Delivery', function ($query) use ($selected_delivery) {
                $query->where('id', $selected_delivery);
            });
        }

        if (!is_null($selected_package_id) && $selected_package_id !== 'null') {
            $packages->where('id', $selected_package_id);
        }

        if (!is_null($selected_status) && $selected_status !== 'null') {
            $packages->where('status', $selected_status);
        }

        if (!is_null($selected_shipments_packages_only) && $selected_shipments_packages_only !== 'null' && $selected_shipments_packages_only == 1) {
            $packages->where(function ($query) {
                $query->whereNotNull('shipments_company_name')
                      ->where('shipments_company_name', '!=', '');
            });
        }

        $packages = $packages->get();

        // A row outside its current delivery date is only there to show it was postponed from these days.
        $from = $selected_date_from->toDateString();
        $to = $selected_date_to->toDateString();
        foreach ($packages as $package) {
            $package->postponed_row = !($package->delivery_date >= $from && $package->delivery_date <= $to);
        }

        // A status filter is about the current status, so old days must not match it.
        if (!is_null($selected_status) && $selected_status !== 'null') {
            $packages = $packages->where('postponed_row', false)->values();
        }

        $deliveries = Delivery::get();

        $areas = Area::all();

        $sellers = Seller::all();

        // The customer filter searches by AJAX, so only the chosen one is loaded with the page.
        $selected_customer_model = is_numeric($selected_customer) ? Customer::find($selected_customer) : null;

        return view('home', compact('delivery_workers',  
                                                          'packages', 
                                                          'deliveries', 
                                                          'areas', 
                                                          'sellers', 
                                                          'selected_customer_model',
                                                          'selected_area',
                                                          'selected_customer',
                                                          'selected_seller',
                                                          'selected_delivery',
                                                          'selected_package_id',
                                                          'selected_status',
                                                          'selected_shipments_packages_only'));
    }

    /** Options for the customer filter, a page at a time (Select2 AJAX format). */
    public function searchCustomers(Request $request)
    {
        if (!CRUDBooster::myId()) {
            return $this->notLoggedIn();
        }

        $term = trim((string) $request->input('q'));

        $page = Customer::select('id', 'name', 'phone_number')
            ->when($term !== '', function ($query) use ($term) {
                $like = '%' . addcslashes($term, '%_\\') . '%';
                $query->where(function ($q) use ($like) {
                    $q->where('name', 'like', $like)->orWhere('phone_number', 'like', $like);
                });
            })
            ->orderBy('name')
            ->orderBy('id')
            ->simplePaginate(30);

        return response()->json([
            'results' => collect($page->items())->map(function ($customer) {
                return ['id' => $customer->id, 'text' => trim($customer->name . ' - ' . $customer->phone_number, ' -')];
            }),
            'pagination' => ['more' => $page->hasMorePages()],
        ]);
    }

    private function getDeliveryDailyReport($selected_date_from, $selected_date_to)
    {
        // Current delivery date only, so a postponed package is counted once.
        $onSelectedDates = function ($query) use ($selected_date_from, $selected_date_to) {
            $query->whereBetween('delivery_date', [
                Carbon::parse($selected_date_from)->toDateString(),
                Carbon::parse($selected_date_to)->toDateString(),
            ]);
        };

        $delivery_workers_data = Delivery::whereHas('packages', $onSelectedDates)
            ->with(['packages' => $onSelectedDates])
            ->get();


        $delivery_workers = [];

        foreach ($delivery_workers_data as $item) {
            $delivery = [];
            $delivery['name'] = $item['name'];
            $delivery['phone_number'] = $item['phone_number'];
            $delivery['total_pieces_count'] = $item['packages']->sum('pieces_count');
            $delivery['remaining_pieces'] = $item['packages']->sum('pieces_count') - $item['packages']->where('status', '1')->sum('delivered_pieces_count');
            $delivery['total_amount'] = $item['packages']->sum('paid_amount');

            $delivery_workers[] = $delivery;
        }

        return $delivery_workers;
    }

    private function getSellerDailyReport($selected_date)
    {
        $sellers_data = Seller::whereHas('packages', function ($query) use ($selected_date) {
            $query->whereDate('delivery_date', $selected_date);
        })
            ->with([
                'packages' => function ($query) use ($selected_date) {
                    $query->whereDate('delivery_date', $selected_date);
                }
            ])
            ->get();

        $sellers = [];

        foreach ($sellers_data as $item) {
            $seller = [];
            $seller['name'] = $item['seller_name'];
            $seller['phone_number'] = $item['phone_number'];

            $total_amount = 0;
            $delivered_package_count = 0;
            $undelivered_package_count = 0;
            foreach ($item['packages'] as $package) {
                if ($package['status'] != 1) {
                    $undelivered_package_count++;
                } else {
                    $delivered_package_count++;
                    $total_amount += $package['delivery_cost'] + $package['package_cost'];
                }

            }

            $seller['total_amount'] = $total_amount;
            $seller['delivered_package_count'] = $delivered_package_count;
            $seller['undelivered_package_count'] = $undelivered_package_count;

            $sellers[] = $seller;
        }

        return $sellers;
    }

    private function getTodayPackages($selected_date)
    {
        $packages = Package::where('delivery_date', $selected_date)
            ->with(['Seller', 'Customer', 'Delivery', 'Area'])
            ->get();
        return $packages;
    }

    public function updatePackageStatus(Request $request)
    {
        if (!CRUDBooster::myId()) {
            return $this->notLoggedIn();
        }

        $package_id = $request->package_id;
        $new_status = $request->new_status;
        try {
            $package = Package::find($package_id);
            // Bringing a cancelled or RTO package back to pending must also clear its old outcome.
            if ($package && $new_status == 5 && in_array($package->status, [2, 3])) {
                $this->shipmentService->restore($package_id, max($package->delivery_date, today()->toDateString()));

                return response()->json(['success' => true], 200);
            }

            $updated = Package::where('id', $package_id)->update(['status' => $new_status]);
            if ($updated) {
                return response()->json([
                    'success' => true
                ], 200);
            } else {
                return response()->json([
                    'success' => false
                ], 500);
            }

        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function updatePackageDelivery(Request $request)
    {
        if (!CRUDBooster::myId()) {
            return $this->notLoggedIn();
        }

        $package_id = $request->package_id;
        $delivery_id = $request->delivery_id;
        try {
            $updated = Package::where('id', $package_id)->update(['delivery_id' => $delivery_id]);
            if ($updated) {
                return response()->json([
                    'success' => true
                ], 200);
            } else {
                return response()->json([
                    'success' => false
                ], 500);
            }

        } catch (Exception $e) {
            return response()->json([
                'success' => false
            ], 500);
        }
    }

    public function updatePackageDeliveryInfo(Request $request)
    {
        if (!CRUDBooster::myId()) {
            return $this->notLoggedIn();
        }

        $validator = Validator::make($request->all(), [
            'package_id' => 'required|integer|exists:packages,id',
            'delivery_date' => 'nullable|date_format:Y-m-d',
            'customer_name' => 'nullable|string|max:191',
            'customer_phone' => 'nullable|string|max:191',
            'area_id' => 'nullable|integer|exists:areas,id',
            'package_cost' => 'nullable|integer|min:0',
            'location_text' => 'nullable|string|max:191',
            'location_link' => 'nullable|string|max:191',
            'paid_amount' => 'nullable|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'error' => $validator->errors()->first()], 422);
        }

        try {
            DB::transaction(function () use ($request) {
                $this->saveQuickEdit($request);
            });
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'error' => collect($e->errors())->flatten()->first()], 422);
        } catch (Exception $e) {
            report($e);

            return response()->json(['success' => false, 'error' => 'تعذر حفظ التعديلات.'], 500);
        }

        return response()->json(['success' => true], 200);
    }

    private function saveQuickEdit(Request $request)
    {
        $package = Package::where('id', $request->package_id)->lockForUpdate()->firstOrFail();
        $newDate = $request->delivery_date;
        // Both sides are Y-m-d strings. Comparing with a Carbon object always reported a change.
        $dateChanged = $newDate && $newDate !== $package->delivery_date;

        if ($dateChanged && $package->status == 1) {
            throw ValidationException::withMessages(['delivery_date' => 'لا يمكن تغيير تاريخ شحنة تم توصيلها.']);
        }

        // Fields that were not sent stay as they are.
        foreach (['location_text', 'location_link'] as $field) {
            if ($request->has($field)) {
                $package->{$field} = $request->input($field);
            }
        }

        foreach (['package_cost', 'paid_amount'] as $field) {
            if ($request->filled($field)) {
                $package->{$field} = $request->input($field);
            }
        }

        if ($request->filled('area_id') && (int) $request->area_id !== (int) $package->area_id) {
            $package->area_id = (int) $request->area_id;
            $package->delivery_cost = Area::findOrFail($request->area_id)->delivery_cost ?? 0;
        }

        $this->updateRecipient($package, array_filter([
            'name' => $request->customer_name,
            'phone_number' => $request->customer_phone,
        ], 'strlen'));

        // A new, not yet accepted package just gets the new date.
        if ($dateChanged && $package->status == 6) {
            $package->delivery_date = $newDate;
        }

        $package->save();

        if (!$dateChanged || $package->status == 6) {
            return;
        }

        if (in_array($package->status, [2, 3])) {
            $this->shipmentService->restore($package->id, $newDate);
        } elseif ($package->delivery_date > today()->toDateString() && $newDate < $package->delivery_date) {
            // Pulling forward a day that has not arrived yet is not a postponement.
            $this->shipmentService->bringForward($package->id, $newDate);
        } else {
            $this->shipmentService->markAsDelayed($package->id, ['new_date' => $newDate, 'reason' => 'rescheduled']);
        }
    }

    /** Update the existing customer record directly without creating a duplicate customer. */
    private function updateRecipient(Package $package, array $details)
    {
        $customer = Customer::find($package->customer_id);

        if (!$customer) {
            return;
        }

        $customer->fill($details);

        if ($customer->isDirty()) {
            $customer->save();
        }
    }

    /*public function getPackagesCountReport1(Request $request)  {

        $month = $request->input('month');

        $months = DB::table('packages')
                    ->select(DB::raw("DATE_FORMAT(delivery_date, '%Y-%m') as formatted_date"))
                    ->distinct()
                    ->pluck('formatted_date');
        
        if ($month && $month != null) {
            $selected_month = new Carbon($month);
        } else {
            $selected_month = new Carbon($months[0]);
        }
        $deliveries_data = Delivery::all();
        $deliveries = [];
        list($year, $month) = explode('-', $selected_month);
        foreach($deliveries_data as $item) {
            $total_packages = DB::table('packages')
                                    ->whereYear('delivery_date', $year)
                                    ->whereMonth('delivery_date', $month)
                                    ->where('delivery_id', $item['id'])
                                    ->count();
            $total_delivered_packages = DB::table('packages')
                                    ->whereYear('delivery_date', $year)
                                    ->whereMonth('delivery_date', $month)
                                    ->where('delivery_id', $item['id'])
                                    ->where('status', '1') //status 1 mean موصلة
                                    ->count();
            $total_none_delivered_packages = DB::table('packages')
                                    ->whereYear('delivery_date', $year)
                                    ->whereMonth('delivery_date', $month)
                                    ->where('delivery_id', $item['id'])
                                    ->where('status', '!=', '1') // status 1 mean موصلة
                                    ->count();
            $deliveries []= [
                'id' => $item['id'],
                'name' => $item['name'],
                'total_packages' => $total_packages,
                'total_delivered_packages' => $total_delivered_packages,
                'total_none_delivered_packages' => $total_none_delivered_packages
            ];
        }

        return view('delivery_reports.packages_count_report', compact('deliveries', 'selected_month', 'months'));
    }*/

    public function getPackagesCountReport(Request $request)
    {
        // -------------------------------------
        // 1) Date range: from Jan 1, 2025 to today
        // -------------------------------------
        $startDate = Carbon::create(2025, 1, 1);
        $endDate = Carbon::now();

        // -------------------------------------
        // 2) Generate all Thursdays between the range
        // -------------------------------------
        $thursdays = [];
        $period = CarbonPeriod::create($startDate, $endDate);

        foreach ($period as $date) {
            if ($date->isThursday()) {
                $thursdays[] = $date->format('Y-m-d');
            }
        }

        // -------------------------------------
        // 3) Determine the selected Thursday
        // -------------------------------------
        $selectedThursday = $request->input('week') ?? end($thursdays); // latest Thursday
        $selectedThursday = Carbon::parse($selectedThursday);

        // -------------------------------------
        // 4) Week range: Thursday → previous 6 days
        // -------------------------------------
        $weekStart = $selectedThursday->copy()->subDays(6);   // older day
        $weekEnd = $selectedThursday->copy();                 // Thursday is the final day

        // -------------------------------------
        // 5) Get delivery agents
        // -------------------------------------
        $deliveriesData = Delivery::all();
        $deliveries = [];

        // -------------------------------------
        // 6) Weekly report (Thu backward 6 days)
        // -------------------------------------
        foreach ($deliveriesData as $item) {

            // Count all packages within week range
            $total_packages = Package::whereBetween('delivery_date', [$weekStart, $weekEnd])
                ->where('delivery_id', $item->id)
                ->count();

            // Delivered packages (status 1)
            $total_delivered_packages = Package::whereBetween('delivery_date', [$weekStart, $weekEnd])
                ->where('delivery_id', $item->id)
                ->where('status', '1')
                ->count();

            // Not delivered = total - delivered
            $total_none_delivered_packages = $total_packages - $total_delivered_packages;

            $total_amount = Package::whereBetween('delivery_date', [$weekStart, $weekEnd])
                                ->where('delivery_id', $item->id)
                                ->where('paid_amount', '>', 0)
                                ->sum('delivery_cost');

            $deliveries[] = [
                'id' => $item->id,
                'name' => $item->name,
                'total_packages' => $total_packages,
                'total_delivered_packages' => $total_delivered_packages,
                'total_none_delivered_packages' => $total_none_delivered_packages,
                'total_amount' => $total_amount
            ];
        }

        // -------------------------------------
        // 7) Return to view
        // -------------------------------------
        return view('delivery_reports.packages_count_report', [
            'deliveries' => $deliveries,
            'thursdays' => $thursdays,
            'weekStart' => $weekStart->format('Y-m-d'),
            'weekEnd' => $weekEnd->format('Y-m-d'),
            'selectedThursday' => $selectedThursday->format('Y-m-d'),
        ]);
    }

    public function getPendingPackages(Request $request)
    {
        if (!CRUDBooster::myId()) {
            return redirect(CRUDBooster::adminPath('login'));
        }
        $selected_package_id = $request->input('package_id');
        $selected_third_party_application_id = $request->input('third_party_application_id');

        $packages = Package::with(['Seller', 'Customer', 'Delivery', 'Area'])
                             ->where('status', '6');

        if (!is_null($selected_package_id) && $selected_package_id !== 'null') {
            $packages->where('id', $selected_package_id);
        }

        if (!is_null($selected_third_party_application_id) && $selected_third_party_application_id !== 'null') {
            $packages->where('third_party_application_id', $selected_third_party_application_id);
        }

        $packages = $packages->get();

        $third_party_applications = ThirdPartyApplication::all();

        $deliveries = Delivery::all();

        return view('third_party.pending_packages', compact('packages', 'third_party_applications', 'selected_package_id', 'selected_third_party_application_id', 'deliveries'));
    }

    public function confirmPackageReceived(Request $request)
    {
        if (!CRUDBooster::myId()) {
            return $this->notLoggedIn();
        }

        $package_id = $request->package_id;
        $delivery_date = $request->delivery_date;
        $delivery_id = $request->delivery_id;
        try {
            $delivery_date = Carbon::createFromFormat('d/m/Y', $delivery_date);
            $this->shipmentService->markAsPending($package_id, $delivery_date->toDateString(), $delivery_id);
            return response()->json([
                'success' => true
            ], 200);

        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    public function updatePackageShipments(Request $request)
    {
        if (!CRUDBooster::myId()) {
            return $this->notLoggedIn();
        }

        $package_id = $request->package_id;
        $cost_of_shipments = $request->cost_of_shipments;
        try {
            $updated = Package::where('id', $package_id)->update(['cost_of_shipments' => $cost_of_shipments]);
            $package = Package::find($package_id);
            $this->shipmentService->markAsDelivered($package_id, $package->package_cost, $package->pieces_count);
            if ($updated) {
                return response()->json([
                    'success' => true
                ], 200);
            } else {
                return response()->json([
                    'success' => false
                ], 500);
            }

        } catch (Exception $e) {
            return response()->json([
                'success' => false
            ], 500);
        }
    }

    public function getWaitingAndNewPackages()
    {
        $new_packages = Package::where('status', '6')->count();
        $not_delivered_packages = Package::where('status', '5')->where('delivery_date', '<', today()->toDateString())->get();

        $not_delivered_packages_ids = '';
        foreach($not_delivered_packages as $package) {
            $not_delivered_packages_ids .= $package->id . ', ';
        }
        return response()->json([
            'success' => true,
            'new_packages_count' => $new_packages,
            'not_delivered_packages_ids' => $not_delivered_packages_ids,
            'not_delivered_packages_count' => count($not_delivered_packages),
        ], 200);
    }

    public function test(Request $request)
    {
        \Log::info('Test function called');
        \Log::info(json_encode($request->all()));
        return response()->json([
            'success' => true
        ], 200);
    }
}