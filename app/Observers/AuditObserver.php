<?php

namespace App\Observers;

use App\Models\Booking;
use App\Models\College;
use App\Models\Equipment;
use App\Models\Facility;
use App\Models\FormSubmission;
use App\Models\Organization;
use App\Models\Signatory;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Database\Eloquent\Model;

class AuditObserver
{
    public function created(Model $model): void
    {
        app(AuditLogService::class)->record(
            'created',
            $model,
            [],
            $model->getAttributes()
        );
    }

    public function updated(Model $model): void
    {
        $changes = $model->getChanges();
        $before = [];

        foreach (array_keys($changes) as $attribute) {
            $before[$attribute] = $model->getRawOriginal($attribute);
        }

        app(AuditLogService::class)->record(
            $this->updatedAction($model, $before, $changes),
            $model,
            $before,
            $changes
        );
    }

    public function deleted(Model $model): void
    {
        app(AuditLogService::class)->record(
            'deleted',
            $model,
            $model->getAttributes(),
            []
        );
    }

    private function updatedAction(Model $model, array $oldValues, array $newValues): string
    {
        if ($model instanceof FormSubmission && array_key_exists('status', $newValues)) {
            return match ($newValues['status']) {
                'approved' => 'request_approved',
                'reserved' => ($oldValues['status'] ?? null) === 'approved' ? 'request_reserved' : 'request_approved',
                'disapproved' => 'request_disapproved',
                'cancelled' => 'request_cancelled',
                'reservation_denied' => 'reservation_denied',
                default => 'updated',
            };
        }

        if ($model instanceof Booking && array_key_exists('status', $newValues)) {
            return match ($newValues['status']) {
                'cancelled' => 'booking_cancelled',
                'rescheduled' => 'booking_rescheduled',
                default => 'updated',
            };
        }

        if (array_key_exists('is_active', $newValues)) {
            $active = (bool) $newValues['is_active'];

            return match (true) {
                $model instanceof User => $active ? 'user_activated' : 'user_deactivated',
                $model instanceof College => $active ? 'college_activated' : 'college_deactivated',
                $model instanceof Organization => $active ? 'organization_activated' : 'organization_deactivated',
                $model instanceof Facility => $active ? 'facility_activated' : 'facility_deactivated',
                $model instanceof Equipment => $active ? 'equipment_activated' : 'equipment_deactivated',
                $model instanceof Signatory => $active ? 'signatory_activated' : 'signatory_deactivated',
                default => 'updated',
            };
        }

        return 'updated';
    }
}
