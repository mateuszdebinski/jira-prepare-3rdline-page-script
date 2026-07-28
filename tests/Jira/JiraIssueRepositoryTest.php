<?php

declare(strict_types=1);

namespace App\Tests\Jira;

use App\Exception\JiraException;
use App\Jira\JiraClient;
use App\Jira\JiraIssueRepository;
use App\Tests\Support\TestAppConfig;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class JiraIssueRepositoryTest extends TestCase
{
    public function testGetRecentCommentsSendsCorrectRequestAndParsesResponse(): void
    {
        $capturedMethod = null;
        $capturedUrl = null;

        $httpClient = new MockHttpClient(
            function (string $method, string $url) use (&$capturedMethod, &$capturedUrl): MockResponse {
                $capturedMethod = $method;
                $capturedUrl = $url;

                return new MockResponse(json_encode([
                    'comments' => [
                        ['id' => '1', 'created' => '2026-07-01T10:00:00.000+0000'],
                    ],
                ]));
            }
        );

        $config = TestAppConfig::create();
        $repository = new JiraIssueRepository(
            new JiraClient($httpClient, $config),
            $config,
        );

        $comments = $repository->getRecentComments('ISD-1', 10);

        self::assertSame('GET', $capturedMethod);
        self::assertStringContainsString('/rest/api/3/issue/ISD-1/comment', $capturedUrl);
        self::assertStringContainsString('orderBy=-created', $capturedUrl);
        self::assertStringContainsString('maxResults=10', $capturedUrl);
        self::assertCount(1, $comments);
        self::assertSame('1', $comments[0]['id']);
    }

    public function testGetRecentCommentsReturnsEmptyArrayWhenResponseHasGenuinelyNoComments(): void
    {
        $httpClient = new MockHttpClient(
            static fn (): MockResponse => new MockResponse(json_encode(['comments' => []]))
        );

        $config = TestAppConfig::create();
        $repository = new JiraIssueRepository(
            new JiraClient($httpClient, $config),
            $config,
        );

        self::assertSame([], $repository->getRecentComments('ISD-1', 10));
    }

    public function testGetRecentCommentsThrowsWhenResponseIsAnErrorBodyWithoutCommentsKey(): void
    {
        $httpClient = new MockHttpClient(
            static fn (): MockResponse => new MockResponse(
                json_encode(['errorMessages' => ['Issue does not exist']])
            )
        );

        $config = TestAppConfig::create();
        $repository = new JiraIssueRepository(
            new JiraClient($httpClient, $config),
            $config,
        );

        $this->expectException(JiraException::class);

        $repository->getRecentComments('ISD-1', 10);
    }
}
