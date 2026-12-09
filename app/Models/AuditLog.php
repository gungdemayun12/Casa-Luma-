<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Request;

class AuditLog extends Model
{
    protected $fillable = [
        'actor_id', 'action', 'subject_type', 'subject_id', 'before', 'after',
        'ip_address', 'user_agent', 'request_id', 'previous_hash', 'entry_hash', 'created_at',
    ];

    protected $casts = [
        'before' => 'array',
        'after' => 'array',
        'created_at' => 'datetime',
    ];

    public $timestamps = false;

    protected static array $sensitiveKeys = [
        'password', 'password_confirmation', 'token', 'token_hash', 'mfa_secret',
        'mfa_recovery_codes', 'remember_token', 'session_id', 'cookie', 'authorization',
        'device_token', 'qr_token', 'signature',
    ];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public static function record(
        string $action,
        ?Model $subject = null,
        array $before = [],
        array $after = [],
        ?User $actor = null,
    ): self {
        $before = self::canonicalize(self::redact($before));
        $after = self::canonicalize(self::redact($after));
        $storedBefore = $before !== [] ? $before : null;
        $storedAfter = $after !== [] ? $after : null;
        $createdAtUtc = now('UTC')->startOfSecond();
        $previous = static::query()->orderByDesc('id')->value('entry_hash');

        $payload = json_encode([
            'actor_id' => $actor?->id ?? auth()->id(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'before' => $storedBefore,
            'after' => $storedAfter,
            'created_at' => $createdAtUtc->toIso8601String(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $entryHash = hash('sha256', ($previous ?? '').$payload);

        return static::create([
            'actor_id' => $actor?->id ?? auth()->id(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'before' => $storedBefore,
            'after' => $storedAfter,
            'ip_address' => Request::ip(),
            'user_agent' => substr((string) Request::userAgent(), 0, 255),
            'request_id' => request()->header('X-Request-Id'),
            'previous_hash' => $previous,
            'entry_hash' => $entryHash,
            'created_at' => $createdAtUtc->copy()->setTimezone(config('app.timezone')),
        ]);
    }

    public static function verifyChain(): bool
    {
        $previous = null;
        foreach (static::query()->orderBy('id')->cursor() as $log) {
            $before = is_array($log->before) && $log->before !== [] ? self::canonicalize($log->before) : null;
            $after = is_array($log->after) && $log->after !== [] ? self::canonicalize($log->after) : null;

            $payload = json_encode([
                'actor_id' => $log->actor_id,
                'action' => $log->action,
                'subject_type' => $log->subject_type,
                'subject_id' => $log->subject_id,
                'before' => $before,
                'after' => $after,
                'created_at' => $log->created_at->copy()->setTimezone('UTC')->toIso8601String(),
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $expected = hash('sha256', ($previous ?? '').$payload);

            if ($expected !== $log->entry_hash || $log->previous_hash !== $previous) {
                return false;
            }

            $previous = $log->entry_hash;
        }

        return true;
    }

    protected static function canonicalize(array $data): array
    {
        if (array_is_list($data)) {
            return array_map(fn ($item) => is_array($item) ? self::canonicalize($item) : $item, $data);
        }

        ksort($data);
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = self::canonicalize($value);
            }
        }

        return $data;
    }

    protected static function redact(array $data): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $result[$key] = self::redact($value);
            } elseif (in_array(strtolower((string) $key), static::$sensitiveKeys, true)) {
                $result[$key] = '[DISUNTING]';
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }
}
