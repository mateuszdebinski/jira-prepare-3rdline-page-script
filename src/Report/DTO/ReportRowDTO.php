<?php

declare(strict_types=1);

namespace App\Report\DTO;

final readonly class ReportRowDTO
{
    /**
     * @param LinkedIssueDTO[] $linkedIssues
     * @param array<string, PullRequestDTO[]> $pullRequests
     */
    public function __construct(
        public MainIssueDTO $mainIssue,
        public array $linkedIssues,
        public array $pullRequests,
    ) {
    }
}