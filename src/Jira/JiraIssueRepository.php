<?php

declare(strict_types=1);

namespace App\Jira;

use App\Config\AppConfig;
use App\Exception\JiraException;
use App\Report\DTO\MainIssueDTO;

final readonly class JiraIssueRepository
{
    public function __construct(
        private JiraClient $client,
        private AppConfig $config,
    ) {
    }

    public function findByJql(
        string $jql,
        int $maxResults = 100,
    ): array {

        return $this->client->post(
            '/rest/api/3/search/jql',
            [
                'jql' => $jql,
                'maxResults' => $maxResults,
                'fields' => [
                    'summary',
                    'status',
                    'assignee',
                    'issuelinks',
                ],
            ]
        );
    }

    /**
     * @return MainIssueDto[]
     */
    public function findMainIssues(
        string $jql,
    ): array {

        $response = $this->findByJql($jql);

        $issues = [];

        foreach (
            $response['issues'] ?? []
            as $issue
        ) {
            $issues[] =
                $this->createMainIssueDto(
                    $issue
                );
        }

        return $issues;
    }

    public function getIssue(
        string $issueKey,
    ): array {

        return $this->client->get(
            sprintf(
                '/rest/api/3/issue/%s',
                $issueKey
            ),
            [
                'fields' => implode(',', [
                    'summary',
                    'status',
                    'assignee',
                    'issuelinks',
                ]),
            ]
        );
    }

    public function getRecentComments(
        string $issueKey,
        int $maxResults,
    ): array {

        $response = $this->client->get(
            sprintf(
                '/rest/api/3/issue/%s/comment',
                $issueKey
            ),
            [
                'orderBy' => '-created',
                'maxResults' => $maxResults,
            ]
        );

        if (!array_key_exists('comments', $response)) {
            throw new JiraException(
                sprintf('Unexpected comment response for issue %s', $issueKey)
            );
        }

        return $response['comments'];
    }

    private function createMainIssueDto(
        array $issue,
    ): MainIssueDTO {

        return new MainIssueDTO(
            id: (string)$issue['id'],
            key: $issue['key'],
            summary:
            $issue['fields']['summary']
            ?? '',
            url: sprintf(
                '%s/browse/%s',
                rtrim(
                    $this->config->jiraUrl,
                    '/'
                ),
                $issue['key']
            )
        );
    }
}