<?php

namespace Tests\Feature;

use App\Exports\DeliveryReportExport;
use App\Exports\SellerReportExport;
use App\Exports\ThirdPartyReportExport;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminDeliveriesController;
use App\Models\Area;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Package;
use App\Models\Seller;
use App\Models\ThirdPartyApplication;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Runs only against a throwaway database whose name ends in "_test".
 *
 * PowerShell:  $env:DB_DATABASE='logistics_test'; php vendor/bin/phpunit
 */
class ShipmentWorkflowTest extends TestCase
{
    private const ADMIN = ['admin_id' => 1, 'admin_is_superadmin' => 1, 'admin_privileges' => 1];

    protected function setUp(): void
    {
        parent::setUp();

        if (!Str::endsWith(DB::connection()->getDatabaseName(), '_test')) {
            $this->markTestSkipped('Set DB_DATABASE to a database ending in "_test".');
        }

        DB::beginTransaction();
        Http::fake();

        // Real requests run with notices off (CRUDBooster's CBController sets this
        // when it loads); Laravel turns them back on each time a test boots the app.
        class_exists(\crocodicstudio\crudbooster\controllers\CBController::class);
        error_reporting(E_ALL ^ E_NOTICE);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    /* -------------------------------------------- driver restore + counting */

    public function outcomes(): array
    {
        return [
            'postponed' => ['rescheduled'],
            'no answer' => ['no_answer'],
            'refused' => ['refused'],
            'rto' => ['rto'],
        ];
    }

    /** @dataProvider outcomes */
    public function test_driver_restores_and_delivers_and_it_counts_once($reason)
    {
        Carbon::setTestNow('2026-03-01 09:00:00');
        $dayA = '2026-03-01';
        $dayB = '2026-03-02';
        $delivery = $this->delivery();
        $app = $this->thirdParty();
        $package = $this->package(['delivery_id' => $delivery->id, 'third_party_application_id' => $app->id]);

        $this->actingAs($delivery, 'delivery');
        $this->postJson("/delivery/shipments/{$package->id}/failed", [
            'reason' => $reason, 'new_date' => $reason === 'rescheduled' ? $dayB : null, 'cancel_total_cost' => 100,
        ])->assertOk();

        Carbon::setTestNow('2026-03-02 09:00:00');
        $restorable = app(\App\Services\ShipmentService::class)->getRestorableShipments($delivery->id);
        // A postponement to today is already in today's list.
        $inTodayList = in_array($reason, ['rescheduled', 'no_answer']);
        $this->assertSame(!$inTodayList, $restorable->contains('id', $package->id));

        if (!$inTodayList) {
            $this->postJson("/delivery/shipments/{$package->id}/restore", ['delivery_date' => $dayB])->assertOk();
        }

        $package->refresh();
        $this->assertSame('5', (string) $package->status);
        $this->assertSame($dayB, $package->delivery_date);
        $this->assertSame($dayA, $package->delivery_date_1);
        if (!$inTodayList) {
            $this->assertSame($reason, $package->failure_reason);
            $this->assertEquals(0, $package->paid_amount);
        }

        $this->postJson("/delivery/shipments/{$package->id}/delivered", [
            'total_cost' => 1100, 'delivered_pieces_count' => 1,
        ])->assertOk();

        $package->refresh();
        $this->assertSame('1', (string) $package->status);
        $this->assertSame($reason === 'rescheduled' ? 'rescheduled' : $reason, $package->failure_reason);
        $message = getReasonMessage($reason);
        $this->assertSame($dayB, substr($package->receipt_date, 0, 10));

        // Day A: listed only as postponed, counted nowhere.
        $admin = $this->adminHome('03/01/2026');
        $row = $admin['packages']->firstWhere('id', $package->id);
        $this->assertNotNull($row);
        $this->assertTrue($row->postponed_row);
        $this->assertEmpty($admin['delivery_workers']);
        $this->assertNull($this->adminHome('03/01/2026', ['package_status' => '1'])['packages']->firstWhere('id', $package->id));
        foreach ($this->reportRows($package, $dayA) as $report => $row) {
            $this->assertNotNull($row, "$report on Day A");
            $this->assertTrue($row['row']->postponed_row, "$report on Day A");
            foreach (['paid_amount', 'package_cost', 'delivery_cost', 'cost_of_shipments', 'pieces_count'] as $field) {
                $this->assertEquals(0, $row['row']->{$field}, "$report $field on Day A");
            }
            $this->assertStringContainsString("مؤجلة إلى $dayB", $row['output'], "$report on Day A");
            $this->assertStringContainsString($message, $row['output'], "$report reason on Day A");
            $this->assertStringContainsString($report === 'third party view' || $report === 'third party excel' ? 'مؤجلة' : 'Test goods', $row['output'], "$report on Day A");
            $this->assertStringNotContainsString('تم التوصيل', $row['output'], "$report on Day A");
            $this->assertStringNotContainsString('1,100', $row['output'], "$report on Day A");
        }

        // Day B: delivered, counted exactly once.
        $admin = $this->adminHome('03/02/2026');
        $this->assertFalse($admin['packages']->firstWhere('id', $package->id)->postponed_row);
        $this->assertEquals(1100, $admin['delivery_workers'][0]['total_amount']);
        $this->assertEquals(1, $admin['delivery_workers'][0]['total_pieces_count']);
        foreach ($this->reportRows($package, $dayB) as $report => $row) {
            $this->assertNotNull($row, "$report on Day B");
            $this->assertFalse($row['row']->postponed_row, "$report on Day B");
            $this->assertEquals(1100, $row['row']->paid_amount, "$report on Day B");
            $this->assertStringNotContainsString($message, $row['output'], "$report reason on Day B");
        }

        // A range covering both days still has one row and one amount.
        $admin = $this->adminHome('03/01/2026', [], '03/02/2026');
        $this->assertCount(1, $admin['packages']->where('id', $package->id));
        $this->assertEquals(1100, $admin['delivery_workers'][0]['total_amount']);
    }

    public function test_a_delivery_cannot_be_submitted_twice_or_restored()
    {
        $delivery = $this->delivery();
        $package = $this->package(['delivery_id' => $delivery->id]);
        $payload = ['total_cost' => 1100, 'delivered_pieces_count' => 1];

        $this->actingAs($delivery, 'delivery');
        $this->postJson("/delivery/shipments/{$package->id}/delivered", $payload)->assertOk();
        $this->postJson("/delivery/shipments/{$package->id}/delivered", $payload)->assertStatus(409);
        $this->postJson("/delivery/shipments/{$package->id}/restore", ['delivery_date' => today()->toDateString()])
            ->assertStatus(403);
    }

    public function test_driver_acts_only_on_own_shipments_and_partner_cancellations_stay_cancelled()
    {
        $owner = $this->delivery();
        $pending = $this->package(['delivery_id' => $owner->id]);
        $cancelled = $this->package(['delivery_id' => $owner->id, 'status' => '3', 'failure_reason' => 'refused']);
        $partner = $this->package(['delivery_id' => $owner->id, 'status' => '3', 'failure_reason' => 'cancelled_by_third_party']);
        $today = today()->toDateString();

        $this->actingAs($this->delivery(), 'delivery');
        $this->postJson("/delivery/shipments/{$pending->id}/delivered", ['total_cost' => 1, 'delivered_pieces_count' => 1])->assertStatus(403);
        $this->postJson("/delivery/shipments/{$pending->id}/failed", ['reason' => 'refused', 'cancel_total_cost' => 0])->assertStatus(403);
        $this->postJson("/delivery/shipments/{$cancelled->id}/restore", ['delivery_date' => $today])->assertStatus(403);

        $this->actingAs($owner, 'delivery');
        $this->postJson("/delivery/shipments/{$partner->id}/restore", ['delivery_date' => $today])->assertStatus(403);
        $this->postJson("/delivery/shipments/{$cancelled->id}/restore", ['delivery_date' => today()->subDay()->toDateString()])->assertStatus(422);
        $this->postJson("/delivery/shipments/{$cancelled->id}/restore", ['delivery_date' => $today])->assertOk();
    }

    public function test_history_is_not_overwritten_and_a_restored_shipment_gets_another_attempt()
    {
        Carbon::setTestNow('2026-03-10 09:00:00');
        $delivery = $this->delivery();
        $package = $this->package([
            'delivery_id' => $delivery->id, 'status' => '3', 'failure_reason' => 'too_many_attempts',
            'number_of_attempts' => 4, 'delivery_date' => '2026-03-09',
            'delivery_date_1' => '2026-03-07', 'delivery_date_2' => '2026-03-08',
        ]);
        $this->actingAs($delivery, 'delivery');

        $this->postJson("/delivery/shipments/{$package->id}/restore", ['delivery_date' => '2026-03-10'])->assertOk();
        $package->refresh();
        $this->assertSame(['2026-03-07', '2026-03-08', '2026-03-09'], [$package->delivery_date_1, $package->delivery_date_2, $package->delivery_date_3]);
        $this->assertSame(2, (int) $package->number_of_attempts);

        $this->postJson("/delivery/shipments/{$package->id}/failed", [
            'reason' => 'rescheduled', 'new_date' => '2026-03-11', 'cancel_total_cost' => 0,
        ])->assertOk();
        $package->refresh();
        $this->assertSame('5', (string) $package->status);
        $this->assertSame('2026-03-11', $package->delivery_date);
        // All three slots are full, so the oldest day is the one dropped.
        $this->assertSame(['2026-03-08', '2026-03-09', '2026-03-10'], [$package->delivery_date_1, $package->delivery_date_2, $package->delivery_date_3]);
    }

    /* ---------------------------------------------------------------- admin */

    public function test_quick_edit_without_a_date_change_is_not_a_postponement()
    {
        $package = $this->package();

        $this->quickEdit($package, ['location_text' => 'New street'])->assertOk();

        $package->refresh();
        $this->assertSame('New street', $package->location_text);
        $this->assertSame(0, (int) $package->number_of_attempts);
        $this->assertNull($package->failure_reason);
    }

    public function test_quick_edit_date_change_postpones_and_delivered_dates_are_locked()
    {
        $package = $this->package();
        $newDate = today()->addDays(3)->toDateString();

        $this->quickEdit($package, ['delivery_date' => $newDate])->assertOk();
        $package->refresh();
        $this->assertSame($newDate, $package->delivery_date);
        $this->assertSame(today()->toDateString(), $package->delivery_date_1);

        $delivered = $this->package(['status' => '1']);
        $this->quickEdit($delivered, ['delivery_date' => $newDate])->assertStatus(422);
        $this->assertSame('1', (string) $delivered->refresh()->status);
    }

    public function test_pulling_a_future_date_earlier_is_not_a_postponement()
    {
        Carbon::setTestNow('2026-03-10 09:00:00');
        $package = $this->package([
            'delivery_date' => '2026-03-18', 'delivery_date_1' => '2026-03-08',
            'number_of_attempts' => 1, 'failure_reason' => 'rescheduled',
        ]);

        $this->quickEdit($package, ['delivery_date' => '2026-03-10'])->assertOk();

        $package->refresh();
        $this->assertSame('2026-03-10', $package->delivery_date);
        $this->assertSame(1, (int) $package->number_of_attempts);
        $this->assertSame('2026-03-08', $package->delivery_date_1);
        $this->assertNull($package->delivery_date_2);
        $this->assertNull($this->adminHome('03/18/2026')['packages']->firstWhere('id', $package->id));
    }

    public function test_admin_restores_a_cancelled_package_by_date_or_status()
    {
        $byDate = $this->package(['status' => '3', 'failure_reason' => 'refused', 'paid_amount' => 100]);
        $this->quickEdit($byDate, ['delivery_date' => today()->addDay()->toDateString()])->assertOk();

        $byStatus = $this->package(['status' => '3', 'failure_reason' => 'refused', 'paid_amount' => 100]);
        $this->withSession(self::ADMIN)->post('/admin/update-package-status', ['package_id' => $byStatus->id, 'new_status' => 5])->assertOk();

        foreach ([$byDate, $byStatus] as $package) {
            $package->refresh();
            $this->assertSame('5', (string) $package->status);
            $this->assertSame('refused', $package->failure_reason);
            $this->assertEquals(0, $package->paid_amount);
        }
    }

    public function test_quick_edit_updates_original_customer_and_area_cost()
    {
        $old = $this->package(['status' => '1']);
        $current = $this->package(['customer_id' => $old->customer_id]);
        $area = $this->area(9000);

        $this->quickEdit($current, ['customer_phone' => '0999999999', 'area_id' => $area->id])->assertOk();

        $current->refresh();
        $this->assertSame($old->customer_id, $current->customer_id);
        $this->assertSame('0999999999', $current->Customer->phone_number);
        $this->assertSame('0999999999', $old->refresh()->Customer->phone_number);
        $this->assertSame(9000, (int) $current->delivery_cost);
    }

    public function test_admin_update_urls_require_a_login()
    {
        foreach (['update-package-status', 'update-package-delivery', 'update-package-delivery-info', 'confirm-package-received', 'update-package-shipments'] as $url) {
            $this->post('/admin/' . $url, ['package_id' => 1])->assertStatus(401);
        }
    }

    public function test_customer_filter_is_searched_and_paged()
    {
        for ($i = 0; $i < 35; $i++) {
            Customer::create(['name' => 'Paged customer', 'phone_number' => '07770000' . sprintf('%02d', $i)]);
        }

        $this->getJson('/admin/customers-search')->assertStatus(401);

        $this->withSession(self::ADMIN);
        $first = $this->getJson('/admin/customers-search?q=Paged')->assertOk();
        $this->assertCount(30, $first->json('results'));
        $this->assertTrue($first->json('pagination.more'));
        $second = $this->getJson('/admin/customers-search?q=Paged&page=2')->assertOk();
        $this->assertCount(5, $second->json('results'));
        $this->assertFalse($second->json('pagination.more'));
        $this->assertCount(1, $this->getJson('/admin/customers-search?q=0777000007')->json('results'));
        $this->assertCount(0, $this->getJson('/admin/customers-search?q=%25%25')->json('results'));
    }

    public function test_restore_tab_lists_only_todays_shipments()
    {
        $delivery = $this->delivery();
        $failed = ['delivery_id' => $delivery->id, 'status' => '3', 'failure_reason' => 'refused'];
        $today = $this->package($failed);
        $older = $this->package($failed + ['delivery_date' => today()->subDays(3)->toDateString()]);
        $movedToday = $this->package(['delivery_id' => $delivery->id, 'delivery_date' => today()->addDay()->toDateString(),
            'delivery_date_1' => today()->toDateString(), 'failure_reason' => 'rescheduled']);

        $listed = $this->actingAs($delivery, 'delivery')->get('/delivery/dashboard')->assertOk()->viewData('restorable');

        $this->assertEqualsCanonicalizing([$today->id, $movedToday->id], $listed->pluck('id')->all());
        $this->assertFalse($listed->contains('id', $older->id));
    }

    public function test_admin_page_and_driver_dashboard_render()
    {
        $delivery = $this->delivery();
        $this->package(['delivery_id' => $delivery->id]);
        $this->package(['delivery_id' => $delivery->id, 'status' => '3', 'failure_reason' => 'refused', 'paid_amount' => 100]);
        $this->package(['delivery_id' => $delivery->id, 'delivery_date' => today()->addDay()->toDateString(), 'delivery_date_1' => today()->toDateString()]);

        $this->actingAs($delivery, 'delivery')->get('/delivery/dashboard')->assertOk()->assertSee('btn-restore');
        $this->withSession(self::ADMIN)->get('/admin')->assertOk()->assertSee('مؤجلة إلى')->assertSee('من: ' . today()->toDateString());
    }

    /* -------------------------------------------------------------- helpers */

    /** Not rendered: the CRUDBooster layout can only be rendered once per process. */
    private function adminHome(string $from, array $filters = [], string $to = null): array
    {
        $request = Request::create('/admin', 'GET', ['datefilter' => $from . ' - ' . ($to ?: $from)] + $filters);
        $this->app->instance('request', $request);
        session(self::ADMIN);

        return app(AdminController::class)->getHome($request)->getData();
    }

    /** For every PDF, HTML and Excel report: the package's row and the text printed when "today" is $day. */
    private function reportRows(Package $package, string $day): array
    {
        $now = Carbon::getTestNow();
        Carbon::setTestNow($day . ' 12:00:00');

        $find = function ($rows) use ($package) {
            return $rows->first(function ($row) use ($package) {
                return ($row->id ?? null) === $package->id;
            });
        };
        $view = function (string $url) use ($find) {
            $response = $this->get($url)->assertOk();
            $row = $find($response->viewData('packages'));

            return $row ? ['row' => $row, 'output' => $response->getContent()] : null;
        };
        $excel = function ($export) use ($find) {
            $rows = $export->collection();
            $row = $find($rows);
            $output = $rows->map(function ($item) use ($export) {
                return implode('|', $export->map($item));
            })->implode("\n");

            return $row ? ['row' => $row, 'output' => $output] : null;
        };
        $app = $package->third_party_application_id;

        $result = [
            'delivery view' => $view('admin/export-delivery-report/' . $package->delivery_id),
            'seller view' => $view('admin/export-seller-report/' . $package->seller_id),
            'third party view' => $view("admin/export-third-party-report/$app/$day"),
            'delivery excel' => $excel(new DeliveryReportExport($package->delivery_id, 'd')),
            'seller excel' => $excel(new SellerReportExport($package->seller_id, 's')),
            'third party excel' => $excel(new ThirdPartyReportExport($app, 't', $day)),
        ];

        Carbon::setTestNow($now);

        return $result;
    }

    private function quickEdit(Package $package, array $changes)
    {
        $package->refresh();

        // What the modal submits: every field, prefilled, with the changes applied.
        return $this->withSession(self::ADMIN)->post('/admin/update-package-delivery-info', array_merge([
            'package_id' => $package->id,
            'delivery_date' => $package->delivery_date,
            'customer_name' => $package->Customer->name,
            'customer_phone' => $package->Customer->phone_number,
            'area_id' => $package->area_id,
            'package_cost' => (int) $package->package_cost,
            'location_text' => $package->location_text,
            'location_link' => $package->location_link,
            'paid_amount' => $package->paid_amount,
        ], $changes));
    }

    private function package(array $attributes = []): Package
    {
        $attributes = array_merge([
            'status' => '5',
            'delivery_date' => today()->toDateString(),
            'number_of_attempts' => 0,
            'location_text' => 'Old street',
            'description' => 'Test goods',
            'package_cost' => 1000,
            'delivery_cost' => 100,
            'pieces_count' => 1,
            'is_testing' => false,
        ], $attributes);

        $attributes['customer_id'] = $attributes['customer_id']
            ?? Customer::create(['name' => 'Customer', 'phone_number' => '0911111111'])->id;
        $attributes['seller_id'] = $attributes['seller_id']
            ?? Seller::create(['seller_name' => 'Seller', 'phone_number' => '0922222222'])->id;
        $attributes['area_id'] = $attributes['area_id'] ?? $this->area()->id;

        return Package::find(DB::table('packages')->insertGetId($attributes));
    }

    private function area(int $cost = 100): Area
    {
        return Area::find(DB::table('areas')->insertGetId(['name' => 'Area', 'delivery_cost' => $cost]));
    }

    private function delivery(): Delivery
    {
        return Delivery::create(['name' => 'Driver', 'phone_number' => '09' . random_int(10000000, 99999999)]);
    }

    private function thirdParty(): ThirdPartyApplication
    {
        return ThirdPartyApplication::find(DB::table('third_party_applications')->insertGetId([
            'app_name' => 'Partner', 'company_name' => 'Partner', 'contact_email' => 'p@example.test',
            'api_key' => Str::random(40), 'is_active' => 1, 'is_testing' => 0,
        ]));
    }
}
