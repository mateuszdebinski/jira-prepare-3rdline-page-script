<?php

declare(strict_types=1);

namespace App\Report\Formatter;


use App\Report\DTO\PullRequestDTO;
use App\Report\DTO\ReportResultDTO;

final class ConfluenceStorageFormatter
{
    public function format(
        ReportResultDTO $result,
    ): string {

        $rows = [];

        foreach ($result->rows as $row) {

            $details = [];
            $PRs = [];

            /** @var PullRequestDTO $pullRequest */
            foreach($row->pullRequests as $pullRequest) {
                $PRs[] = sprintf(
                    '<p>Title: %s<br/>Approvals: %d<br/>URL: <a href="%s" data-card-appearance="inline">%3$s</a>',
                    $pullRequest->title,
                    $pullRequest->approvals,
                    $pullRequest->url
                );
            }

            foreach (
                $row->linkedIssues
                as $linkedIssue
            ) {

                $details[] =
                    sprintf(
                        '<p><ac:structured-macro ac:name="jira">
    <ac:parameter ac:name="key">%s</ac:parameter>
    <ac:parameter ac:name="server">System Jira</ac:parameter>
</ac:structured-macro><br/>Assignee: %s<br/>Status: %s</p>',
                        $linkedIssue->key,
                        $linkedIssue->assignee
                        ?? 'Unassigned',
                        $linkedIssue->status,
                    );
            }

            $rows[] =
                sprintf(
                    '<tr>
                        <td><ac:structured-macro ac:name="jira">
    <ac:parameter ac:name="key">%s</ac:parameter>
    <ac:parameter ac:name="server">System Jira</ac:parameter>
</ac:structured-macro></td>
                        <td>%s</td>
                        <td>%s</td>
                    </tr>',
                    $row->mainIssue->key,
                    implode(
                        '',
                        $details
                    ),
                    implode(
                        '',
                        $PRs
                    )
                );
        }

        return sprintf(
            '<table>
                <tbody>
                    <tr>
                        <th>Ticket</th>
                        <th>Details</th>
                        <th>PRs</th>
                    </tr>
                    %s
                </tbody>
            </table>',
            implode(
                PHP_EOL,
                $rows
            )
        );
    }
}