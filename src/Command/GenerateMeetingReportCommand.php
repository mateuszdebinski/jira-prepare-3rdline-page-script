<?php

declare(strict_types=1);

namespace App\Command;

use App\Confluence\ConfluenceDraftCreator;
use App\Confluence\ConfluenceMeetingService;
use App\Report\Formatter\ConfluenceStorageFormatter;
use App\Report\ReportGenerator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:meeting-report',
    description: 'Generate Jira meeting report and create Confluence draft'
)]
final class GenerateMeetingReportCommand extends Command
{
    public function __construct(
        private readonly ReportGenerator               $reportGenerator,
        private readonly ConfluenceStorageFormatter    $storageFormatter,
        private readonly ConfluenceMeetingService      $meetingService,
        private readonly ConfluenceDraftCreator        $draftCreator,
    )
    {
        parent::__construct();
    }

    protected function execute(
        InputInterface  $input,
        OutputInterface $output
    ): int
    {
        $output->writeln('');
        $output->writeln('<info>Loading latest meeting...</info>');

        $latestMeeting =
            $this->meetingService
                ->getLatestMeeting();

        $output->writeln(
            sprintf(
                'Latest meeting: %s (%s)',
                $latestMeeting->title,
                $latestMeeting->id
            )
        );

        $output->writeln('');
        $output->writeln('<info>Generating report...</info>');

        $result =
            $this->reportGenerator
                ->generate();


            $output->writeln('');
            $output->writeln(
                '<info>Preparing Confluence draft...</info>'
            );

            $table =
                $this->storageFormatter
                    ->format(
                        $result
                    );
            $title =
                date('Y.m.d');

            $newContent =
                $this->prepareContent(
                    $latestMeeting->content,
                    $table,
                    $title
                );

            $draftId =
                $this->draftCreator
                    ->createDraft(
                        $latestMeeting,
                        $newContent,
                        $title
                    );

            $output->writeln(
                sprintf(
                    '<info>Draft created:</info> %s',
                    $draftId
                )
            );

        $output->writeln('');
        $output->writeln(
            sprintf(
                'Main Issues: %d',
                $result->totalMainIssues
            )
        );

        $output->writeln(
            sprintf(
                'Linked Issues: %d',
                $result->totalLinkedIssues
            )
        );

        $output->writeln(
            sprintf(
                'Pull Requests: %d',
                $result->totalPullRequests
            )
        );

        $output->writeln('');

        return Command::SUCCESS;
    }

    public function prepareContent(
        string $currentContent,
        string $newTable,
        string $title
    ): string
    {

        return rtrim($currentContent)
            . PHP_EOL
            . PHP_EOL
            . '<hr />'
            . PHP_EOL
            . '<h2>' . $title . '</h2>'
            . PHP_EOL
            . $newTable
            . PHP_EOL;
    }

}
