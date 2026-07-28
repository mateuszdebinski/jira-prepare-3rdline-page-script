<?php

declare(strict_types=1);

namespace App\Report;

use App\Config\AppConfig;
use App\Confluence\ConfluenceHistoryService;
use App\Jira\JiraDevelopmentService;
use App\Jira\JiraHumanActivityChecker;
use App\Jira\JiraIssueRepository;
use App\Jira\JiraLinkedIssueResolver;
use App\Report\DTO\ReportResultDTO;
use App\Report\DTO\ReportRowDTO;

final readonly class ReportGenerator
{
    public function __construct(
        private JiraIssueRepository $jiraRepository,
        private JiraLinkedIssueResolver $resolver,
        private JiraDevelopmentService $developmentService,
        private ConfluenceHistoryService $historyService,
        private AppConfig $config,
        private JiraHumanActivityChecker $activityChecker,
    ) {
    }

    public function generate(): ReportResultDTO
    {
        $alreadyReported = array_flip(
            $this->historyService
                ->getAlreadyReportedIssues()
        );

        $rows = [];

        $linkedIssueCount = 0;
        $pullRequestCount = 0;

        $mainIssues =
            $this->jiraRepository
                ->findMainIssues(
                    $this->config->reportJql
                );

        foreach ($mainIssues as $mainIssue) {
            if (isset($alreadyReported[$mainIssue->key])
            ) {
                continue;
            }

            if (!$this->activityChecker->hasRecentHumanComment($mainIssue->key)) {
                continue;
            }

            $linkedIssues =
                $this->resolver
                    ->resolve(
                        $mainIssue
                    );

            $pullRequests = [];

            foreach ($linkedIssues as $linkedIssue) {
                $prs =
                    $this->developmentService
                        ->getPullRequests(
                            $linkedIssue
                        );

                if (empty($prs)) {
                    continue;
                }

                $pullRequests = [
                    ...$pullRequests,
                    ...$prs,
                ];


            }
            $pullRequestCount += count($pullRequests);
            $linkedIssueCount +=
                count($linkedIssues);

            $rows[] =
                new ReportRowDTO(
                    mainIssue: $mainIssue,
                    linkedIssues: $linkedIssues,
                    pullRequests: $pullRequests,
                );
        }

        return new ReportResultDTO(
            rows: $rows,
            totalMainIssues: count($rows),
            totalLinkedIssues: $linkedIssueCount,
            totalPullRequests: $pullRequestCount,
        );
    }
}