<?php

namespace App\Support\Approval;

/**
 * Transaksi yang melalui approval. Dipakai ApprovalEngine untuk memeriksa
 * konflik self-approval (PRD aturan 4, L.1 langkah 4).
 *
 * TODO APR: transisi status, scope approver, dan snapshot workflow ditambahkan
 * oleh modul APR; kontrak ini sengaja minimal.
 */
interface Approvable
{
    /** ID user pembuat transaksi. */
    public function creatorId(): int;

    /** Status approval bersama: draft, submitted, in_review, approved, rejected, returned, cancelled. */
    public function status(): string;
}
