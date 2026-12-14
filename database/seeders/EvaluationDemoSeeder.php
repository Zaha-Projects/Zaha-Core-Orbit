<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\EvaluationForm;
use App\Models\User;
use App\Modules\Evaluation\Services\PostExecutionEvaluationService;
use App\Modules\Evaluation\Services\PreEvaluationService;
use App\Modules\Events\Models\AgendaEvent;
use App\Modules\Events\Models\EventGoal;
use App\Modules\Events\Models\MonthlyActivity;
use App\Modules\Events\Models\TargetGroup;
use App\Services\ActivityEvaluationService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Demo data for the evaluation & follow-up user guide screenshots
 * (docs/evaluation-user-guide). Never called by another seeder; refuses to run
 * outside local/testing. Demo users: <key>@evaluation-demo.test / Demo@2026.
 *
 * Records are placed around the run date: executed activities earlier in the
 * current month, approved (pre-evaluation) activities later in the month.
 */
class EvaluationDemoSeeder extends Seeder
{
    public const PASSWORD = 'Demo@2026';

    private array $users = [];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('EvaluationDemoSeeder runs only with APP_ENV=local or testing.');
        }

        $branches = Branch::query()->orderBy('id')->take(4)->get();
        if ($branches->count() < 4) {
            throw new RuntimeException('EvaluationDemoSeeder needs at least four branches (run BranchSeeder first).');
        }
        [$main, $second, $third, $fourth] = $branches->all();

        $this->users = [
            'followup' => $this->user('followup', 'مسؤول متابعة تجريبي', 'followup_officer', $main, [$main->id]),
            'evaluator' => $this->user('evaluator', 'مسؤول تقييم تجريبي', 'evaluation_officer', null),
            'viewer' => $this->user('viewer', 'عارض تقييم تجريبي', 'evaluation_followup_viewer', null),
            'relations' => $this->user('relations', 'مسؤول علاقات تجريبي', 'relations_officer', $main, [$main->id]),
            'manager' => $this->user('manager', 'مدير علاقات تجريبي', 'relations_manager', null),
            'admin' => $this->user('admin', 'مدير نظام تجريبي', 'super_admin', null),
        ];
        foreach ([$second, $third, $fourth] as $i => $branch) {
            $this->users['relations'.($i + 2)] = $this->user('relations'.($i + 2), 'مسؤول علاقات تجريبي '.($i + 2), 'relations_officer', $branch, [$branch->id]);
        }

        $groups = TargetGroup::query()->active()->forMonthlyActivities()->orderBy('id')->pluck('id')->values();
        $start = now()->startOfMonth();
        $day = fn (int $d) => $start->copy()->addDays($d - 1);

        $agenda = AgendaEvent::query()->create([
            'event_name' => 'اليوم العالمي للبيئة (تجريبي)', 'event_date' => $day(4)->toDateString(),
            'month' => $day(4)->month, 'day' => $day(4)->day, 'status' => 'published', 'created_by' => $this->users['manager']->id,
        ]);
        $agenda2 = AgendaEvent::query()->create([
            'event_name' => 'يوم الصحة المجتمعية (تجريبي)', 'event_date' => $day(6)->toDateString(),
            'month' => $day(6)->month, 'day' => $day(6)->day, 'status' => 'published', 'created_by' => $this->users['manager']->id,
        ]);

        // ---------------------------------------------------------------- main branch
        // Approved, awaiting pre-evaluation.
        $paint = $this->activity($main, 'ورشة الرسم للأطفال', $day(18), [
            'status' => 'approved', 'lifecycle_status' => 'Approved', 'expected_attendance_from' => 30, 'expected_attendance_to' => 40,
            'needs_volunteers' => true, 'needs_media_coverage' => true,
        ], ['needs_transport' => true, 'transport' => ['vehicles_count' => 1], 'media_coverage' => ['types' => ['photography']]], [$groups[0]], volunteers: 6, supplies: ['ألوان مائية', 'لوحات رسم']);
        $poetry = $this->activity($main, 'أمسية شعرية للشباب', $day(20), [
            'status' => 'approved', 'lifecycle_status' => 'Approved', 'expected_attendance_from' => 50, 'needs_media_coverage' => true,
        ], ['needs_invitations' => true], [$groups[1]]);
        // Approved and already pre-evaluated.
        $books = $this->activity($main, 'معرض الكتاب المدرسي', $day(22), [
            'status' => 'approved', 'lifecycle_status' => 'Approved', 'expected_attendance_from' => 80, 'needs_volunteers' => true,
        ], [], [$groups[0], $groups[1]], volunteers: 10);
        $this->preEvaluate($books, ['volunteers' => '1'], 'suitable', 'very_suitable', 'الخطة واضحة، وعدد المتطوعين مناسب لمساحة المعرض.');

        // Executed, post-execution approved, verification pending.
        $health = $this->executed($main, 'يوم صحي مجتمعي', $day(8), $day(8), 60, 52, $agenda2, [$groups[5], $groups[3]]);
        app(ActivityEvaluationService::class)->synchronizeVerificationFields($health);

        // Executed and verified, ready for the post-execution evaluation.
        $quran = $this->executed($main, 'مسابقة حفظ القرآن الكريم', $day(6), $day(7), 40, 46, null, [$groups[0], $groups[1]], volunteers: 4);
        $this->verifyAll($quran);
        $this->preEvaluate($quran, [], 'very_suitable', 'very_suitable');

        // Evaluated.
        $clean = $this->executed($main, 'حملة النظافة البيئية', $day(3), $day(4), 70, 75, $agenda, [$groups[1], $groups[5]], volunteers: 15, supplies: ['أكياس', 'قفازات']);
        $this->preEvaluate($clean, [], 'very_suitable', 'very_suitable');
        $this->evaluate($clean, 9, ['service_recipients' => 92, 'employees' => 88, 'partners' => 85], 75, 70, 'as_planned', 'as_planned', 85, 'تفاعل كبير من الأهالي وطلب تكرار الحملة.');
        $chess = $this->executed($main, 'بطولة الشطرنج المفتوحة', $day(9), $day(9), 32, 30, null, [$groups[1]]);
        $this->preEvaluate($chess, [], 'suitable', 'suitable');
        $this->evaluate($chess, 8.5, ['service_recipients' => 87, 'employees' => 80], 30, 27, 'as_planned', 'partial', 70);

        // ---------------------------------------------------------------- other branches (scorecard ranking)
        $b2a = $this->executed($second, 'ندوة التوعية المرورية', $day(5), $day(5), 60, 41, null, [$groups[1]]);
        $this->preEvaluate($b2a, ['media_coverage' => '1'], 'suitable', 'average');
        $this->evaluate($b2a, 7, ['service_recipients' => 78, 'employees' => 70], 41, 30, 'changed_approved', 'partial', 55);
        $b2b = $this->executed($second, 'نادي القراءة الشهري', $day(10), $day(12), 25, 22, null, [$groups[2]]);
        $this->evaluate($b2b, 7.5, ['service_recipients' => 81, 'employees' => 75], 22, 20, 'as_planned', 'as_planned', 60);

        $b3 = $this->executed($third, 'ورشة الحرف اليدوية', $day(7), $day(9), 40, 18, null, [$groups[3]], location: 'outside_center');
        $this->evaluate($b3, 5.5, ['service_recipients' => 64, 'employees' => 60], 18, 11, 'changed', 'different', 35);

        $b4 = $this->executed($fourth, 'مخيم الرياضة الصيفي', $day(2), $day(2), 90, 95, null, [$groups[0], $groups[1], $groups[6]], volunteers: 8);
        $this->preEvaluate($b4, [], 'very_suitable', 'suitable');
        $this->evaluate($b4, 8, ['service_recipients' => 90, 'employees' => 82, 'partners' => 80], 95, 85, 'as_planned', 'as_planned', 75);

        // Pre-evaluation notifications for the approved activities, as on final approval.
        foreach ([$paint, $poetry] as $activity) {
            app(PreEvaluationService::class)->notifyEvaluationOfficers($activity->fresh());
        }
    }

    private function user(string $key, string $name, string $role, ?Branch $branch, array $assigned = []): User
    {
        $user = User::query()->updateOrCreate(['email' => "{$key}@evaluation-demo.test"], [
            'name' => $name, 'password' => Hash::make(self::PASSWORD), 'status' => 'active', 'branch_id' => $branch?->id,
        ]);
        $user->syncRoles([$role]);
        if ($assigned !== []) $user->assignedBranches()->sync($assigned);

        return $user;
    }

    private function activity(Branch $branch, string $title, Carbon $date, array $attributes = [], array $needsPayload = [], array $groups = [], int $volunteers = 0, array $supplies = [], string $location = 'inside_center'): MonthlyActivity
    {
        $creator = $branch->id === $this->users['relations']->branch_id
            ? $this->users['relations']
            : collect($this->users)->first(fn ($u) => $u->hasRole('relations_officer') && $u->branch_id === $branch->id) ?? $this->users['relations'];
        $activity = MonthlyActivity::query()->create(array_merge([
            'title' => $title.' (تجريبي)', 'description' => 'فعالية تجريبية لدليل المستخدم.',
            'month' => $date->month, 'day' => $date->day, 'proposed_date' => $date->toDateString(),
            'location_type' => $location, 'internal_location' => $location === 'inside_center' ? 'القاعة الرئيسية' : null,
            'outside_place_name' => $location === 'outside_center' ? 'حديقة البلدية' : null,
            'branch_id' => $branch->id, 'created_by' => $creator->id, 'responsible_party' => $creator->name,
            'status' => 'draft', 'execution_status' => 'planned', 'lifecycle_status' => 'Draft',
            'needs_volunteers' => $volunteers > 0,
            'execution_needs_payload' => array_merge($needsPayload, ['availability' => array_fill_keys(['volunteers', 'supplies', 'media_coverage'], 'available')]),
        ], $attributes));
        if ($volunteers > 0) $activity->volunteerNeed()->create(['required_volunteers' => $volunteers]);
        foreach ($supplies as $item) {
            $activity->supplies()->create(['item_name' => $item, 'available' => true, 'quantity' => 20]);
        }
        if ($groups !== []) $activity->targetGroups()->sync($groups);
        $goals = EventGoal::query()->orderBy('id')->take(2)->pluck('id')->all();
        if ($goals !== []) $activity->eventGoals()->sync($goals);

        return $activity;
    }

    private function executed(Branch $branch, string $title, Carbon $planned, Carbon $actual, int $expected, int $attendance, ?AgendaEvent $agenda, array $groups, int $volunteers = 0, array $supplies = [], string $location = 'inside_center'): MonthlyActivity
    {
        $activity = $this->activity($branch, $title, $planned, [
            'status' => 'closed', 'execution_status' => 'executed', 'lifecycle_status' => 'Closed', 'is_official' => true,
            'expected_attendance_from' => $expected, 'actual_date' => $actual->toDateString(), 'actual_attendance' => $attendance,
            'agenda_event_id' => $agenda?->id, 'is_in_agenda' => (bool) $agenda,
            'post_execution_payload' => [
                'schema_version' => 1,
                'completed_at' => $actual->copy()->setTime(14, 30)->toDateTimeString(),
                'teams' => [
                    ['team_name' => 'فريق التنظيم', 'planned_members_count' => 4, 'actual_attendance_count' => 4, 'all_members_attended' => true, 'accomplished_tasks' => 'تجهيز القاعة واستقبال المشاركين.'],
                    ['team_name' => 'فريق الإعلام', 'planned_members_count' => 2, 'actual_attendance_count' => 1, 'all_members_attended' => false, 'accomplished_tasks' => 'التصوير والنشر على الصفحات.'],
                ],
                'ceremony_items' => [],
            ],
        ], [], $groups, $volunteers, $supplies, $location);

        return $activity->fresh();
    }

    private function verifyAll(MonthlyActivity $activity): void
    {
        $service = app(ActivityEvaluationService::class);
        $service->synchronizeVerificationFields($activity);
        $items = $activity->postExecutionVerifications()->pluck('id')->mapWithKeys(fn ($id) => [$id => ['status' => 'correct']])->all();
        $service->verify($activity, $this->users['followup'], $items);
    }

    private function preEvaluate(MonthlyActivity $activity, array $neededOverrides, string $targetFit, string $goalsFit, ?string $notes = null): void
    {
        $service = app(PreEvaluationService::class);
        $needed = [];
        $detail = [];
        foreach ($service->needsFor($activity) as $code => $need) {
            $needed[$code] = $need['selected'] ? '1' : '0';
            foreach ($need['selected'] ? $need['questions'] : [] as $question) $detail[$question['id']] = '1';
        }
        $previous = $activity->status;
        $activity->forceFill(['status' => 'approved'])->save();
        $service->submit($activity->fresh(), $this->users['evaluator'], [
            'needed' => array_replace($needed, $neededOverrides), 'detail' => $detail,
            'target_group_fit' => $targetFit, 'goals_fit' => $goalsFit, 'notes' => $notes,
        ]);
        $activity->forceFill(['status' => $previous])->save();
    }

    private function evaluate(MonthlyActivity $activity, float $score, array $satisfaction, int $total, int $suitable, string $location, string $targetGroup, float $impact, ?string $notes = null): void
    {
        $this->verifyAll($activity);
        $form = EvaluationForm::query()->where('is_active', true)->with('questions')->firstOrFail();
        $answers = [];
        foreach ($form->questions as $i => $question) {
            $answers[$question->id] = ['score' => max((float) $question->minimum_score, min((float) $question->maximum_score, $score + ($i % 3 === 0 ? 0.5 : ($i % 3 === 1 ? -0.5 : 0))))];
        }
        $post = app(PostExecutionEvaluationService::class);
        $departments = [];
        foreach ($post->defaults($activity)['departments'] as $code => $row) {
            $departments[$code] = ['option' => $row['option'] ?? array_key_first($this->departmentItem($code)['options'])];
        }
        $input = [
            'satisfaction' => [
                'service_recipients' => ['percent' => $satisfaction['service_recipients'], 'respondents_count' => (int) round($total * 0.6), 'collection_method' => 'electronic'],
                'partners' => isset($satisfaction['partners']) ? ['percent' => $satisfaction['partners'], 'collection_method' => 'interview'] : ['not_applicable' => '1'],
                'employees' => ['percent' => $satisfaction['employees'], 'collection_method' => 'paper'],
            ],
            'attendance' => ['total' => $total, 'suitable' => $suitable],
            'conformity' => ['location' => $location, 'target_group' => $targetGroup],
            'impact' => ['percent' => $impact, 'notes' => $impact >= 70 ? 'أثر واضح لدى المشاركين.' : 'أثر محدود.'],
            'departments' => $departments,
        ];
        app(ActivityEvaluationService::class)->submit($activity->fresh(), $form, $this->users['followup'], $answers, $notes, $post->normalize($input));
    }

    private function departmentItem(string $code): array
    {
        foreach ((array) config('evaluation.departments') as $department) {
            if (isset($department['items'][$code])) return $department['items'][$code];
        }

        return ['options' => ['yes' => []]];
    }
}
