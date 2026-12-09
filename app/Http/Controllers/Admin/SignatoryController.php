<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\College;
use App\Models\Organization;
use App\Models\Signatory;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SignatoryController extends Controller
{
    public function index()
    {
        $signatories = Signatory::with(['college', 'organization'])
            ->orderBy('unit')
            ->orderBy('type')
            ->orderBy('name')
            ->paginate(20);

        return view('admin.signatories.index', compact('signatories'));
    }

    public function create()
    {
        return view('admin.signatories.create', $this->formData());
    }

    public function store(Request $request)
    {
        Signatory::create($this->validated($request));

        return redirect()->route('admin.signatories.index')
            ->with('status', 'Signatory created.');
    }

    public function edit(Signatory $signatory)
    {
        return view('admin.signatories.edit', ['signatory' => $signatory] + $this->formData($signatory));
    }

    public function update(Request $request, Signatory $signatory)
    {
        $signatory->update($this->validated($request));

        return redirect()->route('admin.signatories.index')
            ->with('status', 'Signatory updated.');
    }

    public function destroy(Signatory $signatory)
    {
        $signatory->delete();

        return redirect()->route('admin.signatories.index')
            ->with('status', 'Signatory deleted.');
    }

    private function formData(?Signatory $signatory = null): array
    {
        $colleges = College::where('is_active', true)->orderBy('name')->get();
        $organizations = Organization::where('is_active', true)->orderBy('name')->get();
        $selectedUnit = old('unit_record', '');

        if ($selectedUnit === '' && $signatory) {
            if ($signatory->college_id) {
                $selectedUnit = 'college:' . $signatory->college_id;
            } elseif ($signatory->organization_id) {
                $selectedUnit = 'organization:' . $signatory->organization_id;
            } elseif ($signatory->type === 'dean' || $signatory->type === 'program_head') {
                $college = $colleges->first(fn (College $college) => mb_strtolower(trim($college->name)) === mb_strtolower(trim((string) $signatory->unit)));
                $selectedUnit = $college ? 'college:' . $college->id : '';
            } elseif ($signatory->type === 'org_president' || $signatory->type === 'org_adviser') {
                $organization = $organizations->first(fn (Organization $organization) => mb_strtolower(trim($organization->name)) === mb_strtolower(trim((string) $signatory->unit)));
                $selectedUnit = $organization ? 'organization:' . $organization->id : '';
            }
        }

        return compact('colleges', 'organizations', 'selectedUnit');
    }

    private function validated(Request $request): array
    {
        $unitType = match ($request->input('type')) {
            'dean', 'program_head' => 'college',
            'org_president', 'org_adviser' => 'organization',
            default => null,
        };

        $validated = $request->validate([
            'type' => ['required', Rule::in(['dean', 'program_head', 'org_president', 'org_adviser', 'gsu_head'])],
            'name' => ['required', 'string', 'max:255'],
            'unit_record' => [
                Rule::requiredIf($unitType !== null),
                'nullable',
                'string',
                function (string $attribute, mixed $value, \Closure $fail) use ($unitType) {
                    if ($value === null || $value === '') {
                        return;
                    }

                    if (! is_string($value)
                        || ! preg_match('/^(college|organization):([1-9][0-9]*)$/D', $value, $matches)
                        || $unitType === null
                        || $matches[1] !== $unitType) {
                        $fail('Choose a unit that matches the signatory type.');

                        return;
                    }

                    $isActive = $unitType === 'college'
                        ? College::where('is_active', true)->whereKey((int) $matches[2])->exists()
                        : Organization::where('is_active', true)->whereKey((int) $matches[2])->exists();

                    if (! $isActive) {
                        $fail('Choose an active college or organization.');
                    }
                },
            ],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $collegeId = null;
        $organizationId = null;
        $unit = $validated['type'] === 'gsu_head' ? 'GSU' : null;

        if (! empty($validated['unit_record'])) {
            [$recordType, $id] = explode(':', $validated['unit_record'], 2);
            if ($recordType === 'college') {
                $college = College::where('is_active', true)->findOrFail((int) $id);
                $collegeId = $college->id;
                $unit = $college->name;
            } else {
                $organization = Organization::where('is_active', true)->findOrFail((int) $id);
                $organizationId = $organization->id;
                $unit = $organization->name;
            }
        }

        return [
            'type' => $validated['type'],
            'name' => $validated['name'],
            'unit' => $unit,
            'college_id' => $collegeId,
            'organization_id' => $organizationId,
            'is_active' => $request->boolean('is_active', true),
        ];
    }
}
