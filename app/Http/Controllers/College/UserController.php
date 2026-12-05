<?php

namespace App\Http\Controllers\College;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\ManagesUnitUsers;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class UserController extends Controller
{
    use ManagesUnitUsers;

    protected function unitRole(): string
    {
        return 'college_staff';
    }

    protected function unitPrefix(): string
    {
        return 'college';
    }

    protected function headTitle(): string
    {
        return 'College Admin';
    }

    protected function isHead(User $user, ?int $primaryId = null): bool
    {
        return $user->isCollegeStaff()
            && $user->is_active
            && $user->id === ($primaryId ?? $this->primaryId());
    }

    protected function primaryId(): ?int
    {
        return $this->unitUsers()
            ->whereRaw('LOWER(TRIM(position)) = ?', [mb_strtolower($this->headTitle())])
            ->min('id');
    }

    protected function nameRules(): array
    {
        return [
            'required',
            'string',
            'max:255',
            function ($attribute, $value, $fail) {
                $parts = preg_split('/\s+/u', trim((string) $value), -1, PREG_SPLIT_NO_EMPTY);
                if (count($parts) < 2) {
                    $fail('Enter the user\'s full name, including at least a first and last name.');
                }
            },
        ];
    }

    protected function scopeToUnit(Builder $query): Builder
    {
        $me = auth()->user();

        if (! $me->college_id && ! $me->college_name) {
            return $query->whereKey($me->id);
        }

        return $query->where(function (Builder $unit) use ($me) {
            if ($me->college_id) {
                $unit->where('college_id', $me->college_id);
            }
            if ($me->college_name) {
                $nameMatch = fn (Builder $nameQuery) => $nameQuery
                    ->whereNull('college_id')
                    ->whereRaw('LOWER(TRIM(college_name)) = ?', [mb_strtolower(trim($me->college_name))]);
                $me->college_id ? $unit->orWhere($nameMatch) : $nameMatch($unit);
            }
        });
    }

    protected function unitAttributes(): array
    {
        $me = auth()->user();

        return ['college_id' => $me->college_id, 'college_name' => $me->college_name];
    }
}
