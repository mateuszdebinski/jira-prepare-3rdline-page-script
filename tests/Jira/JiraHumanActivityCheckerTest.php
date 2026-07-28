<?php

declare(strict_types=1);

namespace App\Tests\Jira;

use App\Jira\JiraClient;
use App\Jira\JiraHumanActivityChecker;
use App\Jira\JiraIssueRepository;
use App\Tests\Support\TestAppConfig;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class JiraHumanActivityCheckerTest extends TestCase
{
    public function testReturnsFalseWhenThereAreNoComments(): void
    {
        self::assertFalse(
            $this->checkerWithComments([])->hasRecentHumanComment('ISD-1')
        );
    }

    public function testReturnsFalseWhenAllCommentsAreFromTheBot(): void
    {
        $comments = [
            $this->comment(accountType: 'app', daysAgo: 1),
            $this->comment(accountType: 'app', daysAgo: 5),
        ];

        self::assertFalse(
            $this->checkerWithComments($comments)->hasRecentHumanComment('ISD-1')
        );
    }

    public function testReturnsFalseWhenTheOnlyHumanCommentIsOlderThanTheLookbackWindow(): void
    {
        $comments = [
            $this->comment(accountType: 'atlassian', daysAgo: 20),
        ];

        self::assertFalse(
            $this->checkerWithComments($comments)->hasRecentHumanComment('ISD-1')
        );
    }

    public function testReturnsTrueWhenAHumanCommentedWithinTheLookbackWindow(): void
    {
        $comments = [
            $this->comment(accountType: 'app', daysAgo: 1),
            $this->comment(accountType: 'atlassian', daysAgo: 2),
            $this->comment(accountType: 'app', daysAgo: 6),
        ];

        self::assertTrue(
            $this->checkerWithComments($comments)->hasRecentHumanComment('ISD-1')
        );
    }

    public function testSkipsCommentsWithMissingOrMalformedCreatedFieldWithoutCrashing(): void
    {
        $comments = [
            ['author' => ['accountType' => 'atlassian']],
            ['author' => ['accountType' => 'atlassian'], 'created' => 'not-a-date'],
            $this->comment(accountType: 'atlassian', daysAgo: 2),
        ];

        self::assertTrue(
            $this->checkerWithComments($comments)->hasRecentHumanComment('ISD-1')
        );
    }

    private function comment(string $accountType, int $daysAgo): array
    {
        return [
            'author' => ['accountType' => $accountType],
            'created' => (new \DateTimeImmutable())
                ->modify(sprintf('-%d days', $daysAgo))
                ->format(DATE_ATOM),
        ];
    }

    private function checkerWithComments(array $comments): JiraHumanActivityChecker
    {
        $httpClient = new MockHttpClient(
            static fn (): MockResponse => new MockResponse(
                json_encode(['comments' => $comments])
            )
        );

        $config = TestAppConfig::create(['humanActivityLookbackDays' => 14]);

        $repository = new JiraIssueRepository(
            new JiraClient($httpClient, $config),
            $config,
        );

        return new JiraHumanActivityChecker($repository, $config);
    }
}
