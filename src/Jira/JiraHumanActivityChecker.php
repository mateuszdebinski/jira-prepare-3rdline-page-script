<?php

declare(strict_types=1);

namespace App\Jira;

use App\Config\AppConfig;

final readonly class JiraHumanActivityChecker
{
    private const int MAX_COMMENTS_CHECKED = 10;

    public function __construct(
        private JiraIssueRepository $repository,
        private AppConfig $config,
    ) {
    }

    public function hasRecentHumanComment(
        string $issueKey,
    ): bool {

        $comments = $this->repository->getRecentComments(
            $issueKey,
            self::MAX_COMMENTS_CHECKED
        );

        $threshold = new \DateTimeImmutable(
            sprintf(
                '-%d days',
                $this->config->humanActivityLookbackDays
            )
        );

        foreach ($comments as $comment) {
            if (($comment['author']['accountType'] ?? null) === 'app') {
                continue;
            }

            $createdRaw = $comment['created'] ?? null;

            if (!is_string($createdRaw)) {
                continue;
            }

            try {
                $created = new \DateTimeImmutable($createdRaw);
            } catch (\Exception) {
                continue;
            }

            if ($created >= $threshold) {
                return true;
            }
        }

        return false;
    }
}
