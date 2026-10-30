<?php
// src/Controllers/Admin/Messaging/EmailEditController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin\Messaging;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\DismissibleRegistry;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\EmailMessage;
use TSSG\Works\Service\MarketingScope;

/**
 * Email notifier edit controller.
 */
class EmailEditController extends AbstractNotifierEditController
{
    protected function modelClass(): string
    {
        return EmailMessage::class;
    }

    protected function channelType(): string
    {
        return 'email';
    }

    protected function viewPath(): string
    {
        return 'admin.modules.messaging.email-edit';
    }

    protected function pageTitle(): string
    {
        return 'Edit Email Notifier';
    }

    protected function menuTitle(): string
    {
        return 'New Email Notifier';
    }

    protected function menuSlug(): string
    {
        return 'tssg-message-email';
    }

    protected function channelViewData(AbstractModel $model): array
    {
        $slug   = (string) ($model->slug ?? '');
        $locked = MarketingScope::isMarketing($slug !== '' ? $slug : null);

        return [
            'showSpamGuide' => !DismissibleRegistry::isDismissed('spam_guide'),
            'footerLocked'  => $locked,
            'footerHint'    => self::footerHint($locked, $model),
        ];
    }

    /**
     * Explain what the footer toggle does for this specific notifier.
     *
     * Three cases, because the answer genuinely differs: marketing
     * mail has no choice, admin notices default off since the owner
     * does not need their own address mailed back to them, and
     * client mail is the admin's call.
     */
    private static function footerHint(
        bool          $locked,
        AbstractModel $model
    ): string {
        if ($locked) {
            return 'Always on for marketing email. The footer carries '
                . 'your postal address and the unsubscribe link, which '
                . 'this kind of message is required to include. Edit its '
                . 'content in Settings > Communication.';
        }

        if (($model->recipient_type ?? 'client') === 'admin') {
            return 'Appends the footer from Settings > Communication. '
                . 'Off by default here because this notice goes to you, '
                . 'not to a client.';
        }

        return 'Appends the footer from Settings > Communication: your '
            . 'company name, phone, postal address, and privacy policy '
            . 'link.';
    }
}
