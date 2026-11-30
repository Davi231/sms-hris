<?php

namespace App\Support\Audit;

use RuntimeException;

/** Penulisan audit untuk aksi kritis gagal: transaksi pemanggil harus batal. */
class AuditFailedException extends RuntimeException {}
