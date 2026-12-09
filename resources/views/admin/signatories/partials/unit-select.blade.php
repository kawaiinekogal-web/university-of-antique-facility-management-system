<div id="unit-record-field">
    <label for="unit_record" class="block text-sm font-medium text-gray-700">College / organization</label>
    <select name="unit_record" id="unit_record"
            class="mt-1 block w-full border border-gray-300 rounded-md shadow-sm py-2 px-3">
        <option value="">Select a college or organization</option>
        <optgroup label="Colleges" data-unit-type="college">
            @foreach ($colleges as $college)
                <option value="college:{{ $college->id }}" @selected($selectedUnit === 'college:' . $college->id)>{{ $college->name }}</option>
            @endforeach
        </optgroup>
        <optgroup label="Organizations" data-unit-type="organization">
            @foreach ($organizations as $organization)
                <option value="organization:{{ $organization->id }}" @selected($selectedUnit === 'organization:' . $organization->id)>{{ $organization->name }}</option>
            @endforeach
        </optgroup>
    </select>
    <p class="mt-1 text-xs text-gray-500">Deans and program heads belong to a college; organization presidents and advisers belong to an organization.</p>
    @error('unit_record')<p class="mt-1 text-sm text-red-700">{{ $message }}</p>@enderror
    <p class="mt-1 text-xs text-gray-500">
        Manage <a class="text-blue-700 underline" href="{{ route('admin.colleges.index') }}">colleges</a> or
        <a class="text-blue-700 underline" href="{{ route('admin.organizations.index') }}">organizations</a>.
    </p>
</div>

<script>
    (() => {
        const type = document.getElementById('type');
        const field = document.getElementById('unit-record-field');
        const select = document.getElementById('unit_record');
        const groups = Array.from(select.querySelectorAll('optgroup[data-unit-type]'));

        function updateUnitOptions() {
            const selectedType = type.value;
            const expectedType = ['dean', 'program_head'].includes(selectedType)
                ? 'college'
                : ['org_president', 'org_adviser'].includes(selectedType)
                    ? 'organization'
                    : null;
            const isGsuHead = selectedType === 'gsu_head';

            field.hidden = isGsuHead;
            select.disabled = isGsuHead;
            select.required = !isGsuHead;
            groups.forEach(group => {
                group.hidden = expectedType !== null && group.dataset.unitType !== expectedType;
            });

            if (select.selectedOptions[0]?.parentElement?.hidden) {
                select.value = '';
            }
        }

        type.addEventListener('change', updateUnitOptions);
        updateUnitOptions();
    })();
</script>
