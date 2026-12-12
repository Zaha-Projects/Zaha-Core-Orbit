<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\User;
use App\Modules\Movement\Models\Booking;
use App\Modules\Movement\Models\Driver;
use App\Modules\Movement\Models\Location;
use App\Modules\Movement\Models\MovementRequest;
use App\Modules\Movement\Models\MovementRequestLeg;
use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Models\TripStop;
use App\Modules\Movement\Models\Unavailability;
use App\Modules\Movement\Models\Vehicle;
use App\Modules\Movement\Models\VehicleType;
use App\Modules\Movement\Services\BookingService;
use App\Modules\Movement\Services\MovementRequestWorkflow;
use App\Modules\Movement\Services\TripExecutionService;
use App\Modules\Movement\Services\TripMergeService;
use App\Modules\Movement\Services\TripSchedulingService;
use App\Modules\Movement\Support\MovementTime;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Fictitious demo data for the end-user guide's screenshots (plan Revision 20). NOT for production.
 *
 * - Refuses unless APP_ENV is local or testing. Never called by DatabaseSeeder, rightDatabaseSeeder or any other
 *   seeder, and never part of docs/movement-deployment-runbook.md.
 * - Run after rightDatabaseSeeder and BranchSeeder, on a disposable database (docs/user-guide/tools/run.sh).
 * - Every name, phone number, plate and fleet number is invented (fleet numbers start with DEMO-, phones 0790000xxx).
 * - Built through the module's services, so times, seats, statuses and notifications are consistent. The services
 *   read the current time, so the seeder moves its own clock (Carbon::setTestNow) through 2026-12-10 … 2026-12-15 and
 *   ends at the guide's frozen moment: Tuesday 2026-12-15 09:00 Asia/Amman.
 *
 * Demo logins (password DEMO_PASSWORD): see USERS.
 */
class MovementDemoSeeder extends Seeder
{
    public const FROZEN_LOCAL = '2026-12-15 09:00';

    public const DEMO_PASSWORD = 'Demo@2026';

    /** key => [email, name, role] */
    public const USERS = [
        'employee' => ['employee@movement-demo.test', 'موظف تجريبي', 'staff'],
        'employee2' => ['employee2@movement-demo.test', 'موظفة تجريبية ثانية', 'staff'],
        'requester' => ['requester@movement-demo.test', 'مقدّم طلب تجريبي', 'relations_officer'],
        'supervisor' => ['supervisor@movement-demo.test', 'مشرف تجريبي', 'supervisor'],
        'manager' => ['manager@movement-demo.test', 'مدير الحركة التجريبي', 'movement_manager'],
        'driver' => ['driver@movement-demo.test', 'سائق تجريبي', 'movement_driver'],
        'driver2' => ['driver2@movement-demo.test', 'سائق تجريبي ثانٍ', 'movement_driver'],
        // Not linked to any driver record: used to show linking an account to a driver.
        'driver3' => ['driver3@movement-demo.test', 'سائق تجريبي ثالث', 'movement_driver'],
        'executive' => ['executive@movement-demo.test', 'مدير تنفيذي تجريبي', 'executive_manager'],
        'admin' => ['admin@movement-demo.test', 'مدير النظام التجريبي', 'super_admin'],
    ];

    /** @var array<string, User> */
    private array $u = [];

    /** @var array<string, Location> */
    private array $loc = [];

    /** @var array<string, Vehicle> */
    private array $veh = [];

    /** @var array<string, Driver> */
    private array $drv = [];

    /** @var array<string, Trip> */
    private array $trip = [];

    /** @var array<string, MovementRequest> */
    private array $req = [];

    public function run(): void
    {
        // The guard comes first: nothing is read or written before it.
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('MovementDemoSeeder runs only when APP_ENV is local or testing (plan Revision 20).');
        }

