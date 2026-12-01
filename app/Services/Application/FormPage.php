<?php

namespace App\Services\Application;

/** A page of the applicant form as it applies to one order (resolved from the published version). */
final class FormPage
{
    public function __construct(
        public readonly string $key,
        public readonly string $type,           // content, consent, signature, section, documents, release, review
        public readonly string $title,
        public readonly ?string $body = null,
        public readonly ?string $section = null,
        public readonly ?array $consent = null, // snapshot: version_id, version, title, body
        public readonly bool $required = true,
        public readonly array $settings = [],
        public readonly int $minEntries = 0,
        public readonly ?int $maxEntries = null,
        public readonly ?int $yearsHistory = null,
    ) {}

    public function schema(): ?SectionSchema
    {
        return $this->section ? new SectionSchema($this->section) : null;
    }

    public function isRepeatable(): bool
    {
        return (bool) $this->schema()?->isRepeatable();
    }
}
