<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreFacilityRequest;
use App\Models\College;
use App\Models\Facility;
use App\Services\FacilityImageOptimizer;
use Illuminate\Support\Facades\Storage;

class FacilityController extends Controller
{
    public function index()
    {
        $facilities = Facility::orderBy('name')->paginate(10);
        return view('admin.facilities.index', compact('facilities'));
    }

    public function create()
    {
        $colleges = College::where('is_active', true)->orderBy('name')->get();

        return view('admin.facilities.create', compact('colleges'));
    }

    public function store(StoreFacilityRequest $request, FacilityImageOptimizer $imageOptimizer)
    {
        $validated = $request->safe()->except(['image', 'remove_image', 'gallery_images']);
        $validated = $this->syncCollegeOwnership($validated);

        if ($request->hasFile('image')) {
            $validated['image_path'] = $imageOptimizer->store($request->file('image'), 'facilities');
        }
        if ($request->hasFile('gallery_images')) {
            $validated['gallery_images'] = collect($request->file('gallery_images'))
                ->map(fn ($image) => $imageOptimizer->store($image, 'facilities/gallery'))
                ->all();
        }

        Facility::create($validated);

        return redirect()->route('admin.facilities.index')
            ->with('status', 'Facility created successfully.');
    }

    public function edit(Facility $facility)
    {
        $colleges = College::where('is_active', true)->orderBy('name')->get();

        return view('admin.facilities.edit', compact('facility', 'colleges'));
    }

    public function update(StoreFacilityRequest $request, Facility $facility, FacilityImageOptimizer $imageOptimizer)
    {
        $validated = $request->safe()->except(['image', 'remove_image', 'gallery_images']);
        $oldGalleryImages = null;
        if ($request->hasFile('gallery_images')) {
            $oldGalleryImages = $facility->gallery_images ?? [];
            $validated['gallery_images'] = collect($request->file('gallery_images'))
                ->map(fn ($image) => $imageOptimizer->store($image, 'facilities/gallery'))
                ->all();
        }

        if ($request->hasFile('image') || $request->boolean('remove_image')) {
            $oldImage = $facility->image_path;
            $validated['image_path'] = $request->hasFile('image')
                ? $imageOptimizer->store($request->file('image'), 'facilities')
                : null;
        }

        if ($facility->isCoreFacility()) {
            unset($validated['owner_type'], $validated['college_id']);
        }

        if ($facility->owner_type === 'college') {
            unset($validated['owner_type'], $validated['college_id'], $validated['availability_status']);
        }

        if (isset($validated['owner_type'])) {
            $validated = $this->syncCollegeOwnership($validated);
        }

        $facility->update($validated);

        // Delete the replaced file only after the new path is saved.
        if (! empty($oldImage)) {
            Storage::disk('public')->delete($oldImage);
        }
        if ($oldGalleryImages !== null) {
            Storage::disk('public')->delete($oldGalleryImages);
        }

        return redirect()->route('admin.facilities.index')
            ->with('status', 'Facility updated successfully.');
    }

    public function deactivate(Facility $facility)
    {
        $facility->update(['is_active' => false]);

        return redirect()->route('admin.facilities.index')
            ->with('status', 'Facility deactivated successfully.');
    }

    public function activate(Facility $facility)
    {
        $facility->update(['is_active' => true]);

        return redirect()->route('admin.facilities.index')
            ->with('status', 'Facility activated successfully.');
    }

    private function syncCollegeOwnership(array $validated): array
    {
        if ($validated['owner_type'] === 'college') {
            $college = College::where('is_active', true)->findOrFail($validated['college_id']);
            $validated['college_id'] = $college->id;
            $validated['owner_college'] = $college->name;
        } else {
            $validated['college_id'] = null;
            $validated['owner_college'] = null;
        }

        return $validated;
    }
}
