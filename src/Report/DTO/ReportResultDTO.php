<?php

declare(strict_types=1);

namespace App\Report\DTO;

final readonly class ReportResultDTO
{
    /**
     * @param ReportRowDTO[] $rows
     */
    public function __construct(
        public array $rows,
        public int $totalMainIssues,
        public int $totalLinkedIssues,
        public int $totalPullRequests,
    ) {
    }
}