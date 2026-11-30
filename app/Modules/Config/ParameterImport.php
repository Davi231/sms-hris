<?php

namespace App\Modules\Config;

use App\Modules\Config\Models\SystemParameter;
use App\Support\Time\BusinessDate;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

/**
 * Pembaca dan pemeriksa berkas impor (CFG-003). Berkas dibaca di memori (tidak disimpan), maksimal 256 KB dan 200 baris,
 * format JSON (daftar objek) atau CSV dengan kolom key,value,effective_from[,reason].
 */
class ParameterImport
{
    public const MAX_BYTES = 262144;

    public const MAX_ROWS = 200;

    public function __construct(private readonly Parameters $parameters, private readonly ParameterValidator $validator) {}

    /** @return list<array{key: mixed, value: mixed, effective_from: mixed, reason: mixed}> */
    public function parse(string $content, string $format): array
    {
        if (strlen($content) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => __('cfg::cfg.errors.import_too_large')]);
        }

        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $rows = $format === 'csv' ? $this->csv($content) : $this->json($content);

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => __('cfg::cfg.errors.import_empty')]);
        }

        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => __('cfg::cfg.errors.import_too_many', ['max' => self::MAX_ROWS])]);
        }

        return $rows;
    }

    /**
     * Memeriksa satu baris tanpa menulis apa pun.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, true>  $seen  kunci yang sudah muncul di berkas ini
     * @return array{line: int, key: string, value: mixed, current: mixed, effective_from: ?string, reason: ?string, errors: list<string>}
     */
    public function evaluate(array $row, int $line, array &$seen): array
    {
        $key = (string) ($row['key'] ?? '');
        $out = ['line' => $line, 'key' => $key, 'value' => null, 'current' => null, 'effective_from' => null, 'reason' => isset($row['reason']) && $row['reason'] !== '' ? mb_substr((string) $row['reason'], 0, 500) : null, 'errors' => []];

        if (! $this->parameters->has($key)) {
            $out['errors'][] = __('cfg::cfg.errors.unknown_key');

            return $out;
        }

        $definition = $this->parameters->definition($key);
        $out['current'] = $this->parameters->get($key);

        try {
            $out['value'] = $this->validator->cast($definition, $row['value'] ?? null);
            array_push($out['errors'], ...$this->validator->errors($definition, $out['value']));
        } catch (InvalidArgumentException $e) {
            $out['errors'][] = $e->getMessage();
        }

        try {
            $out['effective_from'] = Carbon::parse((string) ($row['effective_from'] ?? ''))->toDateString();

            if ($out['effective_from'] < BusinessDate::today()) {
                $out['errors'][] = __('cfg::cfg.errors.date_past');
            }
        } catch (Throwable) {
            $out['errors'][] = __('cfg::cfg.errors.date_invalid');
        }

        if (isset($seen[$key])) {
            $out['errors'][] = __('cfg::cfg.errors.import_duplicate');
        }
        $seen[$key] = true;

        if (SystemParameter::query()->where('key', $key)->whereIn('status', ['draft', 'validated'])->exists()) {
            $out['errors'][] = __('cfg::cfg.errors.open_exists', ['key' => $key]);
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function json(string $content): array
    {
        $data = json_decode($content, true);

        if (! is_array($data) || ! array_is_list($data) || array_filter($data, fn ($r) => ! is_array($r)) !== []) {
            throw ValidationException::withMessages(['file' => __('cfg::cfg.errors.import_unreadable')]);
        }

        return $data;
    }

    /** @return list<array<string, mixed>> */
    private function csv(string $content): array
    {
        $lines = array_values(array_filter(preg_split('/\r\n|\n|\r/', $content), fn ($l) => trim($l) !== ''));
        $header = array_map(fn ($h) => strtolower(trim($h)), str_getcsv(array_shift($lines) ?? ''));

        if (array_diff(['key', 'value', 'effective_from'], $header) !== []) {
            throw ValidationException::withMessages(['file' => __('cfg::cfg.errors.import_columns')]);
        }

        return array_map(function ($line) use ($header) {
            $cells = str_getcsv($line);

            return array_combine($header, array_pad(array_slice($cells, 0, count($header)), count($header), ''));
        }, $lines);
    }
}
