<?php

namespace App\Modules\Attendance;

/**
 * Kelompok izin ATT (matriks PRD bagian L). Pemeriksaan "salah satu izin" memakai App\Modules\Shift\ShiftAccess (aturan yang sama). TODO-DEC-08
 */
final class AttendanceAccess
{
    public const VIEW = ['ATT.view'];

    public const REVIEW = ['ATT.review'];

    /** Mengajukan koreksi atas nama orang lain. */
    public const CORRECT = ['ATT.correct', 'ATT.manage'];

    public const CONFIGURE = ['ATT.configure', 'ATT.manage'];

    public const IMPORT = ['ATT.import', 'ATT.manage'];
}
