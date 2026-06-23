<?php

declare(strict_types=1);

namespace App\Confluence;

use App\Config\AppConfig;

final readonly class ConfluencePageRepository
{
    public function __construct(
        private ConfluenceClient $client,
        private AppConfig $config,
    ) {
    }

    public function getAllPagesRecursively(): array
    {
        $pages = [];

        $this->collectChildren(
            $this->config->confluenceParentPageId,
            'folder',
            $pages
        );

        return $pages;
    }
    private function collectChildren(
        string $id,
        string $type,
        array &$pages,
    ): void {
        $children = $this->getDirectChildren(
            $id,
            $type
        );

        foreach ($children as $child) {
            if($child['id'] !== '1949663254') {
                continue;
            }
            $childType = $child['type'] ?? 'page';

            if (
               $childType === 'page'
            ) {
                $pages[] = $child;
            }

            $this->collectChildren(
                (string) $child['id'],
                $childType,
                $pages
            );
        }
    }

    private function getDirectChildren(
        string $id,
        string $type,
    ): array {
        $results = [];
        $cursor = null;

        do {
            $endpoint = match ($type) {
                'folder' => sprintf(
                    '/wiki/api/v2/folders/%s/direct-children',
                    $id
                ),
                default => sprintf(
                    '/wiki/api/v2/pages/%s/direct-children',
                    $id
                ),
            };

            $query = [
                'limit' => 250,
            ];

            if ($cursor !== null) {
                $query['cursor'] = $cursor;
            }

            $response = $this->client->get(
                $endpoint,
                $query
            );

            foreach ($response['results'] ?? [] as $item) {
                $results[] = $item;
            }

            $cursor =
                $response['_links']['next']
                ?? null;

            if (
                is_string($cursor)
                && str_contains($cursor, 'cursor=')
            ) {
                parse_str(
                    parse_url(
                        $cursor,
                        PHP_URL_QUERY
                    ) ?? '',
                    $params
                );

                $cursor =
                    $params['cursor']
                    ?? null;
            }

        } while ($cursor !== null);

        return $results;
    }

    public function getPage(
        string $pageId,
    ): array {

        return $this->client->get(
            sprintf(
                '/wiki/api/v2/pages/%s',
                $pageId
            ),
            [
                'body-format' => 'storage',
            ]
        );
    }

    public function getPageContent(
        string $pageId,
    ): string {

        $page = $this->getPage(
            $pageId
        );

        return
            $page['body']['storage']['value']
            ?? '';
    }
}