# Filter tickets without human comment activity — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Stop false-positive report rows caused by "Automation for Jira" bot comments bumping a ticket's `updated` timestamp, by requiring evidence of a genuine human comment within a configurable lookback window before a main issue is added to the report.

**Architecture:** A new `JiraHumanActivityChecker` service inspects the 10 most recent comments of a main issue (via a new `JiraIssueRepository::getRecentComments()` method) and returns whether any of them was written by a non-bot account (`author.accountType !== 'app'`) within `HUMAN_COMMENT_LOOKBACK_DAYS` days. `ReportGenerator` calls it right after the existing `alreadyReported` check and skips the issue (same as an already-reported issue) when it returns `false`.

**Tech Stack:** PHP 8.3, Symfony HttpClient (incl. `MockHttpClient`/`MockResponse` for tests), PHPUnit 12.

## Global Constraints

- Only main issues (prefix `MAIN_ISSUE_PREFIX`, e.g. `ISD-`) are checked. Linked issues (`LINKED_ISSUE_PREFIX`) are out of scope.
- Bot detection is by `author.accountType === 'app'`, never by display name.
- Exactly the 10 most recent comments are inspected (not configurable).
- The lookback window is a new, independent config value `HUMAN_COMMENT_LOOKBACK_DAYS` (default `14`), unrelated to the contents of `REPORT_JQL`.
- A ticket with zero comments is filtered out (no evidence of human activity).
- Filtered tickets are skipped silently — same behavior as the existing `alreadyReported` skip, no extra logging.
- No caching is added for the new comment lookup (matches the existing uncached `getIssue()` calls).

---

### Task 1: Add `HUMAN_COMMENT_LOOKBACK_DAYS` config end-to-end

**Files:**
- Modify: `src/Config/AppConfig.php`
- Modify: `.env`
- Modify: `.env.example`
- Modify: `config/services.php`

**Interfaces:**
- Produces: `AppConfig::$humanActivityLookbackDays` (public readonly `int`), the last constructor parameter, consumed by Task 3's `JiraHumanActivityChecker`.

- [ ] **Step 1: Add the new property to `AppConfig`**

Edit `src/Config/AppConfig.php` — add `humanActivityLookbackDays` as the last constructor parameter:

```php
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

        public int    $humanActivityLookbackDays,

    )
    {
    }
}
```

- [ ] **Step 2: Add the env var to `.env` and `.env.example`**

Append to both `.env` and `.env.example` (right after `DEV_CACHE_TTL=86400`):

```
HUMAN_COMMENT_LOOKBACK_DAYS=14
```

- [ ] **Step 3: Pass the env var into `AppConfig` in `config/services.php`**

In `config/services.php`, in the `AppConfig::class` registration, add the new value as the last argument (matching the constructor order from Step 1):

```php
$container->register(AppConfig::class)
    ->setArguments([
        $_ENV['JIRA_URL'],
        $_ENV['JIRA_EMAIL'],
        $_ENV['JIRA_TOKEN'],

        $_ENV['CONFLUENCE_URL'],
        $_ENV['CONFLUENCE_EMAIL'],
        $_ENV['CONFLUENCE_TOKEN'],

        $_ENV['CONFLUENCE_PARENT_PAGE_ID'],

        $_ENV['REPORT_JQL'],

        $_ENV['MAIN_ISSUE_PREFIX'],
        $_ENV['LINKED_ISSUE_PREFIX'],

        (int) $_ENV['CONFLUENCE_HISTORY_PAGE_LIMIT'],

        (int) $_ENV['CACHE_TTL'],
        (int) $_ENV['DEV_CACHE_TTL'],

        (int) $_ENV['HUMAN_COMMENT_LOOKBACK_DAYS'],
    ])
    ->setPublic(true);
```

- [ ] **Step 4: Verify the container compiles and reads the new value**

Run:

```bash
php -r "
require __DIR__.'/config/bootstrap.php';
\$container = require __DIR__.'/config/services.php';
\$config = \$container->get(App\Config\AppConfig::class);
var_dump(\$config->humanActivityLookbackDays);
"
```

Expected: `int(14)` printed, no errors.

- [ ] **Step 5: Commit**

```bash
git add src/Config/AppConfig.php .env .env.example config/services.php
git commit -m "Add HUMAN_COMMENT_LOOKBACK_DAYS config value"
```

---

### Task 2: Test infrastructure + `JiraIssueRepository::getRecentComments()`

**Files:**
- Modify: `composer.json`
- Create: `phpunit.xml`
- Create: `tests/Support/TestAppConfig.php`
- Modify: `src/Jira/JiraIssueRepository.php`
- Create: `tests/Jira/JiraIssueRepositoryTest.php`

