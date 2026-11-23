<?php
// src/Components/ClientDraftNotice.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Settings\Settings;

/**
 * The notice on a draft client's page: what the client still needs
 * before it is one, and what happens to a draft that never gets it.
 * A draft is on no list but Drafts and in no picker, and the daily
 * cleanup discards it, so a client saved with a name and nothing to
 * reach it by was lost a day later with no word on its page.
 *
 * The item page's arrangement (item-edit.blade.php): the notice is
 * in the page from the start and hidden until the draft holds
 * something, and client.js shows it after a save that leaves the
 * client a draft and hides it on the save that completes it. What
 * is needed is AbstractClient::draftNeeds(), the rule the promotion
 * reads; the script works the same answer out from which of the
 * fields hold something and whether the client has a contact, so
 * the attributes below hand it both as the stored row has them.
 *
 * Usage:
 *   <x-tssg.client-draft-notice :model="$model" />
 */
class ClientDraftNotice extends Component
{
    /** The client's own fields that answer the way to reach it. */
    private const CONTACT_FIELDS = ['email', 'phone'];

    public bool $isDraft;

    /** @var string[] Of AbstractClient::NEEDS_NAME and NEEDS_CONTACT */
    public array $needs;

    /** @var array<string, string> need => phrase */
    public array $phrases;

    /** @var string[] */
    public array $nameFields;

    /** @var string[] The name and contact fields that hold something */
    public array $held = [];

    public int $contacts;
    public bool $hasDetails;

    public function __construct(AbstractClient $model)
    {
        $this->isDraft    = $model->isDraft();
        $this->needs      = $model->draftNeeds();
        $this->phrases    = $model->draftNeedPhrases();
        $this->nameFields = $model->draftNameFields();
        $this->contacts   = method_exists($model, 'contactCount') ? $model->contactCount() : 0;

        foreach (array_merge($this->nameFields, self::CONTACT_FIELDS) as $field) {
            if (trim((string) ($model->$field ?? '')) !== '') {
                $this->held[] = $field;
            }
        }

        $this->hasDetails = $this->held !== []
            || $this->contacts > 0
            || !$model->primaryAddressBlank();
    }

    /** Hidden on a client that is one, and on a draft nobody has typed into. */
    public function shown(): bool
    {
        return $this->isDraft && $this->hasDetails && $this->needs !== [];
    }

    /** "a name and an email or a phone number", from what is missing. */
    public function needsText(): string
    {
        $needs = $this->needs !== [] ? $this->needs : array_keys($this->phrases);

        return implode(' and ', array_map(fn (string $need): string => $this->phrases[$need] ?? '', $needs));
    }

    /** How long the cleanup leaves a draft: "a day", "3 days", "12 hours" (core's Settings::draftWindow()). */
    public function window(): string
    {
        return Settings::draftWindow();
    }

    public function phrasesJson(): string
    {
        return (string) wp_json_encode($this->phrases);
    }

    public function render(): string
    {
        return 'admin.components.client-draft-notice';
    }
}
