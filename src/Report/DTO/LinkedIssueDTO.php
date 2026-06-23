<?php

declare(strict_types=1);

namespace App\Report\DTO;

final readonly class LinkedIssueDTO
{
    public function __construct(
        public string $id,
        public string $key,
        public string $summary,
        public string $url,
        public ?string $assignee,
        public string $status,
    ) {
    }
}