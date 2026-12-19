<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class UserSessionRevocationService
{
    public function revokeAll(User $user, ?string $exceptSessionId = null): void
    {
        $user->tokens()->delete();
        $user->forceFill(['remember_token' => null])->save();

        $connection = DB::connection(config('session.connection'));
        $table = config('session.table', 'sessions');
        if (! $connection->getSchemaBuilder()->hasTable($table)) {
            return;
        }

        $sessions = $connection->table($table)->where('user_id', $user->id);
        if ($exceptSessionId !== null) {
            $sessions->where('id', '!=', $exceptSessionId);
        }

        $sessions->delete();
    }
}