**Interfaces:**
- Consumes: `AppConfig` (Task 1), `JiraClient::get()` (existing).
- Produces:
  - `App\Tests\Support\TestAppConfig::create(array $overrides = []): AppConfig` — a fully-populated `AppConfig` for tests, reused by Tasks 3 and 4.
  - `JiraIssueRepository::getRecentComments(string $issueKey, int $maxResults = 10): array` — returns the `comments` array from `GET /rest/api/3/issue/{issueKey}/comment`, reused by Task 3.

- [ ] **Step 1: Register the test namespace in `composer.json`**

Edit `composer.json` — add an `autoload-dev` block right after the existing `autoload` block:

```json
    "autoload": {
        "psr-4": {
            "App\\": "src/"
        }
    },
    "autoload-dev": {
        "psr-4": {
            "App\\Tests\\": "tests/"
        }
    },
```

Run:

```bash
composer dump-autoload
```

- [ ] **Step 2: Create the PHPUnit config**

Create `phpunit.xml`:

```xml
<?xml version="1.0" encoding="UTF-8"?>
<phpunit xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"
         xsi:noNamespaceSchemaLocation="vendor/phpunit/phpunit/phpunit.xsd"
         bootstrap="vendor/autoload.php"
         colors="true">
    <testsuites>
        <testsuite name="default">
            <directory>tests</directory>
        </testsuite>
    </testsuites>
</phpunit>
```

- [ ] **Step 3: Create the shared `TestAppConfig` helper**

Create `tests/Support/TestAppConfig.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Config\AppConfig;

final class TestAppConfig
{
    public static function create(array $overrides = []): AppConfig
    {
        $defaults = [
            'jiraUrl' => 'https://jira.example.com',
            'jiraEmail' => 'bot@example.com',
            'jiraToken' => 'token',
            'confluenceUrl' => 'https://confluence.example.com',
            'confluenceEmail' => 'bot@example.com',
            'confluenceToken' => 'token',
            'confluenceParentPageId' => '1',
            'reportJql' => '',
            'mainIssuePrefix' => 'ISD-',
            'linkedIssuePrefix' => 'IBX-',
            'historyPageLimit' => 250,
            'cacheTtl' => 60,
            'devCacheTtl' => 60,
            'humanActivityLookbackDays' => 14,
        ];

        $values = [...$defaults, ...$overrides];

        return new AppConfig(...$values);
    }
}
```

- [ ] **Step 4: Write the failing test for `getRecentComments()`**

Create `tests/Jira/JiraIssueRepositoryTest.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Jira;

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

    public function testGetRecentCommentsReturnsEmptyArrayWhenResponseHasNoComments(): void
    {
        $httpClient = new MockHttpClient(
            static fn (): MockResponse => new MockResponse(json_encode([]))
        );

        $config = TestAppConfig::create();
        $repository = new JiraIssueRepository(
            new JiraClient($httpClient, $config),
            $config,
        );

        self::assertSame([], $repository->getRecentComments('ISD-1', 10));
    }
}
```

- [ ] **Step 5: Run the tests to verify they fail**

Run:

```bash
vendor/bin/phpunit tests/Jira/JiraIssueRepositoryTest.php
```

Expected: FAIL — `Call to undefined method App\Jira\JiraIssueRepository::getRecentComments()`.

- [ ] **Step 6: Implement `getRecentComments()`**

Edit `src/Jira/JiraIssueRepository.php` — add the new method (after `getIssue()`):

```php
    public function getRecentComments(
        string $issueKey,
        int $maxResults = 10,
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

        return $response['comments'] ?? [];
    }
```

- [ ] **Step 7: Run the tests to verify they pass**

Run:

```bash
vendor/bin/phpunit tests/Jira/JiraIssueRepositoryTest.php
```

Expected: `OK (2 tests, ...)`.

- [ ] **Step 8: Commit**

```bash
git add composer.json composer.lock phpunit.xml tests/Support/TestAppConfig.php src/Jira/JiraIssueRepository.php tests/Jira/JiraIssueRepositoryTest.php
git commit -m "Add JiraIssueRepository::getRecentComments() with PHPUnit test infra"
```

---

### Task 3: `JiraHumanActivityChecker`

**Files:**
- Create: `src/Jira/JiraHumanActivityChecker.php`
- Create: `tests/Jira/JiraHumanActivityCheckerTest.php`
- Modify: `config/services.php`

**Interfaces:**
- Consumes: `JiraIssueRepository::getRecentComments()` (Task 2), `AppConfig::$humanActivityLookbackDays` (Task 1).
- Produces: `JiraHumanActivityChecker::hasRecentHumanComment(string $issueKey): bool`, consumed by Task 4's `ReportGenerator`.

- [ ] **Step 1: Write the failing tests**

Note: the spec also mentions a "comment created exactly at the threshold" case. That case isn't
tested here because it would be flaky by construction — the checker computes its own `now`
internally at call time, a few microseconds after the test computes the comment's `created`
timestamp, so an exact-equality boundary can't be reproduced deterministically. The 4 cases below
cover the same behavior (bot-only, too-old, within-window) without relying on exact timing.

Create `tests/Jira/JiraHumanActivityCheckerTest.php`:

