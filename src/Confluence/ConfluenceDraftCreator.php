<?php

declare(strict_types=1);

namespace App\Confluence;


use App\Confluence\DTO\MeetingPageDTO;

final readonly class ConfluenceDraftCreator
{
    public function __construct(
        private ConfluenceClient $client,
    ) {
    }

    public function createDraft(
        MeetingPageDTO $latestMeeting,
        string $content,
        string $title,
    ): string {

        $response = $this->client->post(
            '/wiki/api/v2/pages',
            [
                'status' => 'draft',
                'spaceId' => 4554783,
                'title' => $title,
                'parentId' =>
                    $latestMeeting->yearPageId,
                'body' => [
                    'representation' => 'storage',
                    'value' => $content,
                ],
            ]
        );

        return (string)$response['id'];
    }
}