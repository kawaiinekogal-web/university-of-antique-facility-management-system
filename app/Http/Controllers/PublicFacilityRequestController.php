<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Traits\SubmitsFacilitiesForm;
use App\Http\Requests\StoreFacilitiesUtilizationRequest;
use App\Mail\GuestRequestTrackingNumber;
use App\Models\Equipment;
use App\Models\Facility;
use App\Models\FormSubmission;
use App\Models\User;
use App\Rules\PersonName;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Throwable;

/**
 * Facility requests from guests (outsiders) without an account.
 *
 * Requests are filed under one shared "Walk-in guest" system account (nobody signs in with it),
 * because every form submission must belong to a user. The guest's own name, contact, address,
 * organization and "Noted by" are saved with the request, and they follow up with the ticket code.
 */
class PublicFacilityRequestController extends Controller
{
    use SubmitsFacilitiesForm;

    private const WALK_IN_EMAIL = 'walk-in-guest@ua-fms.local';
    private const EMAIL_CODE_COOLDOWN_SECONDS = 60;

    public function sendEmailCode(Request $request)
    {
        $validated = $request->validate(['email' => 'required|email:rfc|max:160']);
        $email = strtolower(trim($validated['email']));
        $cooldownKey = 'guest-email-code:' . hash('sha256', $email);

        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            $retryAfter = max(1, RateLimiter::availableIn($cooldownKey));

            return response()->json([
                'status' => 'cooldown',
                'message' => "Please wait {$retryAfter} seconds before requesting another code.",
                'retry_after' => $retryAfter,
            ], 429)->header('Retry-After', (string) $retryAfter);
        }

        $code = (string) random_int(100000, 999999);

        $request->session()->put('guest_email_verification', [
            'email' => $email,
            'code' => $code,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ]);

        Mail::raw(
            "Your University of Antique facility request email verification code is {$code}. It expires in 10 minutes.",
            fn ($message) => $message->to($email)
                ->subject('UA Facility Request - Email Verification Code')
        );
        RateLimiter::hit($cooldownKey, self::EMAIL_CODE_COOLDOWN_SECONDS);

