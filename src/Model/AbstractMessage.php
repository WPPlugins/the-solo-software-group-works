<?php
// src/Model/AbstractMessage.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Data\SmsConsentCopy;
use TSSG\Works\Data\StockMessages;
use TSSG\Works\Repository\AbstractMessageRepository;
use TSSG\Works\Utils\ValidationError;

/**
 * Base message model for email and MMS templates.
 *
 * Single DB table with a type discriminator, concrete
 * subclasses for each type. System templates cannot be
 * deleted. Draft promotion requires minimum criteria.
 *
 * Activation model:
 *   - draft = not yet fully configured
 *   - trigger_active = whether this notifier fires when
 *     its slug event triggers
 *   - Drafts are always inactive
 *   - Custom notifiers (no slug) are implicitly active
 */
abstract class AbstractMessage extends AbstractModel
{
    protected static string $uploadDir = 'messages';

    /** Concrete subclasses set this */
    public const TYPE = '';

    // -- Field declarations

    protected function editableFields(): array
    {
        return [
            'title', 'category', 'trigger_active', 'is_promotional'
        ];
    }

    protected function fieldTypes(): array
    {
        return [
            'body_html'      => 'email_body',
            'body_text'      => 'plaintext',
            'trigger_active' => 'bool',
            'is_promotional' => 'bool',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'title' => [
                'required' => true,
                'required_message' => 'Title is required.',
                'max_length' => 255,
            ],
            'subject' => ['max_length' => 255],
            'slug' => ['max_length' => 100],
            'category' => ['max_length' => 100],
        ];
    }

    // -- Display

    public function typeLabel(): string
    {
        return match ($this->type) {
            'email' => 'Email',
            'mms'   => 'MMS',
            default => ucfirst($this->type ?? ''),
        };
    }

    public function isSystem(): bool
    {
        return (bool) ($this->is_system ?? false);
    }

    /**
     * Whether the admin has declared this notifier carries
     * promotional content.
     *
     * Routes the message through the written SMS tier at send
     * time regardless of slug. It exists because the classifier
     * cannot read a body: someone who wants an offer line in a
     * receipt will add it either way, and this turns that into a
     * supported, correctly gated action instead of a quiet one.
     *
     * No effect on email, where marketing consent runs off
     * marketing_optin and MarketingScope::isMarketing().
     */
    public function isPromotional(): bool
    {
        return (bool) ($this->is_promotional ?? false);
    }

    /**
     * Whether this notifier still needs its promotional-content
     * acknowledgement, which is only asked of a system MMS
     * notifier that sends on service consent.
     */
    public function needsPromotionalAck(): bool
    {
        if ($this->type !== 'mms' || !$this->isSystem()) {
            return false;
        }

        return (int) ($this->promo_ack_version ?? 0)
            < SmsConsentCopy::PROMO_ACK_VERSION;
    }

    public function isActive(): bool
    {
        return (bool) ($this->active ?? false);
    }

    // -- Trigger activation

    /**
     * Whether this variant fires when its slug triggers.
     * Drafts are always inactive.
     */
    public function triggerActive(): bool
    {
        if ($this->isDraft()) {
            return false;
        }

        return (bool) ($this->trigger_active ?? 0);
    }

    public function isDraft(): bool
    {
        return (bool) ($this->draft ?? false);
    }

    public function hasSlug(): bool
    {
        return !empty($this->slug);
    }

    /**
     * Display label for the list status column. System
     * notifiers show their trigger state; custom ones
     * show a dash.
     */
    public function triggerStatusLabel(): string
    {
        if (!$this->hasSlug()) {
            return "\xE2\x80\x94";
        }

        return $this->triggerActive() ? 'Active' : 'Inactive';
    }

    // -- Merge tags

    /**
     * Required merge tags for system templates.
     */
    public function requiredTags(): array
    {
        if (!$this->isSystem() || !$this->slug) {
            return [];
        }

        $stock = StockMessages::find($this->slug, $this->type);
        return $stock['required_tags'] ?? [];
    }

    /**
     * Check if the body contains all required merge tags.
     *
     * @return string[] Missing tag names (empty = OK)
     */
    public function missingRequiredTags(): array
    {
        $required = $this->requiredTags();
        if (empty($required)) {
            return [];
        }

        $body = $this->type === 'email'
            ? ($this->body_html ?? '')
            : ($this->body_text ?? '');

        if ($this->type === 'email') {
            $body .= ' ' . ($this->subject ?? '');
        }

        $missing = [];
        foreach ($required as $tag) {
            if (strpos($body, '{' . $tag . '}') === false) {
                $missing[] = $tag;
            }
        }

        return $missing;
    }

    // -- Auto fields

    protected function setAutoFields(): void
    {
        parent::setAutoFields();

        if (!$this->type && static::TYPE) {
            $this->type = static::TYPE;
        }
    }

    // -- Draft promotion

