<?php

declare(strict_types=1);

namespace App\Jira;

use App\Jira\Development\JiraDevelopmentProviderInterface;
use App\Report\DTO\LinkedIssueDTO;

final readonly class JiraDevelopmentService
{
    public function __construct(
        private JiraDevelopmentProviderInterface $provider,
    ) {
    }

    public function getPullRequests(
        LinkedIssueDTO $issue,
    ): array {

        return $this->provider
            ->getPullRequests(
                $issue
            );
    }
}