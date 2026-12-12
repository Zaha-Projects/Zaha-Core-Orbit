# Follow-up and activity evaluation workflow

## Architecture and access

Evaluation features live in `app/Modules/Evaluation` (models, services, controllers). Lists, options, scores and weights are in `config/evaluation.php`, so business rules change without code changes. New tables are keyed by `subject_type`/`subject_id` (currently `monthly_activity`) so Ramadan iftars and bazaars can be added later. The legacy evaluation-response tables are kept for backward compatibility.

| Role | What it does |
|---|---|
| `followup_officer` | Verifies post-execution data, then submits the post-execution evaluation for its assigned branch(es). |
| `evaluation_officer` | Pre-evaluates approved activities before execution (all branches) and views the branch scorecard. |
| `evaluation_followup_viewer` | Read-only: all evaluations, pre-evaluations and the branch scorecard. |
| `relations_manager` | Global evaluation view, form/question/visibility management, branch scorecard. |

## Workflow

1. **Pre-evaluation** (`/dashboard/pre-evaluations`, `PreEvaluationService`). When a monthly activity reaches final approval (`status = approved`) every evaluation officer is notified. The officer answers "is it needed?" for every monthly execution need and the admin-managed detail questions (`pre_evaluation_questions`) for every need the branch requested, plus target-group fit and center-goals fit (100/75/50/0). Score = answers matching the relations officer ÷ questions × 100. It does not block the approval flow and cannot be edited once submitted.
2. **Execution and post-execution completion** by the branch.
3. **Verification** of every submitted post-execution value by the follow-up officer (originals are kept, corrections are typed and audited).
4. **Post-execution evaluation** (`ActivityEvaluationService::submit` + `PostExecutionEvaluationService`): the weighted form (score out of 10), satisfaction for service recipients / partners (may be "not applicable") / employees, suitable vs total attendance, plan conformity (actual location and target group against the plan, options and scores in `config('evaluation.conformity')`), and the internal departments evaluation. Results are stored on `activity_evaluations` (`satisfaction_percent`, `suitable_attendance_percent`, `departments_percent`, `location_conformity[_score]`, `target_group_conformity[_score]`, `conformity_notes`) and in `evaluation_satisfaction_scores` / `evaluation_department_scores`.
5. **Branch scorecard** (`/dashboard/branch-scorecard`, `BranchScorecardService`): nine weighted indicators per branch over a monthly, quarterly, half-year, annual or custom period, with ranking. Indicators without data are excluded and the remaining weights rescaled; "impact" is pending a definition.

## Permissions

- Follow-up: `evaluation.view_branch`, `evaluation.submit_branch`, `post_execution.view_branch`, `post_execution.verify_branch`, `branches.view.own` and the `followup.*` workspace permissions.
- Evaluation officer: `evaluation.view_all`, `post_execution.view_all`, `branches.view.all`, `evaluation.pre.submit`, `evaluation.scorecard.view`.
- Evaluation follow-up viewer: `evaluation.view_all`, `post_execution.view_all`, `evaluation.scorecard.view`.
- Branch relations officer: `evaluation.view_branch`, `evaluation.visibility.manage`.
- Main relations manager: global view, form/question/visibility management, `evaluation.scorecard.view`; `super_admin` passes every check.

## Score

Each form answer is normalized to 1–10 using its configured minimum/maximum; the final value is `sum(normalized score × weight) / sum(weights)`. The scorecard reads it as a percentage (`× 10`). Required active questions must be answered. A unique constraint prevents duplicate final evaluations and pre-evaluations.

## Setup and development accounts

All previously executed seeders are commented out in `DatabaseSeeder`, and only the four evaluation workflow seeders are active. After `php artisan migrate`, also run `php artisan db:seed --class=PreEvaluationQuestionSeeder`. Run the evaluation seeders together with `php artisan db:seed`, or run them independently in order:

1. `php artisan db:seed --class=EvaluationWorkflowPermissionSeeder`
2. `php artisan db:seed --class=FollowupOfficerUsersSeeder`
3. `php artisan db:seed --class=EvaluationOfficerUsersSeeder`
4. `php artisan db:seed --class=ActivityEvaluationFormSeeder`

The user seeders follow the existing `BranchStaffUsersSeeder` convention: deterministic `@zaha.test` emails, sequential phone numbers, `updateOrCreate`, and `syncRoles`. Follow-up accounts use `followup-officer.branch01@zaha.test` and continue sequentially per branch; evaluation accounts use `evaluation-officer01@zaha.test` through `evaluation-officer03@zaha.test`. Development credentials are intentionally omitted from this technical log.

Run the suite with `php artisan test`. Existing JSON completion data is synchronized lazily into verification records, avoiding a destructive production backfill and preserving legacy screens.

## Seeded user log

The seeders print this table after execution via Symfony Console. The rows below are generated from the configured branch records in `config/branches.php`; evaluation officers are global.