    protected function meetsMinimumCriteria(): bool
    {
        if (empty(trim($this->title ?? ''))) {
            return false;
        }

        if (empty($this->recipient_type)) {
            return false;
        }

        if ($this->type === 'email') {
            if (empty(trim($this->subject ?? ''))) {
                return false;
            }
            if (empty(trim($this->body_html ?? ''))) {
                return false;
            }
        } else {
            if (empty(trim($this->body_text ?? ''))) {
                return false;
            }
        }

        if ($this->isSystem()) {
            return empty($this->missingRequiredTags());
        }

        return true;
    }

    // -- Delete guard

    public function delete(): bool
    {
        if ($this->isSystem()) {
            return false;
        }

        return parent::delete();
    }

    public function forceDelete(): bool
    {
        if ($this->isSystem()) {
            return false;
        }

        return parent::forceDelete();
    }

    // -- Validators (complex, non-declarative)

    protected function validateSubject(mixed $value): true|ValidationError
    {
        if ($this->type !== 'email') {
            return true;
        }

        if ($value !== null && strlen($value) > 255) {
            return ValidationError::validation(
                field: 'subject',
                message: 'Subject may not exceed 255 characters.',
            );
        }

        return true;
    }

    protected function validateSlug(mixed $value): true|ValidationError
    {
        if ($value === null || trim($value) === '') {
            return true;
        }

        if (!preg_match('/^[a-z0-9]([a-z0-9\-]*[a-z0-9])?$/', $value)) {
            return ValidationError::validation(
                field: 'slug',
                message: 'Slug must be lowercase alphanumeric with hyphens.',
            );
        }

        if (strlen($value) > 100) {
            return ValidationError::validation(
                field: 'slug',
                message: 'Slug may not exceed 100 characters.',
            );
        }

        return true;
    }

    protected function validateCategory(mixed $value): true|ValidationError
    {
        if ($value === null || trim($value) === '') {
            return true;
        }

        $value = trim((string) $value);

        if (strlen($value) > 100) {
            return ValidationError::validation(
                field: 'category',
                message: 'Category may not exceed 100 characters.',
            );
        }

        if (!preg_match('/^[a-z0-9][a-z0-9\-_ ]*$/i', $value)) {
            return ValidationError::validation(
                field: 'category',
                message: 'Category may only contain letters, numbers, hyphens, and spaces.',
            );
        }

        return true;
    }

    protected function validateRecipientType(mixed $value): true|ValidationError
    {
        if ($value === null) {
            return true;
        }

        if (!in_array($value, ['client', 'admin', 'both'], true)) {
            return ValidationError::validation(
                field: 'recipient_type',
                message: 'Invalid recipient type.',
            );
        }

        return true;
    }

    // -- Sanitizer overrides (domain-specific)

    protected function sanitizeSlug(mixed $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return sanitize_title($value);
    }

    protected function sanitizeCategory(mixed $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return strtolower(sanitize_text_field(trim($value)));
    }

    // -- Filters

    public static function getAvailableFilters(): array
    {
        return ['type', 'category', 'is_system'];
    }

    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'type' => [
                'email' => 'Email',
                'mms'   => 'MMS',
            ],
            'category'  => self::categoryOptions(),
            'is_system' => [
                '1' => 'System',
                '0' => 'Custom',
            ],
            default => [],
        };
    }

    /**
     * Stock categories plus any custom ones from DB.
     */
    private static function categoryOptions(): array
    {
        $stock = [
            'system'     => 'System',
            'proposal'   => 'Proposal',
            'project'    => 'Project',
            'service'    => 'Service',
            'invoice'    => 'Invoice',
            'engagement' => 'Engagement',
            'attachment' => 'Attachment',
            'reply'      => 'Saved reply',
            'custom'     => 'Custom',
        ];

        $repo = static::repo();
        if (!$repo) {
            return $stock;
        }

        foreach ($repo->distinctCategories() as $cat) {
            if (!isset($stock[$cat])) {
                $stock[$cat] = self::categoryLabel($cat);
            }
        }

        return $stock;
    }

    /**
     * A category as a person reads it: its first letter raised and an
     * underscore read as a space, so an app's two-word category
     * (Books' tax_period) reads "Tax period" in the list's filter and
     * on the notifier's page.
     */
    public static function categoryLabel(string $category): string
    {
        return ucfirst(str_replace('_', ' ', $category));
    }
    
    /** Cross-type find: each concrete find is type-scoped. */
    public static function resolveById(?int $id): ?static
    {
        if (!$id) {
            return null;
        }

        return EmailMessage::find($id) ?: MmsMessage::find($id);
    }

    /** Admin edit URL for this notifier variant. */
    public function adminEditUrl(): string
    {
        if (!$this->id) {
            return '';
        }

        return admin_url('admin.php?page=tssg-message-' . static::TYPE . '&id=' . $this->id);
    }

    /** @return static[] */
    public static function allOfType(): array
    {
        return array_values(array_filter(
            static::repo()?->all() ?? [],
            fn($m) => ($m->type ?? '') === static::TYPE
        ));
    }
}
