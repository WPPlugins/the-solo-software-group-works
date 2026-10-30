<?php

declare(strict_types=1);

namespace TSSG\Works\Vendor\OpenSpout\Writer\XLSX;

final readonly class Properties
{
    public function __construct(
        public ?string $title = 'Untitled Spreadsheet',
        public ?string $subject = null,
        public ?string $application = 'TSSG\Works\Vendor\OpenSpout',
        public ?string $creator = 'TSSG\Works\Vendor\OpenSpout',
        public ?string $lastModifiedBy = 'TSSG\Works\Vendor\OpenSpout',
        public ?string $keywords = null,
        public ?string $description = null,
        public ?string $category = null,
        public ?string $language = null,
        /** @var array<string, string> $customProperties */
        public array $customProperties = [],
    ) {}
}
