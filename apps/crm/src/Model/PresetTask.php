<?php
// src/Model/PresetTask.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Model\Traits\IsOrderedChild;
use TSSG\Works\Crm\Repository\PresetTaskRepository;
use TSSG\Works\Model\AbstractModel;

/**
 * Preset task template. On apply to a project-type job,
 * copied into the job's JobTask table with title,
 * description, and sort_order only.
 */
class PresetTask extends AbstractModel
{
    use IsOrderedChild;

    protected function editableFields(): array
    {
        return [
            'title', 'description'
        ];
    }

    protected function fieldTypes(): array
    {
        return [
            'title'       => 'text',
            'description' => 'plaintext',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'title' => ['max_length' => 255],
        ];
    }

    protected function meetsMinimumCriteria(): bool
    {
        return !empty(trim($this->title ?? ''))
            || !empty(trim($this->description ?? ''));
    }

    public function displayLabel(): string
    {
        $title = trim((string) ($this->title ?? ''));
        return $title !== '' ? $title : 'New Task';
    }
    
    public static function findByPreset(int $presetId): array
    {
        return static::repo()?->findByPreset($presetId) ?? [];
    }

    protected static function repositoryClass(): string
    {
        return PresetTaskRepository::class;
    }
}
