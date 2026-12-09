<?php

namespace Tests\Unit;

use App\Http\Requests\StoreFacilitiesUtilizationRequest;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class RequestPurposeValidationTest extends TestCase
{
    public function test_purpose_must_be_at_least_ten_characters_with_one_clear_error(): void
    {
        $request = StoreFacilitiesUtilizationRequest::create('/public/request', 'POST');
        $rules = ['purpose' => $request->rules()['purpose']];
        $messages = $request->messages();

        $tooShort = Validator::make(['purpose' => 'Too short'], $rules, $messages);
        $this->assertTrue($tooShort->fails());
        $this->assertSame(
            ['Text too short (min 10 characters).'],
            $tooShort->errors()->get('purpose')
        );

        $minimumLength = Validator::make(['purpose' => 'Ten chars!'], $rules, $messages);
        $this->assertFalse($minimumLength->fails());
    }
}
