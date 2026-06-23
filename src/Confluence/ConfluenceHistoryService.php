<?php

declare(strict_types=1);

namespace App\Confluence;

use App\Config\AppConfig;

final readonly class ConfluenceHistoryService
{
    public function __construct(
        private ConfluenceMeetingService $meetingService,
        private AppConfig $config,
    ) {
    }

    /**
     * @return string[]
     */
    public function getAlreadyReportedIssues(): array
    {
        $meeting =
            $this->meetingService
                ->getLatestMeeting();

        preg_match_all(
            sprintf(
                '/%s\d+/',
                preg_quote(
                    $this->config->mainIssuePrefix,
                    '/'
                )
            ),
            $meeting->content,
            $matches
        );

        return array_values(
            array_unique(
                $matches[0]
            )
        );
    }
}