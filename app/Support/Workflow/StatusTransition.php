<?php

namespace App\Support\Workflow;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Serialized status transition for approval workflows.
 *
 * Approval, rejection and cancellation used to read the status outside a
 * transaction and then write it back, so two reviewers acting at the same time
 * could both observe "pending", both run their side effects (attendance
 * recalculation, payroll adjustments, schedule swaps) and leave a status that
 * no longer matches the applied effect. Every decision now happens inside a
 * transaction on a locked, freshly reloaded row and only commits when the
 * status still matches the expected predecessor.
 *
 * SQLite (the testing database) ignores FOR UPDATE, so the row lock is combined
 * with an unconditional conditional UPDATE. The UPDATE acts as a compare-and-set
 * and is the authoritative guard on every driver.
 */
class StatusTransition
{
    /**
     * @template TModel of Model
     *
     * @param  TModel  $model
     * @param  array<int, string>  $from  statuses that may be transitioned out of
     * @param  array<string, mixed>  $attributes  columns to write with the new status
     * @param  Closure(TModel): mixed  $effect  side effects that must run exactly once
     * @return TModel|null null when the row was already moved by another request
     */
    public static function run(Model $model, array $from, string $to, array $attributes, Closure $effect): ?Model
    {
        $from = array_map(fn ($status) => self::value($status), $from);
        $to = self::value($to);

        return DB::transaction(function () use ($model, $from, $to, $attributes, $effect) {
            /** @var TModel|null $locked */
            $locked = $model->newQuery()
                ->whereKey($model->getKey())
                ->lockForUpdate()
                ->first();

            if ($locked === null || ! in_array(self::value($locked->status), $from, true)) {
                return null;
            }

            $claimed = $model->newQuery()
                ->whereKey($model->getKey())
                ->whereIn('status', $from)
                ->update([...$attributes, 'status' => $to, 'updated_at' => now('UTC')]);

            if ($claimed !== 1) {
                // Another transaction moved the row between the read and the
                // write; roll back so no side effect leaks from this request.
                throw new RuntimeException('transition_conflict');
            }

            $locked->refresh();
            $effect($locked);

            return $locked;
        });
    }

    /**
     * Normalise enum-backed status casts to their stored string value.
     */
    public static function value(mixed $status): string
    {
        return $status instanceof \BackedEnum ? (string) $status->value : (string) $status;
    }

    public static function lost(?\Throwable $exception): bool
    {
        return $exception instanceof RuntimeException && $exception->getMessage() === 'transition_conflict';
    }
}
