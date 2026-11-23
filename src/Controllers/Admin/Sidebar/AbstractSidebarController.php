<?php
// src/Controllers/Admin/Sidebar/AbstractSidebarController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin\Sidebar;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Data\MergeTags;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\ActivityLog;
use TSSG\Works\Model\EmailMessage;
use TSSG\Works\Model\MmsMessage;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Utils\Log;
use TSSG\Works\Service\MarketingScope;

/**
 * Base sidebar controller for edit pages.
 *
 * Shared loading for notifiers (filtered by merge tag
 * context) and activity log entries.
 */
abstract class AbstractSidebarController
{
    protected AbstractModel $model;

    public function __construct(AbstractModel $model)
    {
        $this->model = $model;
    }

    /** @return array<string, mixed> */
    abstract public function getData(): array;

    /**
     * Name and email for the send confirm, from whichever shape
     * resolveRecipient produced (contact, client, or WP user).
     * Empty strings when there is nothing to show.
     *
     * The confirm tells the sender who gets the message, so it
     * takes the admin-facing identity where the recipient has one
     * (recipientFullLabel(): "Jane Smith of Acme Corp", or the
     * company by its own name) ahead of the name the message
     * greets, which for a company with no named contact is the
     * "Acme Corp Team" persona.
     *
     * @return array{name: string, email: string}
     */
    protected function sendRecipient(?object $recipient): array
    {
        if (!$recipient) {
            return ['name' => '', 'email' => ''];
        }

        $name = match (true) {
            method_exists($recipient, 'recipientFullLabel') => (string) $recipient->recipientFullLabel(),
            method_exists($recipient, 'recipientName')      => (string) $recipient->recipientName(),
            method_exists($recipient, 'fullName')           => (string) $recipient->fullName(),
            default                                         => '',
        };

        return [
            'name'  => trim($name),
            'email' => trim((string) (NotificationService::resolveEmail($recipient) ?? '')),
        ];
    }

    /**
     * Load notifiers whose tags resolve in the given context.
     *
     * MMS notifiers are offered only when the license covers
     * texting. Offered without it, the send fails with a license
     * error, and the dropdown's own hint would send the reader to
     * connect Twilio for a channel the plan does not include.
     *
     * @return AbstractModel[]
     */
    protected function loadNotifiers(string $context): array
    {
        $notifiers = [];

        try {
            foreach (EmailMessage::allOfType() as $email) {
                $notifiers[] = $email;
            }
        } catch (\Throwable $e) {
            Log::debug('[' . static::class . '] email load failed: ' . $e->getMessage());
        }

        if (Access::available(Access::FEATURE_SMS)) {
            try {
                foreach (MmsMessage::allOfType() as $mms) {
                    $notifiers[] = $mms;
                }
            } catch (\Throwable $e) {
                Log::debug('[' . static::class . '] MMS load failed: ' . $e->getMessage());
            }
        }

        $filtered = $this->filterByResolvableTags($notifiers, $context);
        return $this->applyNotifierFilters($filtered);
    }

    /**
     * The SMS consent tier each notifier needs, keyed by id.
     *
     * The send dropdown gates MMS options against the record's
     * own tier, so a promotional text is hidden from a client on
     * service consent rather than offered and then refused by the
     * server. Email notifiers are absent from the map; the gating
     * script only consults it for MMS.
     *
     * @param  AbstractModel[] $notifiers
     * @return array<int, string>
     */
    protected function notifierTiers(array $notifiers): array
    {
        $tiers = [];

        foreach ($notifiers as $notifier) {
            if (($notifier->type ?? '') !== 'mms') {
                continue;
            }

            $tiers[(int) $notifier->id] = MarketingScope::smsTierRequired(
                slug:             (string) ($notifier->slug ?? ''),
                isSystemNotifier: (bool) ($notifier->is_system ?? false),
                isPromotional:    (bool) ($notifier->is_promotional ?? false)
            );
        }

        return $tiers;
    }

    /** Hook for subclass-specific notifier filtering. */
    protected function applyNotifierFilters(array $notifiers): array
    {
        return $notifiers;
    }

    private function filterByResolvableTags(
        array $notifiers,
        string $context
    ): array {
        $unresolvable = MergeTags::outOfContextTags($context);

        if (empty($unresolvable)) {
            return $notifiers;
        }

        return array_values(array_filter(
            $notifiers,
            function ($notifier) use ($unresolvable) {
                $body = ($notifier->type === 'email')
                    ? ($notifier->subject ?? '') . ($notifier->body_html ?? '')
                    : ($notifier->body_text ?? '');

                foreach ($unresolvable as $tag) {
                    if (str_contains($body, '{' . $tag . '}')) {
                        return false;
                    }
                }

                return true;
            }
        ));
    }

    /** @return ActivityLog[] */
    protected function loadActivity(int $limit = 10): array
    {
        if (!$this->model->id) {
            return [];
        }

        try {
            return ActivityLog::forModel(
                get_class($this->model),
                (int) $this->model->id,
                $limit
            );
        } catch (\Throwable $e) {
            Log::debug('[' . static::class . '] activity load failed: ' . $e->getMessage());
            return [];
        }
    }
}
