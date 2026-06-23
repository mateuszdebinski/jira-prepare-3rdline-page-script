<?php

declare(strict_types=1);

namespace App\Jira\Development;


use App\Report\DTO\LinkedIssueDTO;
use App\Report\DTO\PullRequestDTO;

interface JiraDevelopmentProviderInterface
{
    /**
     * @return PullRequestDTO[]
     */
    public function getPullRequests(
        LinkedIssueDTO $issue
    ): array;
}