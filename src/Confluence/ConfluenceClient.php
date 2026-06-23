<?php

declare(strict_types=1);

namespace App\Confluence;

use App\Config\AppConfig;
use App\Exception\ConfluenceException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class ConfluenceClient
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private AppConfig $config,
    ) {
    }

    public function get(
        string $uri,
        array $query = [],
    ): array {

        try {

            $response = $this->httpClient->request(
                'GET',
                $this->config->confluenceUrl . $uri,
                [
                    'auth_basic' => [
                        $this->config->confluenceEmail,
                        $this->config->confluenceToken,
                    ],
                    'query' => $query,
                    'headers' => [
                        'Accept' => 'application/json',
                    ],
                ]
            );

            return $response->toArray(false);

        } catch (\Throwable $e) {

            throw new ConfluenceException(
                $e->getMessage(),
                previous: $e
            );
        }
    }

    public function post(
        string $uri,
        array $payload,
    ): array {

        try {

            $response = $this->httpClient->request(
                'POST',
                $this->config->confluenceUrl . $uri,
                [
                    'auth_basic' => [
                        $this->config->confluenceEmail,
                        $this->config->confluenceToken,
                    ],
                    'json' => $payload,
                    'headers' => [
                        'Accept' => 'application/json',
                    ],
                ]
            );

            return $response->toArray(false);

        } catch (\Throwable $e) {

            throw new ConfluenceException(
                $e->getMessage(),
                previous: $e
            );
        }
    }
}