| Name | Email | Branch | Role Code | Role Name |
|---|---|---|---|---|
| مسؤول متابعة - المنصورة | followup-officer.branch01@zaha.test | مركز زها الثقافي - المنصورة | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - اربد طارق | followup-officer.branch02@zaha.test | مركز زها الثقافي - اربد طارق | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - عجلون | followup-officer.branch03@zaha.test | مركز زها الثقافي - عجلون | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - جرش | followup-officer.branch04@zaha.test | مركز زها الثقافي - جرش | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - المفرق | followup-officer.branch05@zaha.test | مركز زها الثقافي - المفرق | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - الرمثا | followup-officer.branch06@zaha.test | مركز زها الثقافي - الرمثا | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - المشارع | followup-officer.branch07@zaha.test | مركز زها الثقافي - المشارع | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - الرصيفة | followup-officer.branch08@zaha.test | مركز زها الثقافي - الرصيفة | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - الهاشمية | followup-officer.branch09@zaha.test | مركز زها الثقافي - الهاشمية | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - مأدبا | followup-officer.branch10@zaha.test | مركز زها الثقافي - مأدبا | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - ماعين | followup-officer.branch11@zaha.test | مركز زها الثقافي - ماعين | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - دير علا | followup-officer.branch12@zaha.test | مركز زها الثقافي - دير علا | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - الكرك | followup-officer.branch13@zaha.test | مركز زها الثقافي - الكرك | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - الطفيلة | followup-officer.branch14@zaha.test | مركز زها الثقافي - الطفيلة | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - معان | followup-officer.branch15@zaha.test | مركز زها الثقافي - معان | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - العقبة | followup-officer.branch16@zaha.test | مركز زها الثقافي - العقبة | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - غور الصافي | followup-officer.branch17@zaha.test | مركز زها الثقافي - غور الصافي | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - خلدا | followup-officer.branch18@zaha.test | مركز زها الثقافي - خلدا | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - أم عمر الفيصل | followup-officer.branch19@zaha.test | مركز زها الثقافي - أم عمر الفيصل | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - باب الواد | followup-officer.branch20@zaha.test | مركز زها الثقافي - باب الواد | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - طارق | followup-officer.branch21@zaha.test | مركز زها الثقافي - طارق | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - المستندة | followup-officer.branch22@zaha.test | مركز زها الثقافي - المستندة | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - الزهور | followup-officer.branch23@zaha.test | مركز زها الثقافي - الزهور | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - أبو علندا | followup-officer.branch24@zaha.test | مركز زها الثقافي - أبو علندا | followup_officer | مسؤول المتابعة |
| مسؤول متابعة - التقوى | followup-officer.branch25@zaha.test | مركز زها الثقافي - التقوى | followup_officer | مسؤول المتابعة |
| مسؤول التقييم 01 | evaluation-officer01@zaha.test | جميع الفروع | evaluation_officer | مسؤول التقييم |
| مسؤول التقييم 02 | evaluation-officer02@zaha.test | جميع الفروع | evaluation_officer | مسؤول التقييم |
| مسؤول التقييم 03 | evaluation-officer03@zaha.test | جميع الفروع | evaluation_officer | مسؤول التقييم |

## Follow-up workspace interface

The `followup_officer` sidebar is intentionally isolated from the shared role menu. Its final order is: Dashboard, Monthly Plans, Awaiting Evaluation, Previous Evaluations, User Directory, Profile. Other roles continue to use the existing shared sidebar.

The branch-scoped workspace uses reusable `MonthlyActivity` scopes for follow-up branch ownership, completed post-execution payloads, pending evaluations, completed evaluations, and the authenticated user's responsible relationship. The dashboard includes current-month statistics, workflow counts, urgent review actions, upcoming plans, recent evaluations, branch performance, and verification totals. No cross-branch comparison is shown.

### Follow-up routes

- `followup.dashboard`
- `followup.monthly-plans`
- `followup.monthly-plans.show`
- `followup.awaiting-evaluation`
- `followup.evaluations.index`
- Existing protected workflow routes remain in use for verification, evaluation creation, and historical evaluation details.

### Follow-up permissions

- `followup.dashboard.view`
- `followup.monthly_plans.view`
- `followup.post_execution.view`
- `followup.post_execution.verify`
- `followup.evaluations.create`
- `followup.evaluations.view`
- `users.directory.view`
- `profile.view`

The “My Relationship” filter uses the existing activity ownership data (`created_by` and `responsible_party`) rather than introducing a duplicate relationship table.

## Visual identity and unified calendar

All follow-up and evaluation routes load the shared evaluation visual-identity stylesheet. The primary surface and action gradient is `linear-gradient(135deg, #00a9c4, #2fc9e2)`, with matching accessible dark and soft cyan tokens.

`followup.monthly-plans` now delegates to the production monthly-plans index used by `role.relations.activities.index`. This guarantees the same FullCalendar implementation, navigation, filters, status rendering, assets, and data-loading behavior instead of maintaining a duplicate calendar. Follow-up officers remain branch-scoped by the existing branch visibility service; evaluation officers use their global monthly-plan permission. Filters and previous/next navigation preserve the follow-up URL.

## Evaluation officer dashboard and navigation

The evaluation dashboard now presents global, real-data KPIs, verification distribution, evaluation completion rate, latest and low-scoring evaluations, branch performance, monthly score trends, and pending evaluations by branch. Aggregate queries remain branch-scoped automatically when the viewer does not hold `evaluation.view_all`.

For `evaluation_officer`, the sidebar keeps the standard monthly-plans link (`/dashboard/relations/monthly-activities`) and suppresses only the duplicate `?scope=all_branches` link. The underlying global read permission is unchanged; this is a navigation cleanup rather than a reduction in authorized evaluation visibility.
