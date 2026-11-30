<?php

namespace App\Support\Scope;

use Illuminate\Auth\Access\Response;

final class AccessDecision
{
    private function __construct(
        public readonly bool $allowed,
        public readonly ?DenialReason $reason = null,
        public readonly ?int $assignmentId = null,
    ) {}

    public static function allow(?int $assignmentId = null): self
    {
        return new self(true, null, $assignmentId);
    }

    public static function deny(DenialReason $reason): self
    {
        return new self(false, $reason);
    }

    public function toResponse(): Response
    {
        if ($this->allowed) {
            return Response::allow();
        }

        return $this->reason->httpStatus() === 404 ? Response::denyAsNotFound() : Response::deny()->withStatus($this->reason->httpStatus());
    }
}