        return response()->json(['status' => 'sent'])
            ->header('Retry-After', (string) self::EMAIL_CODE_COOLDOWN_SECONDS);
    }

    public function verifyEmailCode(Request $request)
    {
        $validated = $request->validate([
            'email' => 'required|email:rfc|max:160',
            'code' => 'required|digits:6',
        ], [
            'code.required' => 'Enter the 6-digit code.',
            'code.digits' => 'The verification code must be 6 digits.',
        ]);

        $verification = $request->session()->get('guest_email_verification');
        if (! is_array($verification)) {
            return response()->json([
                'status' => 'invalid',
                'message' => 'Invalid code. Request a new verification code.',
            ], 422);
        }
        if (strtolower((string) ($verification['email'] ?? '')) !== strtolower($validated['email'])) {
            return response()->json([
                'status' => 'invalid',
                'message' => 'Invalid code for this email address.',
            ], 422);
        }
        if (($verification['expires_at'] ?? 0) < now()->timestamp) {
            return response()->json([
                'status' => 'expired',
                'message' => 'The code has expired. Request a new code.',
            ], 422);
        }
        if (! hash_equals((string) ($verification['code'] ?? ''), (string) $validated['code'])) {
            return response()->json([
                'status' => 'invalid',
                'message' => 'Invalid code. Check the code sent to your email.',
            ], 422);
        }

        return response()->json([
            'status' => 'valid',
            'message' => 'Code verified successfully.',
        ]);
    }

    public function create()
    {
        $coreFacilities = Facility::where('is_active', true)
            ->forRentalRequests()
            ->orderBy('name')
            ->get();
        $requestableEquipment = Equipment::where('is_active', true)
            ->where('is_requestable', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('public.request-facility', compact('coreFacilities', 'requestableEquipment'));
    }

    public function store(StoreFacilitiesUtilizationRequest $request)
    {
        // Spam trap: real visitors never see or fill the "website" field
        if ($request->filled('website')) {
            return redirect()->route('public.request.create');
        }

        $guest = $request->validate([
            'client_name'            => ['required', 'string', 'max:120', new PersonName],
            'contact_number'         => 'required|string|max:40',
            'email'                  => 'required|email|max:160',
            'street_address'         => 'required|string|max:255',
            'barangay'               => 'required|string|max:120',
            'city_municipality'      => 'required|string|max:120',
            'province'               => ['required', 'string', 'max:120', \Illuminate\Validation\Rule::in(AddressLookupController::PROVINCES)],
            'country'                => ['required', 'string', 'max:80', \Illuminate\Validation\Rule::in(['Philippines'])],
            'organization'           => 'nullable|required_unless:organization_na,1|string|max:160',
            'organization_na'        => 'nullable|boolean',
            'noted_signatory_id'     => 'required|in:custom,na',
            'noted_signatory_na'     => 'nullable|boolean',
            'noted_signatory_custom' => 'required_if:noted_signatory_id,custom|string|max:255',
            'email_verification_code' => 'required|digits:6',
        ], [
            'email_verification_code.required' => 'Request a code and enter it to verify your email address.',
            'email_verification_code.digits' => 'The email verification code must be 6 digits.',
        ]);

        $verification = $request->session()->get('guest_email_verification');
        if ($request->filled('email_verification_code')) {
            $codeValid = is_array($verification)
                && ($verification['expires_at'] ?? 0) >= now()->timestamp
                && hash_equals((string) ($verification['code'] ?? ''), (string) $request->input('email_verification_code'))
                && strtolower((string) ($verification['email'] ?? '')) === strtolower((string) $guest['email']);
            if (! $codeValid) {
                return back()->withInput()->withErrors(['email_verification_code' => 'Enter the current 6-digit code sent to your email.']);
            }
            $request->session()->forget('guest_email_verification');
        }
        $organization = ! empty($guest['organization_na']) ? 'N/A' : $guest['organization'];

        $walkIn = User::firstOrCreate(
            ['email' => self::WALK_IN_EMAIL],
            ['name' => 'Walk-in Guest', 'role' => 'guest', 'password' => Hash::make(Str::random(40))]
        );

        // File the request under the walk-in account for this request only (nobody is signed in)
        Auth::setUser($walkIn);
        $this->handleStoreFacilities($request);
        session()->forget('status'); // the ticket page replaces the generic "submitted" toast

        // The exact row just created: every guest shares the walk-in account, so "latest" could be someone else's
        $submission = $this->storedSubmission;

        // Save who actually asked (the shared submit code only knows the walk-in account)
        $payload = $submission->payload ?? [];
        $payload['requester_name']       = $guest['client_name'];
        $payload['requester_email']      = $guest['email'];
        $payload['requester_unit']       = $organization;
        $payload['client_name']          = $guest['client_name'];
        $payload['contact_number']       = $guest['contact_number'];
        $payload['email']                = $guest['email'];
        $payload['street_address']      = $guest['street_address'];
        $payload['barangay']             = $guest['barangay'];
        $payload['city_municipality']    = $guest['city_municipality'];
        $payload['province']             = $guest['province'];
        $payload['country']              = $guest['country'];
        $payload['address']              = implode(', ', [$guest['street_address'], $guest['barangay'], $guest['city_municipality'], $guest['province'], $guest['country']]);
        $payload['organization']         = $organization;
        $payload['noted_signatory_id']   = $guest['noted_signatory_id'];
        $payload['noted_signatory_name'] = $guest['noted_signatory_id'] === 'na'
            ? $guest['client_name']
            : $guest['noted_signatory_custom'];
        $payload['noted_datetime']       = now()->format('Y-m-d H:i:s');
        $submission->payload        = $payload;
        $submission->requester_unit = $organization;
        $submission->save();

        // Only this visitor may open the ticket page for this request
        session()->push('public_ticket_ids', $submission->id);

        $trackingCode = $submission->ticket_code;
        $emailSent = false;

        try {
            Mail::to($guest['email'])->send(new GuestRequestTrackingNumber(
                $guest['client_name'],
                $trackingCode
            ));
            $emailSent = true;
        } catch (Throwable $exception) {
            report($exception);
        }

        session()->flash('tracking_email_sent', $emailSent);

        return redirect()->route('public.request.submitted', $submission);
    }

    public function submitted(FormSubmission $submission)
    {
        if (! in_array($submission->id, session('public_ticket_ids', []), true)) {
            abort(404);
        }

        return view('public.request-submitted', compact('submission'));
    }

    protected function requesterType(): string
    {
        return 'guest';
    }

    protected function requesterUnit(): string
    {
        return (string) request()->input('organization', 'Guest');
    }

    protected function submittedRedirectRoute(): string
    {
        return 'public.request.create'; // not used: store() redirects to the ticket page itself
    }
}
