<?php

declare(strict_types=1);

namespace App\Tests\Report;

use App\Confluence\ConfluenceClient;
use App\Confluence\ConfluenceHistoryService;
use App\Confluence\ConfluenceMeetingService;
use App\Jira\JiraClient;
use App\Jira\JiraDevelopmentService;
use App\Jira\JiraHumanActivityChecker;
use App\Jira\JiraIssueRepository;
use App\Jira\JiraLinkedIssueResolver;
use App\Report\ReportGenerator;
use App\Tests\Support\FakeJiraDevelopmentProvider;
use App\Tests\Support\TestAppConfig;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ReportGeneratorTest extends TestCase
{
    public function testSkipsMainIssuesWithoutRecentHumanCommentAndKeepsTheRest(): void
    {
        $config = TestAppConfig::create();

        $jiraHttpClient = new MockHttpClient($this->jiraResponseFactory());
        $confluenceHttpClient = new MockHttpClient($this->confluenceResponseFactory());

        $issueRepository = new JiraIssueRepository(
            new JiraClient($jiraHttpClient, $config),
            $config,
        );

        $developmentProvider = new FakeJiraDevelopmentProvider();

        $reportGenerator = new ReportGenerator(
            $issueRepository,
            new JiraLinkedIssueResolver($issueRepository, $config),
            new JiraDevelopmentService($developmentProvider),
            new ConfluenceHistoryService(
                new ConfluenceMeetingService(
                    new ConfluenceClient($confluenceHttpClient, $config),
                    $config,
                ),
                $config,
            ),
            $config,
            new JiraHumanActivityChecker($issueRepository, $config),
        );

        $result = $reportGenerator->generate();

        self::assertSame(1, $result->totalMainIssues);
        self::assertSame('ISD-2', $result->rows[0]->mainIssue->key);
        self::assertSame(1, $result->totalLinkedIssues);
        self::assertSame(
            1,
            $developmentProvider->callCount(),
            'getPullRequests() must be called exactly once, for ISD-2\'s single linked issue'
        );
    }

    private function jiraResponseFactory(): \Closure
    {
        return function (string $method, string $url): MockResponse {
            if ($method === 'POST' && str_contains($url, '/search/jql')) {
                return new MockResponse(json_encode([
                    'issues' => [
                        ['id' => '1', 'key' => 'ISD-1', 'fields' => ['summary' => 'No human activity']],
                        ['id' => '2', 'key' => 'ISD-2', 'fields' => ['summary' => 'Has human activity']],
                    ],
                ]));
            }

            if (str_contains($url, '/issue/ISD-1/comment')) {
                return new MockResponse(json_encode([
                    'comments' => [
                        [
                            'author' => ['accountType' => 'app'],
                            'created' => (new \DateTimeImmutable())->modify('-1 day')->format(DATE_ATOM),
                        ],
                    ],
                ]));
            }

            if (str_contains($url, '/issue/ISD-2/comment')) {
                return new MockResponse(json_encode([
                    'comments' => [
                        [
                            'author' => ['accountType' => 'atlassian'],
                            'created' => (new \DateTimeImmutable())->modify('-1 day')->format(DATE_ATOM),
                        ],
                    ],
                ]));
            }

            if (str_contains($url, '/issue/ISD-2')) {
                return new MockResponse(json_encode([
                    'id' => '2',
                    'key' => 'ISD-2',
                    'fields' => [
                        'summary' => 'Has human activity',
                        'issuelinks' => [
                            ['outwardIssue' => ['key' => 'IBX-501']],
                        ],
                    ],
                ]));
            }

            if (str_contains($url, '/issue/IBX-501')) {
                return new MockResponse(json_encode([
                    'id' => '501',
                    'key' => 'IBX-501',
                    'fields' => [
                        'summary' => 'Linked issue',
                        'status' => ['name' => 'In Progress'],
                    ],
                ]));
            }

            throw new \RuntimeException(sprintf(
                'Unexpected Jira request: %s %s (ISD-1 must never be fetched past its comments)',
                $method,
                $url
            ));
        };
    }

    private function confluenceResponseFactory(): \Closure
    {
        return function (string $method, string $url): MockResponse {
            if (str_contains($url, 'pages/1/direct-children')) {
                return new MockResponse(json_encode([
                    'results' => [
                        ['id' => '10', 'title' => '2026-', 'type' => 'folder'],
                    ],
                ]));
            }

            if (str_contains($url, 'folders/10/direct-children')) {
                return new MockResponse(json_encode([
                    'results' => [
                        ['id' => '20', 'title' => '2026.07.21', 'type' => 'page', 'status' => 'current'],
                    ],
                ]));
            }

            if (str_contains($url, '/pages/20')) {
                return new MockResponse(json_encode([
                    'body' => ['storage' => ['value' => '<p>Nothing reported yet.</p>']],
                ]));
            }

            throw new \RuntimeException('Unexpected Confluence request: ' . $method . ' ' . $url);
        };
    }
}
