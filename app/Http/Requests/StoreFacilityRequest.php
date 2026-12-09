<?php

namespace App\Http\Requests;

use App\Models\Facility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFacilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $facility = $this->route('facility');
        $ownerLocked = $facility instanceof Facility
            && ($facility->owner_type === 'college' || $facility->isCoreFacility());

        return [
            'name'                => 'required|string|max:255',
            'location'            => 'required|string|max:255',
            'owner_type'          => 'required|in:gsu,college,org',
            'college_id'          => $ownerLocked
                ? ['prohibited']
                : [
                    'exclude_unless:owner_type,college',
                    'required',
                    'integer',
                    Rule::exists('colleges', 'id')->where('is_active', true),
                ],
            'description'         => 'nullable|string',
            'is_active'           => 'boolean',
            'availability_status' => 'nullable|in:available,unavailable,maintenance',
            'image'               => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120',
            'gallery_images'      => 'nullable|array|max:4',
            'gallery_images.*'    => 'image|mimes:jpg,jpeg,png,webp|max:5120',
            'remove_image'        => 'nullable|boolean',
        ];
    }

    public function messages(): array
    {
        return [
            'college_id.required' => 'Choose a college from the list.',
            'college_id.integer' => 'Choose a valid college from the list.',
            'college_id.exists' => 'That college is no longer active. Choose an active college.',
        ];
    }
}
