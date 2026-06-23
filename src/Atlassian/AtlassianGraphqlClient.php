<?php

declare(strict_types=1);

namespace App\Atlassian;

use App\Config\AppConfig;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class AtlassianGraphqlClient
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private AppConfig $config,
    ) {
    }

    /**
     * @throws \Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface
     * @throws \Symfony\Contracts\HttpClient\Exception\ServerExceptionInterface
     * @throws \Symfony\Contracts\HttpClient\Exception\RedirectionExceptionInterface
     * @throws \Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface
     * @throws \Symfony\Contracts\HttpClient\Exception\ClientExceptionInterface
     */
    public function query(
        string $operationName,
        string $query,
        array $variables = [],
    ): array {

        $response = $this->httpClient->request(
            'POST',
            sprintf(
                '%s/jsw/graphql?operation=%s',
                rtrim(
                    $this->config->jiraUrl,
                    '/'
                ),
                $operationName
            ),
            [
                'auth_basic' => [
                    $this->config->jiraEmail,
                    $this->config->jiraToken,
                ],
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json',
                ],
                'json' => [
                    'operationName' => $operationName,
                    'query' => $query,
                    'variables' => $variables,
                ],
            ]
        );

        return $response->toArray(false);
    }
}