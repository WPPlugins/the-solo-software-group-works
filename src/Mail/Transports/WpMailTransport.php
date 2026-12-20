<?php
// src/Mail/Transports/WpMailTransport.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail\Transports;

defined('ABSPATH') || exit;

/**
 * The site's own mailer: the wp_mail() call EmailService made before
 * there was a seam, with the same header lines in the same order
 * (MAIL.md, Part 8). Whatever mail plugin the site runs still
 * carries the email, and may still set a From of its own.
 *
 * It is the road for a site with no mailbox, and for the minutes a
 * mailbox cannot be reached. wp_mail() says only yes or no, so a no
 * is answered as retry: nothing is known to be final, and the queue
 * tries the email again as it always has.
 *
 * It carries automatic mail, one email a person. An email a person
 * wrote was written as its mailbox and names everyone on it, and
 * this road promises neither, so one that names more than its one
 * recipient is refused here and never sent short.
 */
final class WpMailTransport implements MailTransport
{
    /** @param string $fromAddress the site's From address, or '' to leave the From to the site's mailer */
    public function __construct(private readonly string $fromAddress = '')
    {
    }

    public function send(OutgoingMail $mail): SendResult
    {
        if ($mail->namesMore()) {
            return SendResult::refused('An email to several people leaves by its mailbox only.');
        }

        $headers = ['Content-Type: text/html; charset=UTF-8'];

        if ($mail->fromName !== '' && $this->fromAddress !== '') {
            $headers[] = 'From: ' . $mail->fromName . ' <' . $this->fromAddress . '>';
        }

        if ($mail->replyTo !== '') {
            $headers[] = 'Reply-To: ' . $mail->replyTo;
        }

        foreach ($mail->headers as $name => $value) {
            $headers[] = $name . ': ' . $value;
        }

        try {
            $taken = wp_mail($mail->to, $mail->subject, $mail->html, $headers, $mail->attachments);
        } catch (\Throwable $e) {
            return SendResult::retry($e->getMessage());
        }

        return $taken ? SendResult::sent() : SendResult::retry('wp_mail returned false');
    }
}
