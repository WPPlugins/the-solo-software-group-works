<?php
// src/Components/FileUpload.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Components\HasValidationError;
use TSSG\Works\Utils\FormatUtils;

class FileUpload extends Component
{
    use HasValidationError;

    public $model;
    public string $name;
    public ?string $label;
    public bool $multiple;
    public ?string $accept;
    public string $uploadDir;
    public bool $showPreviews;
    public bool $searchableThumbSelect;

    public function __construct(
        $model,
        string $name = 'files',
        ?string $label = null,
        bool $multiple = true,
        ?string $accept = null,
        ?string $uploadDir = null,
        bool $showPreviews = true,
        bool $searchableThumbSelect = true
    ) {
        $this->model                 = $model;
        $this->name                  = $name;
        $this->label                 = $label;
        $this->multiple              = $multiple;
        $this->accept                = $accept;
        $this->uploadDir             = $uploadDir ?? $this->getModelUploadDir();
        $this->showPreviews          = $showPreviews;
        $this->searchableThumbSelect = $searchableThumbSelect;

        $this->baseWrapperClass = 'field file-upload-field';
        $this->baseInputClass   = 'autosave-field';
    }

    public function fileIcon(string $mimeType): string
    {
        return FormatUtils::fileIcon($mimeType);
    }

    /**
     * Whether a current-files row entry is an image (mime
     * starts with image/). Used by the preview template to
     * pick between img tag and icon tile.
     */
    public function isImage(array $file): bool
    {
        return str_contains((string) ($file['mime_type'] ?? ''), 'image');
    }

    private function getModelUploadDir(): string
    {
        $className = get_class($this->model);
        $shortName = strtolower(basename(str_replace('\\', '/', $className)));
        return $shortName;
    }

    public function currentFiles(): array
    {
        if (!$this->model || !$this->model->id) {
            return [];
        }

        return array_map(function ($file) {
            return [
                'id'          => $file->id,
                'name'        => $file->file_name,
                'title'       => $file->title ?: $file->file_name,
                'description' => $file->description ?? '',
                'url'         => $file->url(),
                'mime_type'   => $file->file_type,
                'size'        => $file->file_size,
            ];
        }, $this->model->files());
    }

    public function render()
    {
        return 'admin.components.file-upload';
    }
}
