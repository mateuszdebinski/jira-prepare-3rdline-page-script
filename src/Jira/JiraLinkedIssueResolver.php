<?php

declare(strict_types=1);

namespace App\Jira;

use App\Config\AppConfig;
use App\Report\DTO\LinkedIssueDTO;
use App\Report\DTO\MainIssueDTO;

final readonly class JiraLinkedIssueResolver
{
    public function __construct(
        private JiraIssueRepository $repository,
        private AppConfig $config,
    ) {
    }

    /**
     * @return LinkedIssueDTO[]
     */
    public function resolve(
        MainIssueDTO $mainIssue,
    ): array {

        $issue =
            $this->repository
                ->getIssue(
                    $mainIssue->key
                );

        $result = [];

        foreach (
            $issue['fields']['issuelinks']
            ?? []
            as $link
        ) {

            $linkedKey =
                $link['outwardIssue']['key']
                ?? $link['inwardIssue']['key']
                ?? null;

            if ($linkedKey === null) {
                continue;
            }

            if (
                !str_starts_with(
                    $linkedKey,
                    $this->config->linkedIssuePrefix
                )
            ) {
                continue;
            }

            $linkedIssue =
                $this->repository
                    ->getIssue(
                        $linkedKey
                    );

            $result[] =
                new LinkedIssueDTO(
                    id: (string)$linkedIssue['id'],
                    key: $linkedIssue['key'],
                    summary:
                    $linkedIssue['fields']['summary']
                    ?? '',
                    url: sprintf(
                        '%s/browse/%s',
                        rtrim(
                            $this->config->jiraUrl,
                            '/'
                        ),
                        $linkedIssue['key']
                    ),
                    assignee:
                    $linkedIssue['fields']['assignee']['displayName']
                    ?? null,
                    status:
                    $linkedIssue['fields']['status']['name']
                    ?? ''
                );
        }

        return $result;
    }
}