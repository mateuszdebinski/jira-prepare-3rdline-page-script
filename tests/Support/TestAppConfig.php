<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Config\AppConfig;

final class TestAppConfig
{
    public static function create(array $overrides = []): AppConfig
    {
        $defaults = [
            'jiraUrl' => 'https://jira.example.com',
            'jiraEmail' => 'bot@example.com',
            'jiraToken' => 'token',
            'confluenceUrl' => 'https://confluence.example.com',
            'confluenceEmail' => 'bot@example.com',
            'confluenceToken' => 'token',
            'confluenceParentPageId' => '1',
            'reportJql' => '',
            'mainIssuePrefix' => 'ISD-',
            'linkedIssuePrefix' => 'IBX-',
            'historyPageLimit' => 250,
            'cacheTtl' => 60,
            'devCacheTtl' => 60,
            'humanActivityLookbackDays' => 14,
        ];

        $values = [...$defaults, ...$overrides];

        return new AppConfig(...$values);
    }
}
