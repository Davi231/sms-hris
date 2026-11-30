<?php

namespace Tests\Support\Models;

use App\Support\Approval\Approvable;
use App\Support\Scope\ScopedResource;
use Illuminate\Database\Eloquent\Model;

/** Transaksi uji yang melalui approval (pengganti batch payroll, permintaan tenaga, dst.). */
class ApprovalSubject extends Model implements Approvable, ScopedResource
{
    protected $table = 'guard_approval_subjects';

    protected $guarded = [];

    public $timestamps = false;

    public function creatorId(): int
    {
        return (int) $this->creator_id;
    }

    public function status(): string
    {
        return $this->approval_status;
    }

    public function scopeAttributes(): array
    {
        return array_filter(['site' => $this->site_id, 'project' => $this->project_id]);
    }

    public function approvalVersion(): int
    {
        return (int) $this->version;
    }
}
