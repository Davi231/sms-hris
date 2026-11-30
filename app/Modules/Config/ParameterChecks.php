<?php

namespace App\Modules\Config;

use App\Modules\Config\Models\SystemParameter;
use App\Support\Locale\DateText;
use App\Support\Time\BusinessDate;
use Illuminate\Validation\ValidationException;

/** Pemeriksaan satu versi sebelum Validated dan sekali lagi sebelum Approved: rentang, tanggal efektif, konflik. */
class ParameterChecks
{
    public function __construct(private readonly Parameters $parameters, private readonly ParameterValidator $validator) {}

    /** @return list<string> */
    public function errors(SystemParameter $row): array
    {
        $definition = $this->parameters->definition($row->key);
        $errors = $this->validator->errors($definition, $row->value);

        if ($row->effective_from->toDateString() < BusinessDate::today()) {
            $errors[] = __('cfg::cfg.errors.date_past');
        }

        $conflict = SystemParameter::query()->where('key', $row->key)->where('status', 'approved')->where('id', '!=', $row->id)
            ->whereDate('effective_from', $row->effective_from->toDateString())->exists();

        if ($conflict) {
            $errors[] = __('cfg::cfg.errors.conflict', ['date' => DateText::date($row->effective_from)]);
        }

        return $errors;
    }

    /** @throws ValidationException */
    public function assert(SystemParameter $row): void
    {
        if ($errors = $this->errors($row)) {
            throw ValidationException::withMessages(['value' => $errors]);
        }
    }
}
