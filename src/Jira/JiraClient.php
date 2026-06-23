<?php

declare(strict_types=1);

namespace App\Jira;

use App\Config\AppConfig;
use App\Exception\JiraException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class JiraClient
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
                $this->config->jiraUrl . $uri,
                [
                    'auth_basic' => [
                        $this->config->jiraEmail,
                        $this->config->jiraToken,
                    ],
                    'query' => $query,
                    'headers' => [
                        'Accept' => 'application/json',
                    ],
                ]
            );

            return $response->toArray(false);
        } catch (\Throwable $e) {
            throw new JiraException(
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
                $this->config->jiraUrl . $uri,
                [
                    'auth_basic' => [
                        $this->config->jiraEmail,
                        $this->config->jiraToken,
                    ],
                    'json' => $payload,
                    'headers' => [
                        'Accept' => 'application/json',
                    ],
                ]
            );

            return $response->toArray(false);
        } catch (\Throwable $e) {
            throw new JiraException(
                $e->getMessage(),
                previous: $e
            );
        }
    }
}