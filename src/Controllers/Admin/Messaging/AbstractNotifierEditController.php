<?php
// src/Controllers/Admin/Messaging/AbstractNotifierEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin\Messaging;

defined('ABSPATH') || exit;

use TSSG\Works\Controllers\Admin\Abstract\AbstractEditController;
use TSSG\Works\Data\MergeTags;
use TSSG\Works\Data\StockMessages;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Service\NotificationService;

/**
 * Shared base for email and MMS notifier edit controllers.
 */
abstract class AbstractNotifierEditController extends AbstractEditController
{
    /** 'email' or 'mms' */
    abstract protected function channelType(): string;

    protected function listMenuSlug(): ?string
    {
        return 'tssg-messaging-list';
    }

    protected function afterModelLoaded(AbstractModel $model): array
    {
        $channel       = $this->channelType();
        $stockTemplate = null;

        if ($model->isSystem() && $model->slug) {
            $stockTemplate = StockMessages::find($model->slug, $channel);
        }

        $data = [
            'mergeTags'      => MergeTags::all(),
            'missingTags'    => $model->missingRequiredTags(),
            'stockTemplate'  => $stockTemplate,
            'categories'     => $model::getFilterOptions('category'),
            'slugEvent'      => $model->slug
                ? StockMessages::slugDescription($model->slug)
                : null,
            'channelEnabled' => NotificationService::channelEnabled($channel),
        ];

        return array_merge($data, $this->channelViewData($model));
    }

    /** @return array<string, mixed> */
    protected function channelViewData(AbstractModel $model): array
    {
        return [];
    }

    /**
     * System notifiers show reset-stock instead of trash.
     */
    protected function getHeaderActions(
        AbstractModel $model,
        bool $isDeleted
    ): array {
        if ($isDeleted) {
            return [];
        }

        if ($model->isSystem()) {
            return [[
                'type'      => 'reset-stock',
                'slug'      => $model->slug,
                'modelType' => $model->type,
            ]];
        }

        return [['type' => 'trash']];
    }
}
