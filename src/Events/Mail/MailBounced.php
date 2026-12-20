<?php
// src/Events/Mail/MailBounced.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Events\AbstractDomainEvent;

/**
 * An address was marked bounced (MAIL.md, Part 8, Bounces): a mail
 * server said the address itself is dead, at the moment of sending or
 * in a delivery report afterwards. Dispatched once when the mark is
 * made, not for each later email that bounces off the same address.
 *
 * It names the address and no record, since an address can be on a
 * client, a contact and a vendor at once and core knows none of them.
 * An app that keeps records by address looks its own up: the CRM
 * clears the address's verified mark and writes the client's
 * activity. The warning a person sees is not the listener's to keep.
 * It is drawn from the mark itself (Mail\Bounces::markOf()), so it
 * shows where no listener ran.
 */
final class MailBounced extends AbstractDomainEvent
{
    public const NAME = 'mail_bounced';

    /**
     * @param int    $addressId the mark's row in tssg_works_mail_addresses
     * @param string $address   lower case
     * @param string $words     the server's answer, as the mark keeps it
     * @param string $bouncedAt when the mark was made, on the site's clock
     */
    public function __construct(
        public readonly int $addressId,
        public readonly string $address,
        public readonly string $words,
        public readonly string $bouncedAt,
        ?string $occurredAt = null,
    ) {
        parent::__construct($occurredAt);
    }

    public function sourceType(): string
    {
        return 'mail_address';
    }

    public function sourceId(): int
    {
        return $this->addressId;
    }

    protected function fingerprint(): array
    {
        return [
            'address'    => $this->address,
            'bounced_at' => $this->bouncedAt,
        ];
    }

    protected function payload(): array
    {
        return [
            'address'    => $this->address,
            'words'      => $this->words,
            'bounced_at' => $this->bouncedAt,
        ];
    }
}