        try {
            $this->at('2026-12-10 10:00');
            $this->users();
            $this->locations();
            $this->fleet();
            $this->requests();
            $this->trips();
            $this->bookingsAndAllocations();
            $this->mergeAndCancel();
            $this->execution();
            $this->at(self::FROZEN_LOCAL);
        } finally {
            config(['movement.booking.mode' => env('MOVEMENT_BOOKING_MODE', 'auto_confirm')]);
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }
    }

    // ------------------------------------------------------------------ clock

    private function at(string $local): void
    {
        $utc = MovementTime::toUtc($local);
        Carbon::setTestNow(Carbon::instance($utc->toDateTime()));
        CarbonImmutable::setTestNow($utc);
    }

    private function utc(string $local): CarbonImmutable
    {
        return MovementTime::toUtc($local);
    }

    // ------------------------------------------------------------------ people

    private function users(): void
    {
        $branchId = Branch::query()->orderBy('id')->value('id');
        foreach (self::USERS as $key => [$email, $name, $role]) {
            $user = User::query()->updateOrCreate(['email' => $email], [
                'name' => $name,
                'phone' => '0790000'.str_pad((string) (array_search($key, array_keys(self::USERS), true) + 101), 3, '0', STR_PAD_LEFT),
                'branch_id' => $branchId,
                'status' => 'active',
                'password' => Hash::make(self::DEMO_PASSWORD),
            ]);
            $user->syncRoles([$role]);
            $this->u[$key] = $user->fresh();
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    // ------------------------------------------------------------------ places and fleet

    private function locations(): void
    {
        $places = [
            'hq' => ['المقر الرئيسي - عبدون', 'Head office - Abdoun', 'عبدون، عمّان', 31.9530000, 35.8830000],
            'hussein' => ['فرع جبل الحسين', 'Jabal Al-Hussein branch', 'جبل الحسين، عمّان', 31.9690000, 35.9170000],
            'marka' => ['فرع ماركا', 'Marka branch', 'ماركا الشمالية، عمّان', 31.9800000, 35.9850000],
            'sweileh' => ['فرع صويلح', 'Sweileh branch', 'صويلح، عمّان', 32.0250000, 35.8420000],
            'seventh' => ['الدوار السابع', '7th Circle', 'الدوار السابع، عمّان', 31.9590000, 35.8610000],
            'sports' => ['مدينة الحسين للشباب', 'Al-Hussein Youth City', 'المدينة الرياضية، عمّان', 31.9850000, 35.9050000],
            'airport' => ['مطار الملكة علياء الدولي', 'Queen Alia International Airport', 'طريق المطار', 31.7226000, 35.9932000],
            'zarqa' => ['فرع الزرقاء', 'Zarqa branch', 'وسط الزرقاء', 32.0630000, 36.0870000],
            'deadsea' => ['المخيم الصيفي - البحر الميت', 'Summer camp - Dead Sea', 'منطقة البحر الميت', 31.7200000, 35.5900000],
        ];
        foreach ($places as $key => [$ar, $en, $address, $lat, $lng]) {
            $this->loc[$key] = Location::query()->updateOrCreate(['name_ar' => $ar], [
                'name_en' => $en, 'address' => $address, 'latitude' => $lat, 'longitude' => $lng,
                'maps_url' => sprintf('https://www.google.com/maps?q=%.7f,%.7f', $lat, $lng), 'is_active' => true,
            ]);
        }
        // An archived saved location, to show restore.
        $old = Location::query()->updateOrCreate(['name_ar' => 'قاعة الفعاليات القديمة'], [
            'name_en' => 'Old events hall', 'address' => 'الشميساني، عمّان', 'latitude' => 31.9700000, 'longitude' => 35.8980000, 'is_active' => true,
        ]);
        $old->delete();
    }

    private function fleet(): void
    {
        $manager = $this->u['manager'];
        $type = fn (string $code) => VehicleType::query()->where('code', $code)->firstOrFail();
        VehicleType::query()->updateOrCreate(['code' => 'suv'], ['name_ar' => 'سيارة دفع رباعي', 'name_en' => 'SUV', 'size_class' => 'small', 'default_capacity' => 6, 'sort_order' => 50, 'is_active' => true]);
        $archived = VehicleType::query()->updateOrCreate(['code' => 'double_decker'], ['name_ar' => 'حافلة بطابقين', 'name_en' => 'Double-decker bus', 'size_class' => 'large', 'default_capacity' => 70, 'sort_order' => 60, 'is_active' => true]);
        $archived->delete();

        $vehicles = [
            'bus1' => ['DEMO-101', '00-10101', 'bus', 'مرسيدس', 'Tourismo', 2022, 45, Vehicle::STATUS_OPERATIONAL, null, 'hq'],
            'bus2' => ['DEMO-102', '00-10102', 'bus', 'فولفو', '9700', 2021, 45, Vehicle::STATUS_OPERATIONAL, null, 'hq'],
            'mini1' => ['DEMO-201', '00-20201', 'minibus', 'تويوتا', 'كوستر', 2023, 24, Vehicle::STATUS_OPERATIONAL, null, 'hq'],
            'mini2' => ['DEMO-202', '00-20202', 'minibus', 'تويوتا', 'كوستر', 2019, 24, Vehicle::STATUS_MAINTENANCE, 'صيانة دورية للمحرك والفرامل', 'marka'],
            'van1' => ['DEMO-301', '00-30301', 'van', 'هيونداي', 'H1', 2022, 12, Vehicle::STATUS_OPERATIONAL, null, 'hq'],
            'van2' => ['DEMO-302', '00-30302', 'van', 'هيونداي', 'H1', 2020, 12, Vehicle::STATUS_OPERATIONAL, null, 'hussein'],
            'van3' => ['DEMO-303', '00-30303', 'van', 'كيا', 'كرنفال', 2016, 12, Vehicle::STATUS_OUT_OF_SERVICE, 'حادث سير - بانتظار تقرير التأمين', 'zarqa'],
            'car1' => ['DEMO-401', '00-40401', 'car', 'تويوتا', 'كامري', 2023, 4, Vehicle::STATUS_OPERATIONAL, null, 'hq'],
            'car2' => ['DEMO-402', null, 'car', 'كيا', 'K5', 2024, 4, Vehicle::STATUS_PENDING_VERIFICATION, null, null],
        ];
        foreach ($vehicles as $key => [$fleet, $plate, $code, $make, $model, $year, $seats, $status, $reason, $home]) {
            $this->veh[$key] = Vehicle::query()->updateOrCreate(['fleet_number' => $fleet], [
                'plate_number' => $plate, 'vehicle_type_id' => $type($code)->id, 'manufacturer' => $make, 'model' => $model, 'model_year' => $year,
                'passenger_capacity' => $seats, 'operational_status' => $status, 'status_reason' => $reason,
                'status_changed_at' => $reason ? now() : null, 'status_changed_by' => $reason ? $manager->id : null,
                'home_location_id' => $home ? $this->loc[$home]->id : null,
            ]);
        }

        $drivers = [
            'd1' => ['سائق تجريبي', 'driver', 'DL-DEMO-0001', 'C', '2028-05-01', Driver::STATUS_ACTIVE],
            'd2' => ['سائق تجريبي ثانٍ', 'driver2', 'DL-DEMO-0002', 'C', '2027-01-04', Driver::STATUS_ACTIVE],
            'd3' => ['سائق احتياطي تجريبي', null, 'DL-DEMO-0003', 'B', '2026-11-30', Driver::STATUS_ACTIVE],
            'd4' => ['سائق مُجاز تجريبي', null, 'DL-DEMO-0004', 'C', '2027-08-15', Driver::STATUS_ACTIVE],
            'd5' => ['سائق قيد التحقق', null, null, null, null, Driver::STATUS_PENDING_VERIFICATION],
            'd6' => ['سائق رابع تجريبي', null, 'DL-DEMO-0006', 'C', '2027-09-01', Driver::STATUS_ACTIVE],
            'd7' => ['سائق خامس تجريبي', null, 'DL-DEMO-0007', 'C', '2028-01-01', Driver::STATUS_ACTIVE],
        ];
        $i = 1;
        foreach ($drivers as $key => [$name, $userKey, $licence, $category, $expires, $status]) {
            $this->drv[$key] = Driver::query()->updateOrCreate(['name' => $name], [
                'user_id' => $userKey ? $this->u[$userKey]->id : null, 'phone' => sprintf('07900002%02d', $i++),
                'licence_number' => $licence, 'licence_category' => $category, 'licence_expires_on' => $expires, 'employment_status' => $status,
            ]);
        }

        $windows = [
            ['vehicle_id' => $this->veh['mini2']->id, 'type' => Unavailability::TYPE_MAINTENANCE, 'starts_at' => $this->utc('2026-12-14 08:00'), 'ends_at' => $this->utc('2026-12-18 17:00'), 'reason' => 'صيانة دورية للمحرك والفرامل'],
            ['vehicle_id' => $this->veh['van2']->id, 'type' => Unavailability::TYPE_INSPECTION, 'starts_at' => $this->utc('2026-12-16 13:00'), 'ends_at' => $this->utc('2026-12-16 16:00'), 'reason' => 'الفحص الفني السنوي'],
            ['driver_id' => $this->drv['d4']->id, 'type' => Unavailability::TYPE_LEAVE, 'starts_at' => $this->utc('2026-12-15 00:00'), 'ends_at' => $this->utc('2026-12-18 00:00'), 'reason' => 'إجازة سنوية'],
        ];
        foreach ($windows as $window) {
            Unavailability::query()->create($window + ['created_by' => $manager->id]);
        }
    }

    // ------------------------------------------------------------------ requests

    /** @param array{0: string, 1: string, 2: int, 3: string}|null $return [from, to, pax, arrive local] */
    private function request(string $who, string $purpose, array $out, ?array $return = null, ?string $notes = null): MovementRequest
    {
        $leg = fn (array $l) => [
            'origin_location_id' => $this->loc[$l[0]]->id, 'destination_location_id' => $this->loc[$l[1]]->id,
            'passenger_count' => $l[2], 'travel_date' => substr($l[3], 0, 10), 'required_arrival_at' => $this->utc($l[3]),
        ];
        $legs = ['outbound' => $leg($out)] + ($return ? ['return' => $leg($return)] : []);

        return app(MovementRequestWorkflow::class)->create($this->u[$who], [
            'header' => [
                'trip_direction' => $return ? MovementRequest::DIRECTION_ROUND_TRIP : MovementRequest::DIRECTION_ONE_WAY,
                'purpose' => $purpose, 'notes' => $notes, 'branch_id' => $this->u[$who]->branch_id,
            ],
            'legs' => $legs,
        ], null);
    }

    private function requests(): void
    {
        $wf = app(MovementRequestWorkflow::class);
        $m = $this->u['manager'];

        $this->req['draft'] = $this->request('requester', 'نشاط توعوي لطلبة المدارس', ['hq', 'sports', 5, '2026-12-22 10:00']);
        $this->req['submitted'] = $this->request('supervisor', 'استقبال وفد زائر', ['hq', 'airport', 3, '2026-12-23 11:00'], ['airport', 'hq', 3, '2026-12-23 15:00']);
        $this->req['review'] = $this->request('requester', 'ورشة تدريبية في فرع الزرقاء', ['hussein', 'zarqa', 8, '2026-12-21 09:30']);
        $this->req['returned'] = $this->request('supervisor', 'زيارة ميدانية', ['marka', 'seventh', 6, '2026-12-22 12:00']);
        $this->req['approved'] = $this->request('requester', 'نقل متطوعين إلى المطار', ['hq', 'airport', 6, '2026-12-18 10:00'], ['airport', 'hq', 6, '2026-12-18 18:00']);
        $this->req['allocated'] = $this->request('requester', 'اجتماع تنسيقي في فرع ماركا', ['hq', 'marka', 4, '2026-12-15 12:00']);
        $this->req['partial'] = $this->request('supervisor', 'المخيم الصيفي - اليوم الأول', ['hq', 'deadsea', 10, '2026-12-19 09:30'], ['deadsea', 'hq', 10, '2026-12-19 17:30']);
        $this->req['rejected'] = $this->request('requester', 'زيارة خارج أوقات الدوام', ['hq', 'zarqa', 2, '2026-12-20 20:00']);
        $this->req['cancelled'] = $this->request('supervisor', 'حفل تكريم', ['sweileh', 'hq', 12, '2026-12-24 10:00']);
        $this->req['completed'] = $this->request('requester', 'نقل موظفين إلى فرع ماركا', ['hq', 'marka', 3, '2026-12-14 09:00']);

        foreach (['submitted', 'review', 'returned', 'approved', 'allocated', 'partial', 'rejected', 'cancelled', 'completed'] as $key) {
            $this->req[$key] = $wf->submit($this->req[$key], $this->req[$key]->requester);
        }
        $this->at('2026-12-10 12:00');
        foreach (['review', 'returned', 'approved', 'allocated', 'partial', 'rejected', 'completed'] as $key) {
            $this->req[$key] = $wf->startReview($this->req[$key], $m);
        }
        $wf->decide($this->req['returned'], $m, 'return', 'يرجى تحديد عدد الركاب بدقة وذكر نقطة التجمّع.');
        $wf->decide($this->req['rejected'], $m, 'reject', 'لا تتوفر مركبات خارج أوقات الدوام في هذا التاريخ.');
        foreach (['approved', 'allocated', 'partial', 'completed'] as $key) {
            $this->req[$key] = $wf->decide($this->req[$key], $m, 'approve', null);
        }
        $wf->cancel($this->req['cancelled'], $this->req['cancelled']->requester, 'تم إلغاء الحفل.');
    }

    // ------------------------------------------------------------------ trips

    /**
     * @param list<string> $stops location keys
     * @param list<int> $sections free-flow minutes per section
     */
    private function makeTrip(string $key, array $stops, string $departLocal, array $sections, ?string $vehicle, ?string $driver, string $status): Trip
    {
        $svc = app(TripSchedulingService::class);
        $m = $this->u['manager'];
        $trip = $svc->createDraft($m);
        foreach ($stops as $stop) {
            $svc->addStop($trip, $m, ['location_id' => $this->loc[$stop]->id]);
        }
        $trip = $trip->fresh();
        $ordered = $trip->stops()->get()->values();
        $running = [];
        foreach ($sections as $i => $minutes) {
            $running[$ordered[$i + 1]->id] = $minutes;
        }
        $trip = $svc->setTimetable($trip, $m, $running, [], ['type' => 'depart_at', 'at' => $this->utc($departLocal)]);
        if ($vehicle || $driver) {
            $trip = $svc->assign($trip, $m, $vehicle ? $this->veh[$vehicle]->id : null, $driver ? $this->drv[$driver]->id : null);
        }
        if (in_array($status, [Trip::STATUS_SCHEDULED, Trip::STATUS_PUBLISHED], true)) {
            $trip = $svc->schedule($trip, $m);
        }
        if ($status === Trip::STATUS_PUBLISHED) {
            $trip = $svc->publish($trip, $m);
        }

        return $this->trip[$key] = $trip->fresh();
    }

    private function trips(): void
    {
        $this->at('2026-12-11 10:00');
        // Yesterday's trip (completed later in execution()). Request bookings are allocated before publishing.
        $this->makeTrip('completed', ['hq', 'hussein', 'marka'], '2026-12-14 08:00', [25, 20], 'bus1', 'd1', Trip::STATUS_SCHEDULED);
        $this->makeTrip('running', ['hq', 'sweileh', 'seventh'], '2026-12-15 08:30', [30, 20], 'mini1', 'd2', Trip::STATUS_PUBLISHED);
        $this->makeTrip('late', ['hq', 'sports'], '2026-12-15 08:45', [20], 'van1', 'd6', Trip::STATUS_PUBLISHED);
        $this->makeTrip('main', ['hq', 'hussein', 'marka'], '2026-12-15 11:00', [25, 20], 'bus2', 'd1', Trip::STATUS_SCHEDULED);
        $this->makeTrip('back', ['marka', 'hussein', 'hq'], '2026-12-15 15:00', [20, 25], 'bus2', 'd1', Trip::STATUS_PUBLISHED);
        $this->makeTrip('full', ['hq', 'airport'], '2026-12-16 07:30', [45], 'van2', 'd7', Trip::STATUS_PUBLISHED);
        $this->makeTrip('closed', ['hq', 'zarqa'], '2026-12-16 10:00', [40], 'car1', 'd7', Trip::STATUS_PUBLISHED);
        $this->makeTrip('cancelled', ['hq', 'marka'], '2026-12-16 15:00', [25], 'van1', 'd6', Trip::STATUS_PUBLISHED);
        $this->makeTrip('approval', ['hq', 'sweileh', 'sports'], '2026-12-17 09:00', [30, 25], 'bus1', 'd6', Trip::STATUS_PUBLISHED);
        $this->makeTrip('scheduled', ['marka', 'hq'], '2026-12-17 14:00', [25], 'mini1', 'd2', Trip::STATUS_SCHEDULED);
        $this->makeTrip('draft', ['hq', 'airport'], '2026-12-18 08:30', [45], null, null, Trip::STATUS_DRAFT);
        $this->makeTrip('target', ['hq', 'hussein', 'marka'], '2026-12-18 08:00', [25, 20], 'bus2', 'd1', Trip::STATUS_PUBLISHED);
        $this->makeTrip('source', ['hq', 'marka'], '2026-12-18 08:20', [40], 'van1', 'd6', Trip::STATUS_PUBLISHED);
        $this->makeTrip('outbound', ['hq', 'deadsea'], '2026-12-19 08:00', [60], 'bus1', 'd6', Trip::STATUS_SCHEDULED);
        $this->makeTrip('return', ['deadsea', 'hq'], '2026-12-19 16:00', [60], 'bus1', 'd6', Trip::STATUS_SCHEDULED);
        $this->makeTrip('conflict', ['hq', 'sweileh'], '2026-12-15 11:15', [30], null, null, Trip::STATUS_DRAFT);
        $this->makeTrip('zarqa', ['hq', 'zarqa'], '2026-12-20 09:00', [40], 'mini1', 'd2', Trip::STATUS_PUBLISHED);
        $this->makeTrip('mergeTarget', ['hq', 'sports'], '2026-12-20 10:00', [20], 'bus1', 'd7', Trip::STATUS_PUBLISHED);
        $this->makeTrip('mergeSource', ['hq', 'sports'], '2026-12-20 10:30', [20], 'car1', 'd6', Trip::STATUS_PUBLISHED);

        $svc = app(TripSchedulingService::class);
        $svc->pair($this->trip['outbound'], $this->trip['return'], $this->u['manager'], true);
        // Booking closes manually at 08:30 today, so at 09:00 the trip shows "booking closed".
        $svc->setBookingClose($this->trip['closed'], $this->u['manager'], $this->utc('2026-12-15 08:30'));
    }

    private function stop(string $trip, int $sequence): TripStop
    {
        return $this->trip[$trip]->stops()->where('sequence', $sequence)->firstOrFail();
    }

    private function join(string $trip, string $who, int $from, int $to, int $pax): Booking
    {
        return app(BookingService::class)->join($this->trip[$trip]->fresh(), $this->u[$who], [
            'pickup_stop_id' => $this->stop($trip, $from)->id, 'dropoff_stop_id' => $this->stop($trip, $to)->id, 'passenger_count' => $pax,
        ]);
    }

    private function allocate(string $request, string $legType, string $trip, int $from, int $to, int $pax): Booking
    {
        $leg = $this->req[$request]->legs()->where('leg_type', $legType)->firstOrFail();

        return app(TripSchedulingService::class)->allocateRequestLeg($leg, $this->trip[$trip]->fresh(), $this->stop($trip, $from), $this->stop($trip, $to), $pax, $this->u['manager']);
    }

    private function bookingsAndAllocations(): void
    {
        $svc = app(TripSchedulingService::class);
        $m = $this->u['manager'];
        $this->at('2026-12-11 12:00');

        $this->allocate('completed', MovementRequestLeg::TYPE_OUTBOUND, 'completed', 1, 3, 3);
        $this->allocate('allocated', MovementRequestLeg::TYPE_OUTBOUND, 'main', 1, 3, 4);
        $this->allocate('partial', MovementRequestLeg::TYPE_OUTBOUND, 'outbound', 1, 2, 10);
        foreach (['completed', 'main', 'outbound', 'return'] as $key) {
            $this->trip[$key] = $svc->publish($this->trip[$key]->fresh(), $m);
        }

        $this->at('2026-12-12 09:00');
        $this->join('completed', 'employee', 1, 3, 2);
        $this->join('completed', 'employee2', 1, 2, 1);
        $this->join('running', 'supervisor', 1, 3, 2);
        $this->join('running', 'employee2', 2, 3, 1);
        $this->join('late', 'requester', 1, 2, 3);
        $this->join('main', 'employee2', 1, 2, 2);
        $this->join('main', 'executive', 2, 3, 1);
        $this->join('back', 'employee2', 1, 3, 1);
        foreach (['employee2' => 4, 'supervisor' => 4, 'executive' => 4] as $who => $pax) {
            $this->join('full', $who, 1, 2, $pax);
        }
        $this->join('closed', 'supervisor', 1, 2, 2);
        $this->join('cancelled', 'employee', 1, 2, 2);
        $this->join('source', 'employee', 1, 2, 2);
        $this->join('source', 'supervisor', 1, 2, 3);
        $this->join('mergeSource', 'employee2', 1, 2, 2);
        $this->join('zarqa', 'requester', 1, 2, 2);
        $this->join('outbound', 'employee', 1, 2, 1);

        // A booking the employee cancelled themselves.
        $own = $this->join('target', 'employee2', 1, 3, 1);
        app(BookingService::class)->cancel($own, $this->u['employee2'], false, null);

        // manager_approval mode for one trip's joins: two pending, one confirmed, one rejected.
        config(['movement.booking.mode' => 'manager_approval']);
        $this->join('approval', 'employee2', 1, 3, 2);
        $this->join('approval', 'requester', 1, 2, 1);
        $confirmed = $this->join('approval', 'executive', 2, 3, 1);
        $rejected = $this->join('approval', 'supervisor', 1, 3, 4);
        config(['movement.booking.mode' => 'auto_confirm']);
        app(BookingService::class)->confirm($confirmed, $m);
        app(BookingService::class)->reject($rejected, $m, 'المقاعد محجوزة لوفد رسمي في هذه الرحلة.');

        // A walk-in booking by the manager.
        app(BookingService::class)->createForOthers($this->trip['main']->fresh(), $m, [
            'walk_in' => true, 'pickup_stop_id' => $this->stop('main', 2)->id, 'dropoff_stop_id' => $this->stop('main', 3)->id,
            'passenger_count' => 2, 'notes' => 'ضيفان من جمعية شريكة',
        ]);
    }

    private function mergeAndCancel(): void
    {
        $m = $this->u['manager'];
        $this->at('2026-12-13 10:00');
        $merges = app(TripMergeService::class);
        $target = $this->trip['target']->fresh();
        $preview = $merges->preview($target, [$this->trip['source']->id], $m);
        $merges->merge($target, [$this->trip['source']->id], $m, 'رحلتان متقاربتان على المسار نفسه؛ دمجهما يوفّر مركبة.', $preview['version']);

        app(TripSchedulingService::class)->cancel($this->trip['cancelled']->fresh(), $m, 'تأجيل النشاط إلى الأسبوع القادم.');
    }

    // ------------------------------------------------------------------ execution

    private function execution(): void
    {
        $exec = app(TripExecutionService::class);
        $m = $this->u['manager'];

        // Yesterday: completed, with one no-show.
        $trip = $this->trip['completed'];
        $this->at('2026-12-14 08:02');
        $exec->recordDeparture($trip->fresh(), $this->stop('completed', 1), $m);
        $noShow = Booking::query()->where('movement_trip_id', $trip->id)->where('booked_by_user_id', $this->u['employee2']->id)->firstOrFail();
        $exec->recordNoShow($noShow, $m);
        $this->at('2026-12-14 08:28');
        $exec->recordArrival($trip->fresh(), $this->stop('completed', 2), $m);
        $this->at('2026-12-14 08:34');
        $exec->recordDeparture($trip->fresh(), $this->stop('completed', 2), $m);
        $this->at('2026-12-14 08:57');
        $exec->recordArrival($trip->fresh(), $this->stop('completed', 3), $m);

        // Today: running (departed, first stop reached); the late trip has no departure recorded.
        $running = $this->trip['running'];
        $this->at('2026-12-15 08:33');
        $exec->recordDeparture($running->fresh(), $this->stop('running', 1), $m);
        $this->at('2026-12-15 08:58');
        $exec->recordArrival($running->fresh(), $this->stop('running', 2), $m);
    }
}
