<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class SignatureStepFilter
{
    /**
     * Normalize gender / putra-putri input into 'L' or 'P'.
     */
    public static function normalizeGender(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $raw = strtolower(trim((string) $value));
        if ($raw === '') {
            return null;
        }

        return match ($raw) {
            'l', 'putra', 'laki', 'laki-laki', 'lk', 'male', '1' => 'L',
            'p', 'putri', 'perempuan', 'pr', 'wanita', 'female', '2' => 'P',
            default => throw new \InvalidArgumentException(
                "Parameter 'jenis_kelamin' ('{$value}') tidak valid. Gunakan 'L'/'putra' atau 'P'/'putri'."
            ),
        };
    }

    /**
     * Resolve optional gender filter from request query params ('jenis_kelamin', 'putra_putri', or 'gender').
     */
    public static function resolveGenderFilter(Request $request): ?string
    {
        foreach (['jenis_kelamin', 'putra_putri', 'gender'] as $param) {
            if ($request->filled($param)) {
                return self::normalizeGender($request->input($param));
            }
        }

        return null;
    }

    /**
     * Parse comma-separated or array step keys and validate them against $stepOrder.
     *
     * @return string[]
     */
    public static function parseStepList(mixed $value, array $stepOrder, string $paramName): array
    {
        $items = is_array($value)
            ? $value
            : explode(',', (string) $value);

        $keys = [];
        foreach ($items as $item) {
            $key = trim((string) $item);
            if ($key === '') {
                continue;
            }
            if (!array_key_exists($key, $stepOrder)) {
                throw new \InvalidArgumentException("Parameter '{$paramName}' mengandung step_key '{$key}' yang tidak valid.");
            }
            if (!in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * Resolve the first filled parameter among aliases as [paramName, rawValue].
     *
     * @return array{0: string, 1: mixed}|null
     */
    private static function resolveFirstFilledParam(Request $request, array $paramNames): ?array
    {
        foreach ($paramNames as $param) {
            if ($request->filled($param)) {
                return [$param, $request->input($param)];
            }
        }

        return null;
    }

    /**
     * Strictly validate and normalize a date query parameter into YYYY-MM-DD.
     */
    public static function parseStrictDateParam(mixed $value, string $paramName): string
    {
        if (is_array($value) || is_object($value)) {
            throw new \InvalidArgumentException(
                "Parameter '{$paramName}' tidak valid. Gunakan format tanggal YYYY-MM-DD."
            );
        }

        $raw = trim((string) $value);
        $parsed = date_parse($raw);

        $hasValidParts = $raw !== ''
            && ($parsed['error_count'] ?? 1) === 0
            && ($parsed['warning_count'] ?? 1) === 0
            && is_int($parsed['year'] ?? null)
            && is_int($parsed['month'] ?? null)
            && is_int($parsed['day'] ?? null)
            && checkdate($parsed['month'], $parsed['day'], $parsed['year']);

        if (!$hasValidParts) {
            throw new \InvalidArgumentException(
                "Parameter '{$paramName}' ('{$raw}') tidak valid. Gunakan format tanggal YYYY-MM-DD."
            );
        }

        return sprintf('%04d-%02d-%02d', $parsed['year'], $parsed['month'], $parsed['day']);
    }

    /**
     * Apply single-date ('tanggal' / 'date') or date-range
     * ('tanggal_awal'|'start_date'|'date_from' .. 'tanggal_akhir'|'end_date'|'date_to')
     * filter against $column (defaults to 'created_at').
     */
    public static function applyDateFilter(Builder $query, Request $request, string $column = 'created_at'): void
    {
        $exactInput = self::resolveFirstFilledParam($request, ['tanggal', 'date']);
        $startInput = self::resolveFirstFilledParam($request, ['tanggal_awal', 'start_date', 'date_from']);
        $endInput = self::resolveFirstFilledParam($request, ['tanggal_akhir', 'end_date', 'date_to']);

        if ($exactInput !== null && ($startInput !== null || $endInput !== null)) {
            throw new \InvalidArgumentException(
                "Gunakan salah satu: filter tanggal tunggal ('tanggal'/'date') atau rentang tanggal ('tanggal_awal'/'tanggal_akhir')."
            );
        }

        $qualifiedColumn = $query->qualifyColumn($column);

        if ($exactInput !== null) {
            [$paramName, $rawValue] = $exactInput;
            $exactDate = self::parseStrictDateParam($rawValue, $paramName);
            $query->whereDate($qualifiedColumn, $exactDate);
            return;
        }

        $startDate = $startInput !== null
            ? self::parseStrictDateParam($startInput[1], $startInput[0])
            : null;
        $endDate = $endInput !== null
            ? self::parseStrictDateParam($endInput[1], $endInput[0])
            : null;

        if ($startDate !== null && $endDate !== null && $startDate > $endDate) {
            throw new \InvalidArgumentException(
                "Parameter tanggal akhir ('{$endDate}') tidak boleh lebih awal dari tanggal awal ('{$startDate}')."
            );
        }

        if ($startDate !== null) {
            $query->whereDate($qualifiedColumn, '>=', $startDate);
        }

        if ($endDate !== null) {
            $query->whereDate($qualifiedColumn, '<=', $endDate);
        }
    }

    /**
     * Apply step status, sequential readiness, prerequisite step, and created_at date filters to an external list query.
     */
    public static function applyExternalListFilters(
        Builder $query,
        Request $request,
        array $stepOrder,
        string $dateColumn = 'created_at'
    ): void {
        self::applyDateFilter($query, $request, $dateColumn);

        if ($request->filled('step_key')) {
            $stepKey = trim((string) $request->input('step_key'));
            if (!array_key_exists($stepKey, $stepOrder)) {
                throw new \InvalidArgumentException("Parameter 'step_key' ('{$stepKey}') tidak valid.");
            }

            $stepStatus = $request->filled('step_status')
                ? trim((string) $request->input('step_status'))
                : null;

            if ($stepStatus !== null && !in_array($stepStatus, ['pending', 'approved'], true)) {
                throw new \InvalidArgumentException("Parameter 'step_status' harus bernilai 'pending' atau 'approved'.");
            }

            if ($stepStatus === 'approved') {
                self::whereStepApproved($query, $stepKey);
            } elseif ($stepStatus === 'pending') {
                self::whereStepPending($query, $stepKey);
            }

            if ($request->boolean('require_previous_approved', false)) {
                self::wherePreviousStepsApproved($query, $stepKey, $stepOrder);
            }
        } elseif ($request->boolean('require_previous_approved', false)) {
            throw new \InvalidArgumentException("Parameter 'require_previous_approved' memerlukan parameter 'step_key'.");
        }

        if ($request->filled('ready_for_step')) {
            $readyStep = trim((string) $request->input('ready_for_step'));
            if (!array_key_exists($readyStep, $stepOrder)) {
                throw new \InvalidArgumentException("Parameter 'ready_for_step' ('{$readyStep}') tidak valid.");
            }

            self::wherePreviousStepsApproved($query, $readyStep, $stepOrder);
            self::whereStepPending($query, $readyStep);
        }

        if ($request->filled('approved_steps')) {
            $approvedSteps = self::parseStepList($request->input('approved_steps'), $stepOrder, 'approved_steps');
            foreach ($approvedSteps as $key) {
                self::whereStepApproved($query, $key);
            }
        }

        if ($request->filled('pending_steps')) {
            $pendingSteps = self::parseStepList($request->input('pending_steps'), $stepOrder, 'pending_steps');
            foreach ($pendingSteps as $key) {
                self::whereStepPending($query, $key);
            }
        }
    }

    /**
     * Validate sequential/prerequisite rules before confirming a step.
     */
    public static function assertPrerequisitesSatisfied(
        Collection $steps,
        string $targetStepKey,
        array $stepOrder,
        array $shortLabels,
        array $options = []
    ): void {
        $targetOrder = $stepOrder[$targetStepKey] ?? null;
        if ($targetOrder === null) {
            throw new \InvalidArgumentException("Step key '{$targetStepKey}' tidak valid.");
        }

        $targetLabel = $shortLabels[$targetStepKey] ?? $targetStepKey;
        $byKey = $steps->keyBy('step_key');

        if (!empty($options['require_previous_approved'])) {
            $missingPrevious = [];
            foreach ($stepOrder as $key => $order) {
                if ($order < $targetOrder) {
                    $sig = $byKey->get($key);
                    if (!$sig || $sig->status !== 'approved') {
                        $missingPrevious[] = $shortLabels[$key] ?? $key;
                    }
                }
            }

            if (!empty($missingPrevious)) {
                $joined = implode(', ', $missingPrevious);
                throw new \InvalidArgumentException(
                    "Step sebelumnya ({$joined}) harus disetujui terlebih dahulu sebelum '{$targetLabel}'."
                );
            }
        }

        if (!empty($options['required_steps']) && is_array($options['required_steps'])) {
            $requiredKeys = self::parseStepList($options['required_steps'], $stepOrder, 'required_steps');
            $missingRequired = [];
            foreach ($requiredKeys as $key) {
                if ($key === $targetStepKey) {
                    continue;
                }
                $sig = $byKey->get($key);
                if (!$sig || $sig->status !== 'approved') {
                    $missingRequired[] = $shortLabels[$key] ?? $key;
                }
            }

            if (!empty($missingRequired)) {
                $joined = implode(', ', $missingRequired);
                throw new \InvalidArgumentException(
                    "Syarat step ({$joined}) belum disetujui sebelum '{$targetLabel}'."
                );
            }
        }
    }

    /**
     * Normalize a record date/datetime value into YYYY-MM-DD.
     */
    public static function normalizeDateString(mixed $value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Format YYYY-MM-DD into readable Indonesian date (e.g. "29 November 2026").
     */
    public static function formatEffectiveDateIndonesian(?string $effectiveDate): ?string
    {
        if (empty($effectiveDate)) {
            return null;
        }

        try {
            return Carbon::parse($effectiveDate)->locale('id')->translatedFormat('d F Y');
        } catch (\Throwable) {
            return $effectiveDate;
        }
    }

    /**
     * Determine whether a record's reference date meets the configured cutoff date (>=).
     */
    public static function isDateEffective(?string $effectiveDate, mixed $recordDate): bool
    {
        if (empty($effectiveDate)) {
            return true;
        }

        $normalized = self::normalizeDateString($recordDate);
        if ($normalized === null) {
            return false;
        }

        return $normalized >= $effectiveDate;
    }

    /**
     * Filter an Eloquent query to records on or after $effectiveDate.
     */
    public static function applyEffectiveDateFilter(
        Builder $query,
        ?string $effectiveDate,
        string $column = 'created_at',
        ?string $fallbackColumn = null
    ): void {
        if (empty($effectiveDate)) {
            return;
        }

        if ($fallbackColumn !== null) {
            $query->where(function (Builder $q) use ($effectiveDate, $column, $fallbackColumn) {
                $q->where(function (Builder $sub) use ($effectiveDate, $column) {
                    $sub->whereNotNull($column)->whereDate($column, '>=', $effectiveDate);
                })->orWhere(function (Builder $sub) use ($effectiveDate, $column, $fallbackColumn) {
                    $sub->whereNull($column)->whereDate($fallbackColumn, '>=', $effectiveDate);
                });
            });
            return;
        }

        $query->whereDate($column, '>=', $effectiveDate);
    }

    private static function wherePreviousStepsApproved(Builder $query, string $stepKey, array $stepOrder): void
    {
        $targetOrder = $stepOrder[$stepKey];
        foreach ($stepOrder as $prevKey => $prevOrder) {
            if ($prevOrder < $targetOrder) {
                self::whereStepApproved($query, $prevKey);
            }
        }
    }

    private static function whereStepApproved(Builder $query, string $stepKey): void
    {
        $query->whereHas('signatures', function (Builder $q) use ($stepKey) {
            $q->where('step_key', $stepKey)->where('status', 'approved');
        });
    }

    private static function whereStepPending(Builder $query, string $stepKey): void
    {
        $query->whereDoesntHave('signatures', function (Builder $q) use ($stepKey) {
            $q->where('step_key', $stepKey)->where('status', 'approved');
        });
    }
}
