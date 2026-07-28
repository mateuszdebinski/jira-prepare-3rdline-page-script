<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Jira\Development\JiraDevelopmentProviderInterface;
use App\Report\DTO\LinkedIssueDTO;

final class FakeJiraDevelopmentProvider implements JiraDevelopmentProviderInterface
{
    private int $calls = 0;

    public function getPullRequests(LinkedIssueDTO $issue): array
    {
        $this->calls++;

        return [];
    }

    public function callCount(): int
    {
        return $this->calls;
    }
}
