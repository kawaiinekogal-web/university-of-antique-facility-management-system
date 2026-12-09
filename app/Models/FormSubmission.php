<?php

namespace App\Models;

use App\Support\VenueRates;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class FormSubmission extends Model
{
    use HasFactory;

    protected $fillable = [
        'type',           // e.g. 'facilities_utilization', 'repair_maintenance'
        'requester_id',
        'requester_type', // 'college', 'org', 'admin'
        'requester_unit', // e.g. college_name or organization_name
        'status',         // 'pending', 'approved', 'disapproved', 'cancelled', 'reserved', 'pending_payment'
        'payload',        // JSON string
        'payment_attachment',
        'payment_status', // 'not_required', 'pending_payment', 'payment_uploaded', 'payment_verified'
        'payment_method',
        'payment_reference',
        'payment_amount',
    ];

    protected $casts = [
        'payload' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (FormSubmission $submission): void {
            $payload = $submission->payload ?? [];
            if ($submission->type !== 'facilities_utilization'
                || ! empty($submission->attributes['tracking_code'])
                || ! empty($payload['tracking_code'])) {
                return;
            }

            $payload['tracking_code'] = self::newTrackingCode();
            $submission->payload = $payload;
        });
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function isFacilitiesUtilization(): bool
    {
        return $this->type === 'facilities_utilization';
    }

    public function markApproved(): void
    {
        $this->status = 'approved';
        $this->save();
    }

    public function markDisapproved(): void
    {
        $this->status = 'disapproved';
        $this->save();
    }

    public function markBooked(): void
    {
        $this->status = 'reserved';
        $this->save();
    }

    // Backward-compat (if older code still references converted)
    public function markConverted(): void
    {
        $this->status = 'reserved';
        $this->save();
    }


    public function markCancelled(): void
    {
        $this->status = 'cancelled';
        $this->save();
    }

    public function isCancellableOnAccountDeactivation(Carbon $at): bool
    {
        if (in_array($this->status, ['cancelled', 'disapproved', 'reservation_denied', 'completed', 'failed'], true)) {
            return false;
        }

        $payload = $this->payload ?? [];
        if (is_array($payload['daily_schedules'] ?? null) && $payload['daily_schedules'] !== []) {
            foreach ($payload['daily_schedules'] as $schedule) {
                $date = $schedule['date'] ?? null;
                $endTime = $schedule['time_range']['end'] ?? null;
                if (! is_string($date) || ! Carbon::hasFormat($date, 'Y-m-d')
                    || ! is_string($endTime) || ! Carbon::hasFormat($endTime, 'H:i')) {
                    continue;
                }
                if (Carbon::parse($date . ' ' . $endTime)->gt($at)) {
                    return true;
                }
            }

            return false;
        }

        $date = $payload['date_end'] ?? $payload['date_activity'] ?? null;
        if (! is_string($date) || ! Carbon::hasFormat($date, 'Y-m-d')) {
            return false;
        }

        $endTime = $payload['time_range']['end'] ?? null;
        if ($endTime === null || $endTime === '') {
            return Carbon::parse($date)->endOfDay()->gt($at);
        }
        if (! is_string($endTime) || ! Carbon::hasFormat($endTime, 'H:i')) {
            return false;
        }

        return Carbon::parse($date . ' ' . $endTime)->gt($at);
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function requiresPayment(): bool
    {
        return $this->payment_status !== 'not_required';
    }

    public function hasPaymentUploaded(): bool
    {
        return $this->payment_status === 'payment_uploaded' || $this->payment_status === 'payment_verified';
    }

    public function isPaymentVerified(): bool
    {
        return $this->payment_status === 'payment_verified';
    }

    public function markPendingPayment(): void
    {
        $this->payment_status = 'pending_payment';
        $this->status = 'pending_payment';
        $this->save();
    }

    public function markPaymentVerified(): void
    {
        $this->payment_status = 'payment_verified';
        $this->save();
    }

    /** Staff wording for each guest payment step; the public tracker words the same steps for the guest. */
    public const PAYMENT_LABELS = [
        'pending_payment'  => 'Awaiting guest payment receipt',
        'payment_uploaded' => 'Receipt to verify',
        'payment_verified' => 'Payment verified',
    ];

    /** New facility tickets use a short stored code; legacy requests keep their signed/legacy format. */
    public function getTicketCodeAttribute(): string
    {
        $trackingCode = $this->attributes['tracking_code'] ?? ($this->payload['tracking_code'] ?? null);
        if (is_string($trackingCode) && preg_match('/^[A-Z0-9]{8}$/', $trackingCode)) {
            return 'FM-' . substr($trackingCode, 0, 4) . '-' . substr($trackingCode, 4);
        }

        $year = $this->created_at?->format('Y') ?? now()->format('Y');
        $id = (int) $this->getKey();

        return 'FM-' . $year . '-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT) . '-' . self::ticketSignature($id, $year);
    }

    public static function normalizeShortTicketCode(string $code): ?string
    {
        $code = strtoupper(trim($code));
        if (str_starts_with($code, 'FM-')) {
            $code = substr($code, 3);
        }

        $code = preg_replace('/[\s-]+/', '', $code);

        return preg_match('/^[A-Z0-9]{8}$/', $code) ? $code : null;
    }

    public static function ticketCodeParts(string $code): ?array
    {
        if (! preg_match('/^FM-(\d{4})-(\d{1,10})(?:-([A-F0-9]{20}))?$/i', $code, $matches)) {
            return null;
        }

        $year = $matches[1];
        $id = (int) $matches[2];
        $signature = strtoupper($matches[3] ?? '');

        if ($signature !== '' && ! hash_equals(self::ticketSignature($id, $year), $signature)) {
            return null;
        }

        return ['year' => $year, 'id' => $id, 'signed' => $signature !== ''];
    }

    private static function newTrackingCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $existing = self::where('payload->tracking_code', $code);
            if (Schema::hasColumn('form_submissions', 'tracking_code')) {
                $existing->orWhere('tracking_code', $code);
            }
        } while ($existing->exists());

        return $code;
    }

    private static function ticketSignature(int $id, string $year): string
    {
        return strtoupper(substr(hash_hmac('sha256', 'facility-ticket:' . $year . ':' . $id, (string) config('app.key')), 0, 20));
    }

    /**
     * Venue rental from the published VenueRates: each venue's daily rate × days booked; per-head venues
     * (classrooms, "PhP 50.00/head in a day") are rate × number of persons × days, with the persons as the quantity.
     * Used by the approved application PDF and the public tracker, so both show the same amount. A venue without a
     * published rate ("rate set by GSU"), or a per-head venue with no number of persons, makes the quote incomplete.
     *
     * @return array{facilities: Collection, days: int, hours: ?float, rows: array, total: float, complete: bool}
     */
    public function rentalQuote(): array
    {
        $payload = $this->payload ?? [];
        $dailySchedules = $payload['daily_schedules'] ?? null;
        if (is_array($dailySchedules) && $dailySchedules !== []) {
            $facilityIds = collect($dailySchedules)
                ->flatMap(fn ($schedule) => is_array($schedule) ? ($schedule['facility_ids'] ?? []) : [])
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
            $facilitiesById = Facility::whereIn('id', $facilityIds)->get()->keyBy('id');
            $facilities = collect($facilityIds)->map(fn ($id) => $facilitiesById->get($id))->filter()->values();
            $persons = isset($payload['number_of_persons']) ? (int) $payload['number_of_persons'] : null;
            $venueRates = $payload['guest_pricing']['rates'] ?? [];
            $scheduleRows = [];
            $durations = [];

            foreach ($dailySchedules as $schedule) {
                if (! is_array($schedule)) {
                    continue;
                }
                $date = $schedule['date'] ?? '';
                $range = $schedule['time_range'] ?? [];
                $hours = ! empty($range['start']) && ! empty($range['end'])
                    ? round(Carbon::parse('2000-01-01 ' . $range['start'])->diffInMinutes(Carbon::parse('2000-01-01 ' . $range['end'])) / 60, 2)
                    : null;
                if ($hours !== null) {
                    $durations[] = $hours;
                }

                foreach ((array) ($schedule['facility_ids'] ?? []) as $facilityId) {
                    $facility = $facilitiesById->get((int) $facilityId);
                    if (! $facility) {
                        continue;
                    }
                    $savedRate = $venueRates[(string) $facility->id] ?? null;
                    $rate = is_numeric($savedRate) ? (float) $savedRate : VenueRates::rateFor($facility->name);
                    $perHead = VenueRates::isPerHead($facility->name);
                    $daily = $rate === null
                        ? null
                        : ($perHead ? ($persons ? $rate * $persons : null) : $rate);
                    $formattedHours = $hours === null ? '' : rtrim(rtrim(number_format($hours, 2, '.', ''), '0'), '.');
                    $formattedDate = $date !== '' ? Carbon::parse($date)->format('M j, Y') : 'Date not set';
                    $formattedTime = ! empty($range['start']) && ! empty($range['end'])
                        ? Carbon::parse('2000-01-01 ' . $range['start'])->format('g:i A')
                            . ' – ' . Carbon::parse('2000-01-01 ' . $range['end'])->format('g:i A')
                        : 'Time not set';

                    $scheduleRows[] = [
                        'facility_id' => $facility->id,
                        'facility_name' => $facility->name,
                        'name' => $facility->name . ' · ' . $formattedDate . ' · ' . $formattedTime,
                        'quantity' => $perHead ? ($persons ? (string) $persons : '') : '1',
                        'rate' => $rate,
                        'days' => '1',
                        'hours' => $formattedHours,
                        'total' => $daily,
                    ];
                }
            }

            $rows = collect($scheduleRows)->groupBy('facility_id')->map(function ($venueRows) {
                $row = $venueRows->first();
                $hours = $venueRows->pluck('hours')->unique()->values();
                $row['name'] = $row['facility_name'];
                unset($row['facility_name']);
                $row['days'] = (string) $venueRows->count();
                $row['hours'] = $hours->count() === 1 ? $hours->first() : 'Varies';
                $row['total'] = $venueRows->contains(fn ($day) => $day['total'] === null)
                    ? null
                    : $venueRows->sum('total');

                return $row;
            })->values()->all();
            $complete = $scheduleRows !== []
                && count($scheduleRows) === collect($dailySchedules)->sum(fn ($schedule) => is_array($schedule) ? count($schedule['facility_ids'] ?? []) : 0)
                && collect($scheduleRows)->every(fn (array $row) => $row['total'] !== null);
            $uniqueDurations = array_unique($durations);

            return [
                'facilities' => $facilities,
                'days' => count($dailySchedules),
                'hours' => count($uniqueDurations) === 1 ? reset($uniqueDurations) : null,
                'rows' => $rows,
                'schedule_rows' => $scheduleRows,
                'total' => collect($scheduleRows)->sum(fn (array $row) => $row['total'] ?? 0),
                'complete' => $complete,
            ];
        }

        $facilityIds = $payload['facility_ids'] ?? (isset($payload['facility_id']) ? [$payload['facility_id']] : []);
        $facilitiesById = Facility::whereIn('id', $facilityIds)->get()->keyBy('id');
        $facilities = collect($facilityIds)->map(fn ($id) => $facilitiesById->get($id))->filter()->values();

        $startDate = $payload['date_activity'] ?? '';
        $endDate = $payload['date_end'] ?? $startDate;
        $days = $startDate ? max(1, Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate)) + 1) : 1;
        $timeRange = $payload['time_range'] ?? [];
        $hours = ! empty($timeRange['start']) && ! empty($timeRange['end'])
            ? round(Carbon::parse('2000-01-01 ' . $timeRange['start'])->diffInMinutes(Carbon::parse('2000-01-01 ' . $timeRange['end'])) / 60, 2)
            : null;

        $persons = isset($payload['number_of_persons']) ? (int) $payload['number_of_persons'] : null;
        $venueRates = $payload['guest_pricing']['rates'] ?? [];
        $rows = $facilities->map(function (Facility $facility) use ($days, $hours, $persons, $venueRates) {
            $savedRate = $venueRates[(string) $facility->id] ?? null;
            $rate = is_numeric($savedRate) ? (float) $savedRate : VenueRates::rateFor($facility->name);
            $perHead = VenueRates::isPerHead($facility->name);
            $daily = $rate === null
                ? null
                : ($perHead ? ($persons ? $rate * $persons : null) : $rate);

            return [
                'facility_id' => $facility->id,
                'name' => $facility->name,
                'quantity' => $perHead ? ($persons ? (string) $persons : '') : '1',
                'rate' => $rate,
                'days' => (string) $days,
                'hours' => $hours === null ? '' : rtrim(rtrim(number_format($hours, 2, '.', ''), '0'), '.'),
                'total' => $daily === null ? null : $daily * $days,
            ];
        })->all();

        return [
            'facilities' => $facilities,
            'days' => $days,
            'hours' => $hours,
            'rows' => $rows,
            'schedule_rows' => $rows,
            'total' => collect($rows)->sum(fn (array $row) => $row['total'] ?? 0),
            'complete' => $rows !== [] && collect($rows)->every(fn (array $row) => $row['total'] !== null),
        ];
    }

    /** Payment step label for approved guest requests, or null when no payment is involved. */
    public function paymentLabel(): ?string
    {
        return $this->requester_type === 'guest' && in_array($this->status, ['approved', 'reserved'], true)
            ? (self::PAYMENT_LABELS[$this->payment_status] ?? null)
            : null;
    }

    /** Display values for the facility request ticket (pop-up and downloaded PDF). */
    /** Validation for the free-text "Other equipment" rows every request form submits. */
    public const OTHER_EQUIPMENT_RULES = [
        'other_equipment'        => 'nullable|array|max:10',
        'other_equipment.*.name' => 'nullable|string|max:100',
        'other_equipment.*.qty'  => 'nullable|integer|min:1|max:10000',
    ];

    public const EQUIPMENT_LABELS = [
        'monobloc_chair' => 'Monobloc chair', 'table' => 'Table', 'electric_fan' => 'Electric fan', 'rostrum' => 'Rostrum',
        'flag' => 'Flag & school color', 'sound' => 'Sound system', 'led' => 'LED wall',
    ];

    /**
     * Clean "Other equipment" rows from request input: blank names are dropped, a missing quantity counts as 1.
     *
     * @return array<int, array{name: string, qty: int}>
     */
    public static function otherEquipmentFrom(array $input): array
    {
        return collect($input['other_equipment'] ?? [])
            ->filter(fn ($row) => is_array($row))
            ->map(fn ($row) => ['name' => trim((string) ($row['name'] ?? '')), 'qty' => max(1, (int) ($row['qty'] ?? 1))])
            ->filter(fn ($row) => $row['name'] !== '')
            ->values()
            ->all();
    }

    /**
     * Listed + "other" equipment from a payload or booking details, as [label, qty] rows with qty > 0.
     */
    public static function equipmentItems(array $data): Collection
    {
        $listed = collect($data['equipment'] ?? [])->filter(fn ($q) => is_numeric($q) && (int) $q > 0)
            ->map(fn ($q, $k) => ['label' => self::EQUIPMENT_LABELS[$k] ?? ucfirst(str_replace('_', ' ', $k)), 'qty' => (int) $q]);
        $others = collect($data['equipment_others'] ?? [])
            ->map(fn ($row) => ['label' => (string) ($row['name'] ?? ''), 'qty' => (int) ($row['qty'] ?? 0)])
            ->filter(fn ($row) => $row['label'] !== '' && $row['qty'] > 0);

        return $listed->values()->concat($others->values());
    }

    /**
     * Keep each venue's allocation while producing the summed equipment totals used by existing PDFs.
     *
     * @return array{equipment: array<string, int>, equipment_others: array<int, array{name: string, qty: int}>}
     */
    public static function aggregateVenueEquipment(array $venueEquipment): array
    {
        $equipment = array_fill_keys(array_keys(self::EQUIPMENT_LABELS), 0);
        $otherEquipment = [];

        foreach ($venueEquipment as $venue) {
            foreach ($equipment as $key => $total) {
                $equipment[$key] = $total + max(0, (int) ($venue['equipment'][$key] ?? 0));
            }

            foreach ($venue['equipment_others'] ?? [] as $item) {
                $name = trim((string) ($item['name'] ?? ''));
                $quantity = max(0, (int) ($item['qty'] ?? 0));
                if ($name === '' || $quantity === 0) {
                    continue;
                }

                $key = mb_strtolower($name);
                $otherEquipment[$key] ??= ['name' => $name, 'qty' => 0];
                $otherEquipment[$key]['qty'] += $quantity;
            }
        }

        return [
            'equipment' => $equipment,
            'equipment_others' => array_values($otherEquipment),
        ];
    }

    public function ticketData(): array
    {
        $p = $this->payload ?? [];
        $ticketNo = $this->ticket_code;
        $dailySchedules = $this->dailyScheduleSummaries();

        $statusMeta = [
            'pending'         => ['Pending review',         'is-warn', 'GSU will review your request. You\'ll get a notification when it\'s approved.'],
            'pending_payment' => ['Payment being confirmed', 'is-warn', 'Inquire with GSU to arrange and confirm cashier payment.'],
            'approved'        => ['Approved',               'is-good', 'GSU approved your request. It will appear on the calendar once reserved.'],
            'reserved'        => ['Reserved',               'is-good', 'Your venue is reserved and on the calendar.'],
            'disapproved'     => ['Disapproved',            'is-bad',  'GSU did not approve this request.'],
            'reservation_denied' => ['Not reserved',         'is-bad',  'Your request was approved, but GSU could not reserve it.'],
            'cancelled'       => ['Cancelled',              'is-muted', 'This request was cancelled.'],
        ];
        if ($this->status === 'disapproved') {
            $statusMeta['disapproved'][2] = $p['disapproval_reason'] ?? $statusMeta['disapproved'][2];
        } elseif ($this->status === 'reservation_denied') {
            $statusMeta['reservation_denied'][2] = $p['reservation_denial_reason'] ?? $statusMeta['reservation_denied'][2];
        } elseif ($this->status === 'reserved' && ! empty($p['reservation_notes'])) {
            $statusMeta['reserved'][2] .= ' ' . $p['reservation_notes'];
        }
        [$statusLabel, $statusTone, $statusNote] = $statusMeta[$this->status] ?? [ucfirst(str_replace('_', ' ', (string) $this->status)), 'is-muted', ''];

        $parse = function ($d) { try { return $d ? Carbon::parse($d) : null; } catch (\Throwable $e) { return null; } };
        $start = $parse($p['date_activity'] ?? null);
        $end   = $parse($p['date_end'] ?? null);
        if ($start && $end && $end->gt($start)) {
            $days      = $start->diffInDays($end) + 1;
            $dateLabel = $start->format('D, M j') . ' → ' . $end->format('D, M j, Y');
            $dateSub   = $days . ' days · ' . ($dailySchedules ? 'schedule varies by day' : 'same time each day');
        } else {
            $dateLabel = $start ? $start->format('l, F j, Y') : '—';
            $dateSub   = null;
        }
        $clock = function ($t) { try { return $t ? Carbon::createFromFormat('H:i', substr($t, 0, 5))->format('g:i A') : ''; } catch (\Throwable $e) { return $t; } };
        $tr        = $p['time_range'] ?? [];
        $timeLabel = $dailySchedules
            ? 'Varies by day'
            : (trim($clock($tr['start'] ?? '') . ' – ' . $clock($tr['end'] ?? ''), ' –') ?: '—');

        $venue = ($dailySchedules
            ? collect($dailySchedules)->flatMap(fn ($schedule) => $schedule['venues'])
            : collect($p['facility_names'] ?? [$p['facility_name'] ?? null, $p['facility_name_custom'] ?? null]))
            ->filter()
            ->unique()
            ->values()
            ->join(', ') ?: '—';

        $equipment = $dailySchedules
            ? collect($dailySchedules)->flatMap(fn ($schedule) => $schedule['equipment'])->unique()->values()
            : self::equipmentItems($p)->map(fn ($item) => $item['qty'] . ' × ' . $item['label']);

        $requester = trim(($p['requester_name'] ?? '') . (!empty($p['requester_unit']) ? ' · ' . $p['requester_unit'] : '')) ?: '—';
        $notedBy = ($p['noted_signatory_name'] ?? '') ? $p['noted_signatory_name'] . (!empty($p['noted_signatory_position']) ? ' · ' . $p['noted_signatory_position'] : '') : '—';

        return compact('p', 'ticketNo', 'statusLabel', 'statusTone', 'statusNote', 'dateLabel', 'dateSub', 'timeLabel', 'venue', 'equipment', 'dailySchedules', 'requester', 'notedBy');
    }

    /**
     * Date-specific venue, time and equipment details for the request ticket and review screens.
     *
     * @return array<int, array{date: string, time: string, venues: array, equipment: array}>
     */
    public function dailyScheduleSummaries(): array
    {
        return collect($this->payload['daily_schedules'] ?? [])
            ->filter(fn ($schedule) => is_array($schedule))
            ->map(function (array $schedule): array {
                $date = $schedule['date'] ?? '';
                $dateLabel = is_string($date) && Carbon::hasFormat($date, 'Y-m-d')
                    ? Carbon::parse($date)->format('D, M j, Y')
                    : (string) $date;
                $range = $schedule['time_range'] ?? [];
                $time = trim(
                    (isset($range['start']) ? Carbon::parse('2000-01-01 ' . $range['start'])->format('g:i A') : '')
                    . ' – '
                    . (isset($range['end']) ? Carbon::parse('2000-01-01 ' . $range['end'])->format('g:i A') : ''),
                    ' –'
                );
                $equipment = self::equipmentItems([
                    'equipment' => $schedule['equipment'] ?? [],
                    'equipment_others' => $schedule['equipment_others'] ?? [],
                ])->map(fn ($item) => $item['qty'] . ' × ' . $item['label'])->all();

                return [
                    'date' => $dateLabel,
                    'time' => $time ?: '—',
                    'venues' => array_values(array_filter($schedule['facility_names'] ?? [])),
                    'equipment' => $equipment,
                ];
            })
            ->values()
            ->all();
    }
}
 