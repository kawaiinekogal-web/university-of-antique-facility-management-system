<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Equipment;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EquipmentController extends Controller
{
    public function index(Request $request)
    {
        $equipment = Equipment::orderBy('name')->get();
        $editingEquipment = $request->filled('edit')
            ? Equipment::findOrFail($request->integer('edit'))
            : null;

        return view('admin.equipment.index', compact('equipment', 'editingEquipment'));
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request);
        Equipment::create([
            ...$validated,
            'category' => ($validated['category'] ?? '') ?: 'additional',
            'total_quantity' => 0,
            'is_active' => true,
            'is_requestable' => $request->boolean('is_requestable'),
        ]);

        return redirect()->route('admin.equipment.index')->with('status', 'Equipment catalog item added.');
    }

    public function update(Request $request, Equipment $equipment)
    {
        $validated = $this->validated($request, $equipment);
        $equipment->update([
            ...$validated,
            'category' => ($validated['category'] ?? '') ?: 'additional',
            'is_active' => $request->boolean('is_active'),
            'is_requestable' => $request->boolean('is_requestable'),
        ]);

        return redirect()->route('admin.equipment.index')->with('status', 'Equipment catalog item updated.');
    }

    private function validated(Request $request, ?Equipment $equipment = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('equipment', 'name')->ignore($equipment?->id)],
            'category' => ['nullable', 'string', 'max:255'],
            'is_requestable' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }
}
