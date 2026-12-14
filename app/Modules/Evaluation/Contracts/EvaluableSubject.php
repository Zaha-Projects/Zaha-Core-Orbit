<?php

namespace App\Modules\Evaluation\Contracts;

use Carbon\CarbonInterface;

/**
 * An executed event that the followup officer evaluates after execution:
 * monthly activity, bazaar or Ramadan iftar (plan §3.0).
 */
interface EvaluableSubject
{
    /** One of EventSubjectTypes::reserved(). */
    public function evaluationSubjectType(): string;

    public function evaluationSubjectId(): int;

    public function evaluationBranchId(): int;

    public function evaluationTitle(): string;

    /** Actual date when known, planned date otherwise. */
    public function evaluationDate(): ?CarbonInterface;

    /** Page of the subject itself. */
    public function evaluationSubjectUrl(): string;

    /** Execution verified and not evaluated yet (eligibility only, not permissions). */
    public function isReadyForEvaluation(): bool;

    /**
     * Canonical execution need codes (ExecutionNeedType) requested in the plan:
     * department items of other needs default to "not applicable".
     *
     * @return list<string>
     */
    public function requestedExecutionNeedCodes(): array;

    /** Actual attendance recorded at execution, used as the evaluation default. */
    public function evaluationAttendanceCount(): ?int;

    /**
     * What the plan said, shown next to the conformity questions.
     *
     * @return array{location: string, target_group: string}
     */
    public function evaluationPlanned(): array;
}
