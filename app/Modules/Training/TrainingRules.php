<?php

namespace App\Modules\Training;

use App\Modules\Document\Scanning\MalwareScanner;
use App\Modules\Document\UploadValidator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TrainingRules
{
    public function __construct(private readonly UploadValidator $validator, private readonly MalwareScanner $scanner) {}

    public static function fail(string $field, string $key, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __('trn::trn.errors.'.$key, $replace)]);
    }

    public static function date(mixed $value, string $field): string
    {
        $value = is_string($value) ? $value : '';

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) !== false ? $value : self::fail($field, 'date');
    }

    /** Berkas privat disk `training`. @return array{path: string, name: string, mime: string} */
    public function store(UploadedFile $file, string $field): array
    {
        try {
            $checked = $this->validator->validate($file, 'other');
        } catch (ValidationException $e) {
            throw ValidationException::withMessages([$field => collect($e->errors())->flatten()->all()]);
        }

        if (! $this->scanner->scan($file->getRealPath(), $checked['extension'])->isClean()) {
            self::fail($field, 'unsafe');
        }

        $path = 'files/'.now()->format('Y/m').'/'.Str::ulid().'.'.$checked['extension'];
        Storage::disk('training')->put($path, (string) file_get_contents($file->getRealPath()));

        return ['path' => $path, 'name' => $checked['name'], 'mime' => $checked['mime']];
    }
}
