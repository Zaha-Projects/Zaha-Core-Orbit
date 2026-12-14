<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\User;
use App\Modules\Events\Models\Bazaar;
use App\Modules\Events\Models\CommunityOrganization;
use App\Modules\Events\Models\EventSubjectTypes;
use App\Modules\Events\Models\ExecutionNeedType;
use App\Modules\Events\Models\RamadanIftar;
use App\Modules\Events\Models\RamadanPeriod;
use App\Modules\Events\Models\SubjectExecutionNeed;
use App\Modules\Events\Models\SubjectTargetGroup;
use App\Modules\Events\Models\TargetGroup;
use App\Modules\Events\Support\BazaarExecutionNeeds;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Demo data for the bazaars & Ramadan iftars user guide (docs/events-user-guide).
 *
 * Local/testing only. Builds on RamadanIftarDemoSeeder (nine iftars in branch 23, one per lifecycle state) with the
 * 2027 Ramadan period active, and adds bazaars in branch 23 for every bazaar state, dated in the current month so the
 * default monthly list shows them. Every guide account (`<key>@events-demo.test`) uses the password Demo@2026.
 */
class EventsGuideDemoSeeder extends Seeder
{
    public const PASSWORD = 'Demo@2026';
    public const BRANCH_ID = 23;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('EventsGuideDemoSeeder runs only in the local or testing environment.');
        }
        $branch = Branch::query()->find(self::BRANCH_ID);
        if (! $branch) throw new RuntimeException('The guide demo requires branch_id = 23 (BranchSeeder).');

        $this->activateRamadan2027();
        $this->call([RamadanIftarStagingSeeder::class]);

        $users = $this->users($branch);
        $this->changeableIftar();
        $this->bazaars($branch, $users);
    }

    /** The guide shows the coming Ramadan (1448 AH): 2027-02-08 to 2027-03-09, confirmed and active. */
    /**
     * An approved iftar that has not started and has no newer version, so the change-request use case has a source:
     * the demo set's only such iftar (DEMO-RAMADAN-04) already has a second version. Copies its plan and approval.
     */
    private function changeableIftar(): void
    {
        $title = '[DEMO-EVENTS] إفطار قابل لطلب تعديل';
        if (RamadanIftar::query()->where('title', $title)->exists()) {
            return;
        }
        $source = RamadanIftar::query()->where('title', '[DEMO-RAMADAN-04] إفطار الأسرة الداعمة')->firstOrFail();
        $copy = $source->replicate();
        $copy->title = $title;
        $copy->planned_date = $source->planned_date->copy()->addDays(10);
        $copy->save();
    }

    private function activateRamadan2027(): void
    {
        $period = RamadanPeriod::query()->firstOrCreate(
            ['year' => 2027],
            ['hijri_year' => 1448, 'start_date' => '2027-02-08', 'end_date' => '2027-03-09', 'is_active' => false, 'is_confirmed' => true]
        );
        $period->activate();
    }

    /**
     * Guide accounts. The Ramadan demo accounts (created by RamadanIftarDemoSeeder and owning the demo iftars) get the
     * guide password and a guide address alias is not needed: capture logs in with their own e-mails.
     */
    private function users(Branch $branch): array
    {
        foreach (['relations_officer', 'supervisor', 'branch_coordinator', 'relations_manager', 'executive_manager'] as $role) {
            User::query()->where('email', "ramadan.demo.{$role}@zaha.invalid")->update(['password' => Hash::make(self::PASSWORD)]);
        }
        $users = [
            'relations' => User::query()->where('email', 'ramadan.demo.relations_officer@zaha.invalid')->firstOrFail(),
            'supervisor' => User::query()->where('email', 'ramadan.demo.supervisor@zaha.invalid')->firstOrFail(),
        ];
        foreach ([
            'followup' => ['مسؤول متابعة تجريبي', 'followup_officer'],
            'manager2' => ['مدير علاقات جديد تجريبي', 'relations_manager'],
            'admin' => ['مدير نظام تجريبي', 'super_admin'],
        ] as $key => [$name, $role]) {
            $user = User::query()->updateOrCreate(
                ['email' => "{$key}@events-demo.test"],
                ['name' => $name, 'branch_id' => $role === 'super_admin' ? null : $branch->id, 'status' => 'active', 'password' => Hash::make(self::PASSWORD)]
            );
            $user->syncRoles([$role]);
            if ($role === 'followup_officer' && method_exists($user, 'assignedBranches')) $user->assignedBranches()->sync([$branch->id]);
            $users[$key] = $user;
        }

        return $users;
    }

    private function bazaars(Branch $branch, array $users): void
    {
        $month = now()->startOfMonth();
        $organization = CommunityOrganization::query()->updateOrCreate(
            ['branch_id' => $branch->id, 'name' => 'جمعية سيدات الحي (تجريبي)'],
            ['contact_name' => 'ضابطة ارتباط تجريبية', 'contact_phone' => '0791111123', 'location_name' => $branch->name, 'is_active' => true]
        );
        $scenarios = [
            ['name' => 'بازار الأسر المنتجة (تجريبي)', 'day' => 20, 'status' => Bazaar::STATUS_DRAFT],
            ['name' => 'بازار الشتاء (تجريبي)', 'day' => 22, 'status' => Bazaar::STATUS_SUBMITTED],
            ['name' => 'بازار الكتب المستعملة (تجريبي)', 'day' => 26, 'status' => Bazaar::STATUS_APPROVED],
            ['name' => 'بازار الحرف اليدوية (تجريبي)', 'day' => 10, 'status' => Bazaar::STATUS_EXECUTING, 'discount' => true],
            ['name' => 'بازار التراث (تجريبي)', 'day' => 6, 'status' => Bazaar::STATUS_POST_EXECUTION],
            ['name' => 'بازار المونة البيتية (تجريبي)', 'day' => 4, 'status' => Bazaar::STATUS_VERIFIED],
            ['name' => 'بازار الخريف (تجريبي)', 'day' => 2, 'status' => Bazaar::STATUS_COMPLETED],
        ];
        $executed = [Bazaar::STATUS_EXECUTING, Bazaar::STATUS_POST_EXECUTION, Bazaar::STATUS_VERIFIED, Bazaar::STATUS_COMPLETED];

        foreach ($scenarios as $i => $s) {
            $date = $month->copy()->addDays($s['day'] - 1);
            $reached = fn (string $status) => array_search($s['status'], Bazaar::STATUSES, true) >= array_search($status, Bazaar::STATUSES, true)
                && $s['status'] !== Bazaar::STATUS_RETURNED && $s['status'] !== Bazaar::STATUS_REJECTED;
            $isExecuted = in_array($s['status'], $executed, true);
            $bazaar = Bazaar::query()->updateOrCreate(['branch_id' => $branch->id, 'name' => $s['name']], [
                'relations_officer_id' => $users['relations']->id, 'bazaar_date' => $date->toDateString(),
                'starts_at' => '16:00', 'ends_at' => '21:00', 'day_count' => 1,
                'location_type' => $i % 3 === 2 ? 'outside' : 'inside', 'location_name' => $i % 3 === 2 ? 'حديقة الحي' : $branch->name,
                'location_details' => $i % 3 === 2 ? 'المدخل الشمالي للحديقة' : null, 'map_url' => $i % 3 === 2 ? 'https://maps.google.com/?q=31.95,35.91' : null,
                'invitation_type' => 'public', 'private_audience' => null, 'planned_table_count' => 3,
                'status' => $s['status'],
                'submitted_at' => $s['status'] !== Bazaar::STATUS_DRAFT ? $date->copy()->subDays(10) : null,
                'approved_by' => $reached(Bazaar::STATUS_APPROVED) ? $users['supervisor']->id : null,
                'approved_at' => $reached(Bazaar::STATUS_APPROVED) ? $date->copy()->subDays(8) : null,
                'execution_started_at' => $isExecuted ? $date : null,
                'post_execution_submitted_at' => in_array($s['status'], [Bazaar::STATUS_POST_EXECUTION, Bazaar::STATUS_VERIFIED, Bazaar::STATUS_COMPLETED], true) ? $date->copy()->addDay() : null,
                'verified_by' => in_array($s['status'], [Bazaar::STATUS_VERIFIED, Bazaar::STATUS_COMPLETED], true) ? $users['followup']->id : null,
                'verified_at' => in_array($s['status'], [Bazaar::STATUS_VERIFIED, Bazaar::STATUS_COMPLETED], true) ? $date->copy()->addDays(2) : null,
                'verification_note' => in_array($s['status'], [Bazaar::STATUS_VERIFIED, Bazaar::STATUS_COMPLETED], true) ? 'الطاولات مطابقة للخطة والتحصيل مكتمل.' : null,
                'closed_at' => $s['status'] === Bazaar::STATUS_COMPLETED ? $date->copy()->addDays(3) : null,
                'closed_by' => $s['status'] === Bazaar::STATUS_COMPLETED ? $users['supervisor']->id : null,
            ]);
            $this->planning($bazaar, $users, $organization, $isExecuted, $s['discount'] ?? false);
        }
    }

    private function planning(Bazaar $bazaar, array $users, CommunityOrganization $organization, bool $executed, bool $discount): void
    {
        $bazaar->tables()->each(fn ($table) => $table->discounts()->delete());
        $bazaar->tables()->delete();
        $tables = [
            ['rental_type' => 'individual', 'renter_entity_type' => 'individual', 'tenant_name' => 'سلمى أحمد', 'tenant_phone' => '0791000001', 'planned_material_description' => 'مطرزات يدوية', 'planned_rental_amount' => 15],
            ['rental_type' => 'individual', 'renter_entity_type' => 'individual', 'tenant_name' => 'محمود خالد', 'tenant_phone' => '0791000002', 'planned_material_description' => 'حلويات منزلية', 'planned_rental_amount' => 15],
            ['rental_type' => 'organization', 'renter_entity_type' => 'association', 'community_organization_id' => $organization->id, 'planned_material_description' => 'منتجات الجمعية', 'planned_rental_amount' => 25],
        ];
        foreach ($tables as $n => $row) {
            $table = $bazaar->tables()->create($row + ['table_number' => $n + 1, 'liaison_user_id' => $users['relations']->id]);
            if (! $executed) continue;
            $table->update([
                'was_booked' => $n < 2 || ! $discount, 'actual_renter_matches' => true, 'material_matches' => $n !== 1,
                'material_mismatch_note' => $n === 1 ? 'عرض المستأجر مخللات بدل الحلويات.' : null,
                'actual_material_description' => $n === 1 ? 'مخللات منزلية' : $row['planned_material_description'],
                'amount_due' => $row['planned_rental_amount'], 'is_paid' => true, 'amount_paid' => $row['planned_rental_amount'], 'payment_status' => 'paid',
            ]);
            if ($discount && $n === 0) {
                $table->update(['is_paid' => false, 'amount_paid' => 0, 'payment_status' => 'unpaid']);
                $table->discounts()->create([
                    'original_amount' => $row['planned_rental_amount'], 'discount_type' => 'percentage', 'discount_value' => 50,
                    'reason' => 'المستأجرة من الأسر المستفيدة من برامج المركز.', 'status' => 'pending',
                    'requested_by' => $users['relations']->id, 'requested_at' => now(),
                ]);
            }
        }
        $bazaar->update(['actual_occupied_table_count' => $executed ? $bazaar->tables()->where('was_booked', true)->count() : null]);

        SubjectTargetGroup::query()->where('subject_type', EventSubjectTypes::BAZAAR)->where('subject_id', $bazaar->id)->delete();
        foreach (TargetGroup::query()->active()->forBazaars()->where('is_other', false)->orderBy('sort_order')->limit(2)->get() as $group) {
            SubjectTargetGroup::query()->create(['subject_type' => EventSubjectTypes::BAZAAR, 'subject_id' => $bazaar->id, 'target_group_id' => $group->id]);
        }

        foreach ($bazaar->executionTeams()->get() as $team) { $team->members()->delete(); $team->delete(); }
        $team = $bazaar->executionTeams()->create(['subject_type' => EventSubjectTypes::BAZAAR, 'name' => 'فريق التنظيم', 'planned_members_count' => 2]);
        $team->members()->create(['member_name' => 'ريم سعيد', 'role_desc' => 'استقبال المستأجرين']);
        $team->members()->create(['member_name' => 'علي حسن', 'role_desc' => 'ترتيب الطاولات']);

        $bazaar->executionNeeds()->delete();
        $types = ExecutionNeedType::query()->canonical()->availableFor(EventSubjectTypes::BAZAAR)->where('code', '!=', 'execution_team')->get();
        foreach ($types->filter(fn ($type) => $type->isMandatoryForBazaar() || in_array($type->code, [BazaarExecutionNeeds::INVITATIONS, 'media_coverage'], true)) as $type) {
            $row = $type->code === BazaarExecutionNeeds::INVITATIONS
                ? ['invitation_type' => 'electronic', 'distribution_channels' => ['whatsapp', 'facebook'], 'electronic_template' => 'تصميم موحد']
                : ['planned_details' => 'تفاصيل الاحتياج: '.$type->name];
            SubjectExecutionNeed::query()->create([
                'subject_type' => EventSubjectTypes::BAZAAR, 'subject_id' => $bazaar->id, 'execution_need_type_id' => $type->id, 'is_required' => true,
                'availability' => BazaarExecutionNeeds::availabilityFor($type->code, null),
                'planned_details' => BazaarExecutionNeeds::storageValue($type, $row),
                'status' => $executed ? 'completed' : SubjectExecutionNeed::STATUS_PENDING,
            ]);
        }
    }
}
