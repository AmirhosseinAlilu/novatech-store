<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Request;

/**
 * The moderation audit trail — who did what, when.
 *
 * `record()` is the one way a moderation action lands in `audit_logs`.
 * `metadata` is the payload a reviewer needs to understand the change —
 * old and new state, the reason code — never a request body, a token, or
 * anything a moderator would not write down in a log book.
 */
final class AuditLogger
{
    /**
     * Record an attribute diff for a model mutation — the admin-panel shape
     * of `record()`. Only the allow-listed fields are compared; anything else
     * (passwords, tokens, secrets) can never reach the log because it is not
     * in the list, not because the caller remembered to exclude it.
     *
     * @param  \Illuminate\Database\Eloquent\Model  $model
     * @param  list<string>  $fields  fields allowed to be logged
     * @param  array<string, mixed>  $extra  additional metadata (reasons, notes)
     */
    public static function recordDiff(
        string $action,
        \Illuminate\Database\Eloquent\Model $model,
        array $fields,
        ?int $userId,
        array $extra = [],
    ): void {
        $changes = [];
        foreach ($fields as $field) {
            if (! $model->isDirty($field)) {
                continue;
            }
            $changes[$field] = [
                'old' => $model->getOriginal($field),
                'new' => $model->getAttribute($field),
            ];
        }

        self::record($action, $model->getTable(), (int) $model->getKey(), $userId, $extra + [
            'changes' => $changes === [] ? null : $changes,
        ]);
    }

    /**
     * Record one moderation action.
     *
     * @param  array<string, mixed>  $metadata
     */
    public static function record(
        string $action,
        string $entityType,
        int $entityId,
        ?int $userId,
        array $metadata = [],
    ): void {
        AuditLog::create([
            'user_id' => $userId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'metadata' => $metadata === [] ? null : $metadata,
            'ip_hash' => self::ipHash(),
            'created_at' => now(),
        ]);
    }

    /**
     * The caller's IP as a hash — enough to say "same machine" without
     * storing the address itself.
     */
    private static function ipHash(): ?string
    {
        $ip = Request::ip();

        return $ip !== null ? hash_hmac('sha256', $ip, (string) config('app.key')) : null;
    }
}
