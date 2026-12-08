<?php
// src/Mail/Transports/MailTransport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail\Transports;

defined('ABSPATH') || exit;

/**
 * The seam every email of Works' leaves through (MAIL.md, Part 8),
 * as AiProviderDriver is the seam every model call leaves through:
 * one call site, EmailService::send(), and a driver behind it.
 * SmtpTransport signs in to a business mailbox; WpMailTransport is
 * the site's own mailer, for a site with no mailbox and for the
 * minutes a mailbox cannot be reached.
 */
interface MailTransport
{
    /** Hands one finished email to a server. The result is one of four answers: sent, unreachable, retry or refused. */
    public function send(OutgoingMail $mail): SendResult;
}
