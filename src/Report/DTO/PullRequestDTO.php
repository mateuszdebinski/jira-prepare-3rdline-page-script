<?php

declare(strict_types=1);

namespace App\Report\DTO;

final readonly class PullRequestDTO
{
    public function __construct(
        public string $title,
        public string $url,
        public int $approvals,
    ) {
    }
}
