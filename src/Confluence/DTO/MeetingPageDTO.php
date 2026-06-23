<?php

declare(strict_types=1);

namespace App\Confluence\DTO;

final readonly class MeetingPageDTO
{
    public function __construct(
        public string $id,
        public string $title,
        public string $content,
        public string $yearPageId,
    ) {
    }
}