```php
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
```

- [ ] **Step 2: Run the tests to verify they fail**

Run:

```bash
vendor/bin/phpunit tests/Jira/JiraHumanActivityCheckerTest.php
```

Expected: FAIL — `Class "App\Jira\JiraHumanActivityChecker" not found`.

- [ ] **Step 3: Implement `JiraHumanActivityChecker`**

Create `src/Jira/JiraHumanActivityChecker.php`:

```php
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

            $created = new \DateTimeImmutable(
                $comment['created']
            );

            if ($created >= $threshold) {
                return true;
            }
        }

        return false;
    }
}
```

- [ ] **Step 4: Run the tests to verify they pass**

Run:

```bash
vendor/bin/phpunit tests/Jira/JiraHumanActivityCheckerTest.php
```

Expected: `OK (4 tests, ...)`.

- [ ] **Step 5: Register the service in the container**

Edit `config/services.php` — add the import and, in the `Jira` section (after the `JiraDevelopmentService::class` autowire block), register the new service:

```php
use App\Jira\JiraHumanActivityChecker;
```

```php
$container->autowire(
    JiraHumanActivityChecker::class
)->setPublic(true);
```

- [ ] **Step 6: Verify the container still compiles**

Run:

```bash
php -r "
require __DIR__.'/config/bootstrap.php';
\$container = require __DIR__.'/config/services.php';
var_dump(\$container->get(App\Jira\JiraHumanActivityChecker::class) instanceof App\Jira\JiraHumanActivityChecker);
"
```

Expected: `bool(true)`.

- [ ] **Step 7: Commit**

```bash
git add src/Jira/JiraHumanActivityChecker.php tests/Jira/JiraHumanActivityCheckerTest.php config/services.php
git commit -m "Add JiraHumanActivityChecker"
```

---

### Task 4: Wire the checker into `ReportGenerator`

**Files:**
- Modify: `src/Report/ReportGenerator.php`
- Create: `tests/Support/FakeJiraDevelopmentProvider.php`
- Create: `tests/Report/ReportGeneratorTest.php`

**Interfaces:**
- Consumes: `JiraHumanActivityChecker::hasRecentHumanComment()` (Task 3), `TestAppConfig::create()` (Task 2), `JiraDevelopmentProviderInterface` (existing).
- Produces: `ReportGenerator` now requires a 6th constructor argument, `JiraHumanActivityChecker $activityChecker` — this is the final task, nothing downstream depends on it further.

- [ ] **Step 1: Write the failing test**

Create `tests/Support/FakeJiraDevelopmentProvider.php`:

```php
<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Jira\Development\JiraDevelopmentProviderInterface;
use App\Report\DTO\LinkedIssueDTO;

final class FakeJiraDevelopmentProvider implements JiraDevelopmentProviderInterface
{
    private int $calls = 0;

    public function getPullRequests(LinkedIssueDTO $issue): array
    {
        $this->calls++;

        return [];
    }

    public function callCount(): int
    {
        return $this->calls;
    }
}
```

Create `tests/Report/ReportGeneratorTest.php`:

```php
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
            if (str_contains($url, 'folders/1/direct-children')) {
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
```

- [ ] **Step 2: Run the test to verify it fails**

Run:

```bash
vendor/bin/phpunit tests/Report/ReportGeneratorTest.php
```

Expected: FAIL — `Too few arguments to function App\Report\ReportGenerator::__construct(), 5 passed and at least 6 expected`.

- [ ] **Step 3: Wire the checker into `ReportGenerator`**

Edit `src/Report/ReportGenerator.php`:

```php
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
```

Also add the import at the top of the file:

```php
use App\Jira\JiraHumanActivityChecker;
```

- [ ] **Step 4: Run the test to verify it passes**

Run:

```bash
vendor/bin/phpunit tests/Report/ReportGeneratorTest.php
```

Expected: `OK (1 test, ...)`.

- [ ] **Step 5: Run the full test suite**

Run:

```bash
vendor/bin/phpunit
```

Expected: all tests pass (`JiraIssueRepositoryTest`, `JiraHumanActivityCheckerTest`, `ReportGeneratorTest`).

- [ ] **Step 6: Verify the real container still wires `ReportGenerator` correctly**

Run:

```bash
php -r "
require __DIR__.'/config/bootstrap.php';
\$container = require __DIR__.'/config/services.php';
var_dump(\$container->get(App\Report\ReportGenerator::class) instanceof App\Report\ReportGenerator);
"
```

Expected: `bool(true)` — confirms `ReportGenerator`'s autowired 6th argument resolves against the container (i.e. `JiraHumanActivityChecker` from Task 3 is correctly registered).

- [ ] **Step 7: Commit**

```bash
git add src/Report/ReportGenerator.php tests/Support/FakeJiraDevelopmentProvider.php tests/Report/ReportGeneratorTest.php
git commit -m "Filter out main issues without recent human comment activity"
```
