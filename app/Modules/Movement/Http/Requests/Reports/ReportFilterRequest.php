<?php

namespace App\Modules\Movement\Http\Requests\Reports;

use App\Modules\Movement\Models\Trip;
use App\Modules\Movement\Services\MovementReportService;
use App\Modules\Movement\Support\MovementTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Report filters (§17.2, screen 15; Phase 9C): a local date range of at most one year (default: the last 30 days),
 * vehicle type, and, only for users who may see them (D7), vehicle and driver. Needs movement.reports.view.
 */
class ReportFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewReports', Trip::class);
    }

    protected function prepareForValidation(): void
    {
        $today = CarbonImmutable::now(MovementTime::timezone());
        $this->merge([
            'from' => $this->input('from') ?: $today->subDays(29)->format('Y-m-d'),
            'to' => $this->input('to') ?: $today->format('Y-m-d'),
        ]);
    }

    public function rules(): array
    {
        $reports = app(MovementReportService::class);

        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'vehicle_type_id' => ['nullable', 'integer', Rule::exists('movement_vehicle_types', 'id')],
            'vehicle_id' => $reports->showsVehicles($this->user()) ? ['nullable', 'integer', Rule::exists('movement_vehicles', 'id')] : ['prohibited'],
            'driver_id' => $reports->showsDrivers($this->user()) ? ['nullable', 'integer', Rule::exists('movement_drivers', 'id')] : ['prohibited'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($validator->errors()->hasAny(['from', 'to'])) {
                return;
            }
            $from = CarbonImmutable::createFromFormat('Y-m-d', $this->input('from'));
            $to = CarbonImmutable::createFromFormat('Y-m-d', $this->input('to'));
            if ($from->diffInDays($to) + 1 > MovementReportService::MAX_DAYS) {
                $validator->errors()->add('to', __('movement.reports.errors.range_too_long', ['days' => MovementReportService::MAX_DAYS]));
            }
        });
    }

    public function attributes(): array
    {
        return ['from' => __('movement.reports.from'), 'to' => __('movement.reports.to')];
    }

    /** @return array{from: string, to: string, vehicle_type_id: ?int, vehicle_id: ?int, driver_id: ?int} */
    public function filters(): array
    {
        $data = $this->validated();
        $int = fn (string $key) => isset($data[$key]) && $data[$key] !== null && $data[$key] !== '' ? (int) $data[$key] : null;

        return ['from' => $data['from'], 'to' => $data['to'], 'vehicle_type_id' => $int('vehicle_type_id'), 'vehicle_id' => $int('vehicle_id'), 'driver_id' => $int('driver_id')];
    }
}
