<?php

declare(strict_types=1);

namespace App\Confluence;

use App\Config\AppConfig;
use App\Confluence\DTO\MeetingPageDTO;
use RuntimeException;

final readonly class ConfluenceMeetingService
{
    public function __construct(
        private ConfluenceClient $client,
        private AppConfig $config,
    ) {
    }

    public function getLatestMeeting(): MeetingPageDTO
    {
        $yearPage = $this->getLatestYearPage();
        $type = $yearPage['type'] === 'page' ? 'pages' : 'folders';


        $response = $this->client->get(
            sprintf(
                '/wiki/api/v2/%s/%s/direct-children',
                $type,
                $yearPage['id']
            )
        );

        $meetings = array_filter(
            $response['results'] ?? [],
            static fn(array $page): bool =>
                preg_match(
                    '/^\d{4}\.\d{2}\.\d{2}$/',
                    $page['title'] ?? ''
                ) === 1 && $page['status'] === 'current'
        );

        if ($meetings === []) {
            throw new RuntimeException(
                'No meeting pages found'
            );
        }

        usort(
            $meetings,
            static fn(array $a, array $b) =>
                (int)$b['id'] <=> (int)$a['id']
        );

        $meeting = $meetings[0];

        $page = $this->client->get(
            sprintf(
                '/wiki/api/v2/pages/%s',
                $meeting['id']
            ),
            [
                'body-format' => 'storage',
            ]
        );

        return new MeetingPageDTO(
            id: (string)$meeting['id'],
            title: $meeting['title'],
            content:
            $page['body']['storage']['value']
            ?? '',
            yearPageId: (string)$yearPage['id']
        );
    }

    private function getLatestYearPage(): array
    {
        $response = $this->client->get(
            sprintf(
                '/wiki/api/v2/pages/%s/direct-children',
                $this->config->confluenceParentPageId
            )
        );

        $years = array_filter(
            $response['results'] ?? [],
            static fn(array $page): bool =>
                preg_match(
                    '/^\d{4}-$/',
                    $page['title'] ?? ''
                ) === 1
        );

        if ($years === []) {
            throw new RuntimeException(
                'No year pages found'
            );
        }

        usort(
            $years,
            static fn(array $a, array $b) =>
                (int)$b['id'] <=> (int)$a['id']
        );

        return $years[0];
    }
}