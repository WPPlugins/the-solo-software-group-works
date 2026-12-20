<?php
// src/Contracts/MailConsumer.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Contracts;

defined('ABSPATH') || exit;

/**
 * An app's taker of the mail that arrives in a mailbox marked for it
 * (MAIL.md, Part 11, A mailbox an app consumes): Books' receipts@
 * hands each email to its receipt inbox, which keeps its own rules.
 * An app lists its consumers in AbstractApp::mailConsumers() by key,
 * and a mailbox names the key in its consumer column.
 *
 * Mail\MailSync asks the consumer once for each email it places in
 * the marked mailbox. What the consumer takes is its own to keep: an
 * answer of true says the email is the app's and need not show in the
 * Inbox. The email stays on the server either way, since Works
 * changes nothing in a mailbox.
 */
interface MailConsumer
{
    /** Takes one arriving email for the app. True when it is the app's and need not show in the Inbox. */
    public function accept(\TSSG\Works\Mail\MailDelivery $mail): bool;
}
