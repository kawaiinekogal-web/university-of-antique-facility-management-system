<!doctype html>
<html lang="en">
<body>
    <p>Hello {{ $requesterName }},</p>
    <p>There is an update to your University of Antique facility request.</p>
    <p>Tracking code: <strong>{{ $trackingCode }}</strong></p>

    @switch($event)
        @case('approved')
            @if (!empty($details['booking_code']))
                <p>Your request was approved and the reservation was created.</p>
            @elseif (($details['payment_status'] ?? null) === 'payment_verified')
                <p>Your request was approved and your payment is verified, but it is not reserved yet. GSU will email you after making the reservation decision.</p>
            @else
                <p>Your request was approved, but it is not reserved yet. Use the tracker to download the completed Guest Facilities and Utilization Form, take it to the cashier to pay, then upload the cashier receipt image or PDF. GSU will verify it and email you again with the reservation decision.</p>
            @endif
            @break
        @case('booked')
            <p>Your reservation has been confirmed.</p>
            @break
        @case('disapproved')
            <p>Your request was not approved.</p>
            @break
        @case('payment_uploaded')
            <p>GSU received your payment receipt and will verify it before making the reservation decision.</p>
            @break
        @case('payment_verified')
            <p>GSU verified your cashier payment. Your request is not reserved yet; GSU will email you after making the reservation decision.</p>
            @break
        @case('reservation_denied')
            <p>Your request was approved, but GSU could not reserve it.</p>
            @break
        @case('rescheduled')
            <p>Your booking schedule has changed.</p>
            @break
        @case('cancelled')
            <p>Your booking was cancelled.</p>
            @break
    @endswitch

    @if (!empty($details['booking_code']))
        <p>Booking code: <strong>{{ $details['booking_code'] }}</strong></p>
    @endif
    @if (!empty($details['facility']))
        <p>Facility: {{ $details['facility'] }}</p>
    @endif
    @if (!empty($details['booking_date']))
        <p>Date: {{ $details['booking_date'] }}</p>
    @endif
    @if (!empty($details['booking_time']))
        <p>Time: {{ $details['booking_time'] }}</p>
    @endif
    @if (!empty($details['reason']))
        <p>Reason: {{ $details['reason'] }}</p>
    @endif
    @if (!empty($details['notes']))
        <p>GSU note: {{ $details['notes'] }}</p>
    @endif
    @if (!empty($details['payment_reference']))
        <p>Payment reference: {{ $details['payment_reference'] }}</p>
    @endif
    @if (isset($details['payment_amount']) && $details['payment_amount'] !== null)
        <p>Reported payment amount: ₱{{ number_format((float) $details['payment_amount'], 2) }}</p>
    @endif

    <p>Track your request at <a href="{{ route('home') }}#track">the UA Facility Management System</a> using your tracking code.</p>
    <p>University of Antique<br>General Services Unit</p>
</body>
</html>