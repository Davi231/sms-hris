<?php

namespace App\Modules\Document\Exceptions;

use RuntimeException;

class FinalDocumentException extends RuntimeException
{
    public static function make(): self
    {
        return new self('Versi dokumen final tidak dapat diubah atau dihapus.');
    }
}
