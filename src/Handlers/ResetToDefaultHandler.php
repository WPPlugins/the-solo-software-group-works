<?php
// src/Handlers/ResetToDefaultHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Data\StockMessages;
use TSSG\Works\Model\AbstractMessage;
use TSSG\Works\Model\EmailMessage;
use TSSG\Works\Model\MmsMessage;
use TSSG\Works\Repository\EmailMessageRepository;
use TSSG\Works\Repository\MmsMessageRepository;

/**
 * Reset system templates to stock default content.
 * Only works on system templates (is_system = 1).
 *
 * Three entry points, one reset: a single template from its edit
 * page, a selection from the notifiers list, and every stock
 * template at once from Settings > Communication. All three run
 * the same reset, so a template ends up identical whichever route
 * reached it.
 *
 * Reset never creates. A stock template missing from the table is
 * skipped rather than reseeded, because the only thing that
 * removes one is a hard delete and silently resurrecting it would
 * hide that.
 */
final class ResetToDefaultHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_reset_default';
    }
    
    protected static function actions(): array
    {
        return [
            'tssg_reset_template_default' => 'handle',
            'tssg_bulk_reset_default'     => 'handleBulk',
            'tssg_reset_all_defaults'     => 'handleResetAll',
        ];
    }

    public static function handle(): array
    {
        $modelClass = self::requireModelClass();
        $modelId    = self::requireInt('model_id');
        $slug       = self::optionalKey('slug');
        $type       = self::optionalKey('type');

        if (!$slug || !$type) {
            throw new AjaxException('Missing required fields.');
        }

        $model = $modelClass::find($modelId);
        if (!$model) {
            throw new AjaxException('Template not found.', 404);
        }

        if (!$model->isSystem()) {
            throw new AjaxException('Only system templates can be reset to default.');
        }

        $stock = StockMessages::find($slug, $type);
        if (!$stock) {
            throw new AjaxException("No stock template found for {$slug}/{$type}.");
        }

        self::applyStockDefaults($model, $stock);

        if (!$model->save()) {
            throw new AjaxException('Failed to save reset template.');
        }

        return ['message' => 'Template reset to default.', 'reload' => true];
    }

    /**
     * Reset every stock template still in the table.
     *
     * Walks the shipped definitions rather than the table, so a
     * template whose slug drifted away from stock is left alone
     * instead of being matched to the wrong content. Templates the
     * admin authored are never touched: they have no stock
     * definition to reset to.
     */
    public static function handleResetAll(): array
    {
        $emailRepo = new EmailMessageRepository();
        $mmsRepo   = new MmsMessageRepository();

        $reset   = 0;
        $skipped = 0;

        foreach (StockMessages::all() as $stock) {
            $slug = $stock['slug'];

            foreach (['email' => $emailRepo, 'mms' => $mmsRepo] as $type => $repo) {
                if (!isset($stock[$type])) {
                    continue;
                }

                $model = $repo->findBySlug($slug, $type);
                if (!$model) {
                    continue;
                }

                self::resetToStock($model) ? $reset++ : $skipped++;
            }
        }

        return [
            'reset'   => $reset,
            'skipped' => $skipped,
            'message' => self::resetAllMessage($reset, $skipped),
            'reload'  => true,
        ];
    }

    /**
     * Human summary of a bulk revert.
     */
    private static function resetAllMessage(int $reset, int $skipped): string
    {
        if ($reset === 0) {
            return 'No stock notifiers needed reverting.';
        }

        $message = $reset === 1
            ? '1 notifier reverted to its default.'
            : $reset . ' notifiers reverted to their defaults.';

        return $skipped > 0
            ? $message . ' ' . $skipped . ' could not be saved.'
            : $message;
    }

    /**
     * Bulk reset. Tries both EmailMessage and MmsMessage
     * since the notifiers list is unified.
     */
    public static function handleBulk(): array
    {
        $ids = self::optionalIds();

        if (empty($ids)) {
            throw new AjaxException('No IDs provided.');
        }

        $reset   = 0;
        $skipped = 0;

        foreach ($ids as $id) {
            $model = EmailMessage::find($id)
                  ?? MmsMessage::find($id);

            if (!$model || !$model->isSystem()) {
                $skipped++;
                continue;
            }

            self::resetToStock($model) ? $reset++ : $skipped++;
        }

        return ['reset' => $reset, 'skipped' => $skipped];
    }

    /**
     * Restore one template to its shipped content and persist it.
     * Returns false when there is no stock definition to restore
     * from or the write fails, which both read as skipped.
     */
    private static function resetToStock(AbstractMessage $model): bool
    {
        $stock = StockMessages::find($model->slug, $model->type);

        if (!$stock) {
            return false;
        }

        self::applyStockDefaults($model, $stock);

        return (bool) $model->save();
    }

    /**
     * Apply stock content and metadata to a model.
     */
    private static function applyStockDefaults(AbstractMessage $model, array $stock): void
    {
        if ($model->type === 'email') {
            $model->subject        = $stock['subject'] ?? '';
            $model->body_html      = $stock['body_html'] ?? '';
            $model->include_footer = 1;
        } else {
            $model->body_text = $stock['body_text'] ?? '';
        }

        $model->title          = $stock['title'];
        $model->category       = $stock['category'];
        $model->recipient_type = $stock['recipient_type'];
        $model->active         = 1;
        $model->trigger_active = (int) ($stock['trigger_active'] ?? false);
    }
}
