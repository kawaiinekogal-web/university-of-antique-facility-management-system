<?php

namespace Tests\Unit;

use App\Services\FacilityImageOptimizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FacilityImageOptimizerTest extends TestCase
{
    public function test_it_stores_resized_uploads_as_webp(): void
    {
        Storage::fake('public');

        $path = app(FacilityImageOptimizer::class)->store(
            UploadedFile::fake()->image('venue.jpg', 2000, 1000),
            'facilities',
        );

        $this->assertStringEndsWith('.webp', $path);
        $this->assertSame(
            [1600, 800],
            array_slice(getimagesize(Storage::disk('public')->path($path)), 0, 2),
        );
    }
}
