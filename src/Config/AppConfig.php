<?php

declare(strict_types=1);

namespace App\Config;

final readonly class AppConfig
{
    public function __construct(
        public string $jiraUrl,
        public string $jiraEmail,
        public string $jiraToken,

        public string $confluenceUrl,
        public string $confluenceEmail,
        public string $confluenceToken,

        public string $confluenceParentPageId,

        public string $reportJql,

        public string $mainIssuePrefix,
        public string $linkedIssuePrefix,

        public int    $historyPageLimit,

        public int    $cacheTtl,
        public int    $devCacheTtl,

        public string $outputDir,
        public string $historyFile,
    )
    {
    }
}