<div class="col-6 col-md-2">
    <label class="form-label" for="vehicle-type">{{ __('movement.overview.type') }}</label>
    <select class="form-select" id="vehicle-type" name="vehicle_type_id">
        <option value="">{{ __('movement.common.all') }}</option>
        @foreach($typeOptions as $type)<option value="{{ $type->id }}" {{ (string) ($filters['vehicle_type_id'] ?? '') === (string) $type->id ? 'selected' : '' }}>{{ $type->display_name }}</option>@endforeach
    </select>
</div>
<div class="col-6 col-md-2">
    <label class="form-label" for="min-capacity">{{ __('movement.availability.min_capacity') }}</label>
    <input class="form-control" id="min-capacity" type="number" min="1" max="1000" name="min_capacity" value="{{ $filters['min_capacity'] ?? '' }}">
</div>
