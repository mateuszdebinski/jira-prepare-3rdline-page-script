<?php

declare(strict_types=1);

namespace App\Jira\Development;

use App\Atlassian\AtlassianGraphqlClient;
use App\Report\DTO\LinkedIssueDTO;
use App\Report\DTO\PullRequestDTO;
use Psr\Cache\InvalidArgumentException;

final readonly class JiraGraphqlDevelopmentProvider
    implements JiraDevelopmentProviderInterface
{
    public function __construct(
        private AtlassianGraphqlClient $client,
    )
    {
    }

    /**
     * @throws InvalidArgumentException
     */
    public function getPullRequests(
        LinkedIssueDTO $issue
    ): array
    {

        $response = $this->client->query(
            'DevDetailsDialog',
            file_get_contents(
                dirname(__DIR__, 3)
                . '/resources/graphql/dev-details-dialog.graphql'
            ),
            [
                'issueId' => $issue->id,
            ]
        );


        $result = [];

        $instances =
            $response['data']
            ['developmentInformation']
            ['details']
            ['instanceTypes']
            ?? [];

        foreach ($instances as $instance) {
            foreach ($instance['repository'] ?? [] as $repository) {
                foreach ($repository['pullRequests'] ?? [] as $pullRequest) {
                    if (str_starts_with($pullRequest['name'], 'Run regression for')) {
                        continue;
                    }

                    $approvedCount = count(
                        array_filter(
                            $pullRequest['reviewers'],
                            static fn(array $reviewer): bool => $reviewer['isApproved'] === true
                        )
                    );

                    $result[] =
                        new PullRequestDTO(
                            title: $pullRequest['name'],
                            url: $pullRequest['url'],
                            approvals: $approvedCount,
                        );
                }
            }
        }

        return $result;
    }
}