<?php

namespace App\Services;

use App\Models\AdminAction;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/** Records what admins do in the panel, in the database (shown in the panel) and in the log. */
class AdminAudit
{
    /** @param array<string, mixed> $details */
    public static function record(string $action, ?Model $target = null, array $details = [], ?User $admin = null): void
    {
        $admin ??= Auth::user();
        $label = $target instanceof User ? $target->email : ($target?->getAttribute('name') ?? $target?->getAttribute('key'));
        AdminAction::create([
            'admin_id' => $admin?->id, 'admin_email' => $admin?->email ?? 'system', 'action' => $action,
            'target_type' => $target ? class_basename($target) : null, 'target_id' => $target?->getKey(),
            'target_label' => $label !== null ? mb_substr((string) $label, 0, 190) : null, 'details' => $details ?: null,
        ]);
        Log::info('admin.action', ['admin' => $admin?->id, 'action' => $action, 'target' => $target ? class_basename($target).':'.$target->getKey() : null]);
    }
}
