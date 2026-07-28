<?php

declare(strict_types=1);

use App\Atlassian\AtlassianGraphqlClient;
use App\Command\GenerateMeetingReportCommand;
use App\Config\AppConfig;
use App\Confluence\ConfluenceMeetingService;
use App\Confluence\ConfluenceClient;
use App\Confluence\ConfluenceHistoryService;
use App\Confluence\ConfluencePageRepository;
use App\Confluence\ConfluenceDraftCreator;
use App\Jira\Development\JiraDevelopmentProviderInterface;
use App\Jira\Development\JiraGraphqlDevelopmentProvider;
use App\Jira\JiraClient;
use App\Jira\JiraDevelopmentService;
use App\Jira\JiraHumanActivityChecker;
use App\Jira\JiraIssueRepository;
use App\Jira\JiraLinkedIssueResolver;
use App\Report\ReportGenerator;
use App\Report\Formatter\ConfluenceStorageFormatter;
use Symfony\Component\Cache\Adapter\FilesystemAdapter;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

$container = new ContainerBuilder();

/*
|--------------------------------------------------------------------------
| Http Client
|--------------------------------------------------------------------------
*/

$container->register(
    HttpClientInterface::class,
    get_class(HttpClient::create())
)
    ->setFactory([
        HttpClient::class,
        'create',
    ])
    ->setPublic(true);

/*
|--------------------------------------------------------------------------
| Cache
|--------------------------------------------------------------------------
*/

$container->register(
    FilesystemAdapter::class
)
    ->setArguments([
        '',
        (int) ($_ENV['CACHE_TTL'] ?? 86400),
        dirname(__DIR__) . '/var/cache',
    ])
    ->setPublic(true);

$container->register(
    CacheInterface::class,
    FilesystemAdapter::class
)
    ->setArguments([
        '',
        (int) ($_ENV['CACHE_TTL'] ?? 86400),
        dirname(__DIR__) . '/var/cache',
    ])
    ->setPublic(true);

/*
|--------------------------------------------------------------------------
| Filesystem
|--------------------------------------------------------------------------
*/

$container->register(
    Filesystem::class
)
    ->setPublic(true);

/*
|--------------------------------------------------------------------------
| Config
|--------------------------------------------------------------------------
*/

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

        (int) ($_ENV['HUMAN_COMMENT_LOOKBACK_DAYS'] ?? 14),
    ])
    ->setPublic(true);

/*
|--------------------------------------------------------------------------
| Jira
|--------------------------------------------------------------------------
*/

$container->autowire(
    JiraClient::class
)->setPublic(true);

$container->autowire(
    AtlassianGraphqlClient::class
)->setPublic(true);

$container->autowire(
    JiraIssueRepository::class
)->setPublic(true);

$container->autowire(
    JiraLinkedIssueResolver::class
)->setPublic(true);

$container->autowire(
    JiraGraphqlDevelopmentProvider::class
)->setPublic(true);

$container->autowire(
    JiraGraphqlDevelopmentProvider::class
)->setPublic(true);

$container->setAlias(
    JiraDevelopmentProviderInterface::class,
    JiraGraphqlDevelopmentProvider::class
)->setPublic(true);

$container->autowire(
    JiraDevelopmentService::class
)->setPublic(true);

$container->autowire(
    JiraHumanActivityChecker::class
)->setPublic(true);

/*
|--------------------------------------------------------------------------
| Confluence
|--------------------------------------------------------------------------
*/

$container->autowire(
    ConfluenceClient::class
)->setPublic(true);

$container->autowire(
    ConfluencePageRepository::class
)->setPublic(true);

$container->autowire(
    ConfluenceMeetingService::class
)->setPublic(true);

$container->autowire(
    ConfluenceHistoryService::class
)->setPublic(true);

$container->autowire(
    ConfluenceStorageFormatter::class
)->setPublic(true);

$container->autowire(
    ConfluenceDraftCreator::class
)->setPublic(true);

/*
|--------------------------------------------------------------------------
| Report
|--------------------------------------------------------------------------
*/

$container->autowire(
    ReportGenerator::class
)->setPublic(true);

/*
|--------------------------------------------------------------------------
| Commands
|--------------------------------------------------------------------------
*/

$container->autowire(
    GenerateMeetingReportCommand::class
)->setPublic(true);

$container->compile();

return $container;
