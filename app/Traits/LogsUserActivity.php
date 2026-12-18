<?php

namespace App\Traits;

use App\Models\UserActivityLog;
use App\Services\ActivityLogger;
use Illuminate\Database\Eloquent\Model;

trait LogsUserActivity
{
    /**
     * Execute a callback while temporarily suppressing per-row Eloquent activity logging.
     *
     * @template T
     * @param  callable(): T  $callback
     * @return T
     */
    public static function withoutActivityLogging(callable $callback): mixed
    {
        return ActivityLogger::withoutLogging($callback);
    }

    /**
     * Eloquent trait boot hook (never collides with model-level `boot()` or `booted()`).
     */
    protected static function bootLogsUserActivity(): void
    {
        static::created(static function (Model $model): void {
            if (ActivityLogger::isPaused() || $model instanceof UserActivityLog) {
                return;
            }

            /** @var ActivityLogger $logger */
            $logger = app(ActivityLogger::class);
            $ignored = static::resolveActivityIgnoredAttributes($model);

            $rawAttributes = $model->getAttributes();
            foreach ($ignored as $ignoreKey) {
                unset($rawAttributes[$ignoreKey]);
            }

            $newValues = $logger->redactRecursive($rawAttributes);
            $changedFields = array_values(array_keys($newValues));

            $logger->logModelEvent($model, 'created', null, $newValues, $changedFields);
        });

        static::updated(static function (Model $model): void {
            if (ActivityLogger::isPaused() || $model instanceof UserActivityLog) {
                return;
            }

            /** @var ActivityLogger $logger */
            $logger = app(ActivityLogger::class);
            $ignored = array_flip(static::resolveActivityIgnoredAttributes($model));

            $changes = $model->getChanges();
            if (empty($changes)) {
                return;
            }

            $oldRaw = [];
            $newRaw = [];

            foreach ($changes as $field => $newValue) {
                $fieldStr = (string) $field;
                if (isset($ignored[strtolower($fieldStr)])) {
                    continue;
                }

                $oldRaw[$fieldStr] = $model->getRawOriginal($fieldStr);
                $newRaw[$fieldStr] = $newValue;
            }

            $oldValues = $logger->redactRecursive($oldRaw);
            $newValues = $logger->redactRecursive($newRaw);
            $changedFields = array_values(array_keys($newValues));

            // Suppress noisy updates when only redacted/ignored attributes (e.g., updated_at, remember_token) changed
            if (empty($changedFields)) {
                return;
            }

            $logger->logModelEvent($model, 'updated', $oldValues, $newValues, $changedFields);
        });

        static::deleted(static function (Model $model): void {
            if (ActivityLogger::isPaused() || $model instanceof UserActivityLog) {
                return;
            }

            /** @var ActivityLogger $logger */
            $logger = app(ActivityLogger::class);
            $ignored = static::resolveActivityIgnoredAttributes($model);

            $rawAttributes = $model->getOriginal();
            if (empty($rawAttributes)) {
                $rawAttributes = $model->getAttributes();
            }

            foreach ($ignored as $ignoreKey) {
                unset($rawAttributes[$ignoreKey]);
            }

            $oldValues = $logger->redactRecursive($rawAttributes);

            $logger->logModelEvent($model, 'deleted', $oldValues, null, []);
        });
    }

    /**
     * Resolve lowercased attribute names ignored by this model during activity diffing.
     *
     * @return list<string>
     */
    protected static function resolveActivityIgnoredAttributes(Model $model): array
    {
        $defaults = (array) config('rbac.activity_log.redacted_fields', [
            'password',
            'remember_token',
            'two_factor_secret',
            'two_factor_recovery_codes',
            'updated_at',
        ]);

        $defaults[] = 'created_at';
        $defaults[] = 'updated_at';

        if (method_exists($model, 'activityIgnoredAttributes')) {
            $defaults = array_merge($defaults, (array) $model->activityIgnoredAttributes());
        }

        return array_values(array_unique(array_filter(array_map(
            static fn ($key): string => strtolower(trim((string) $key)),
            $defaults
        ))));
    }
}
