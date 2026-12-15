<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\InitialAccountAccessService;
use Illuminate\Foundation\Bus\Dispatchable;

class SendInitialAccountAccessLinks
{
    use Dispatchable;

    public function __construct(public int $userId) {}

    public function handle(InitialAccountAccessService $accountAccess): void
    {
        $user = User::findOrFail($this->userId);
        $accountAccess->sendSetupLinks($user);
    }
}
