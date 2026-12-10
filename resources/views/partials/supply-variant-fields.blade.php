<div class="{{ $fieldClass ?? 'form-group' }}">
    <label for="{{ $fieldPrefix }}_dosage_form">Medicine Form</label>
    <select name="dosage_form" id="{{ $fieldPrefix }}_dosage_form" data-supply-form-picker>
        <option value="">Not specified / Not applicable</option>
        @foreach(\App\Models\Supply::FORMS as $form)
            <option value="{{ $form }}" @selected(old('dosage_form') === $form)>{{ $form }}</option>
        @endforeach
    </select>
</div>
@include('partials.select-picker-assets')
<div class="{{ $fieldClass ?? 'form-group' }}">
    <label for="{{ $fieldPrefix }}_strength">Strength / Concentration</label>
    <input type="text" name="strength" id="{{ $fieldPrefix }}_strength" value="{{ old('strength') }}" maxlength="100" placeholder="e.g. 500 mg or 250 mg/5 mL">
    <small>Copy from the product label. Leave blank if not applicable.</small>
</div>
