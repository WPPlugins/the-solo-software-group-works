<?php
// src/Handlers/MailSetupHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Controllers\Admin\MailSetupController;
use TSSG\Works\Mail\Hosts\HostMailboxes;
use TSSG\Works\Mail\MailSetup;

/**
 * Mail setup's own actions (MAIL.md, Part 5), a Works Admin's: the
 * step completed, the domain setup reads, how setup stands now, and
 * Finish. A mailbox is connected and tested through MailboxHandler,
 * and where replies go saves through core's settings save, so this
 * handler writes the wizard's own state and nothing else.
 *
 * A press that changes what a step shows is answered with the parts
 * to redraw, each the partial the page drew it from: html holds
 * them by the name the page keeps them under (data-mail-body).
 */
final class MailSetupHandler extends AbstractAjaxHandler
{
    private const PARTIALS = 'admin.modules.mail.partials.';

    protected static function nonceAction(): string
    {
        return 'tssg_mail_setup';
    }

    protected static function actions(): array
    {
        return [
            'tssg_mail_setup_progress' => 'progress',
            'tssg_mail_setup_locate'   => 'locate',
            'tssg_mail_setup_status'   => 'status',
            'tssg_mail_setup_finish'   => 'finish',
        ];
    }

    /** POST: step, the step core's wizard.js records on Next and on Skip. */
    public static function progress(): array
    {
        $step = self::optionalKey('step');

        if (!MailSetup::saveStep($step)) {
            throw new AjaxException('Unknown wizard step.');
        }

        return ['step' => $step];
    }

    /**
     * POST: domain, what a person typed for setup to read instead,
     * or nothing to read the same domain again. Answers what the
     * first step says now, and the guide, Create and the host's
     * addresses for replies the second shows for it. What was typed
     * may be an address or start with @: the domain is what follows
     * the last @ (MailSetup::nameDomain()).
     */
    public static function locate(): array
    {
        $typed = trim(self::optionalString('domain'));

        if ($typed !== '' && !MailSetup::nameDomain($typed)) {
            throw new AjaxException('That does not read as a domain. Type what your email addresses end in after the @, such as yourbusiness.com.');
        }

        $located = MailSetupController::located();
        $create  = $located['create'] !== null;

        return [
            'domain'    => $located['domain'],
            'suggested' => $located['suggested'],
            'html'      => [
                'where'   => tssg_works_render_view(self::PARTIALS . 'mail-setup-where-body', $located),
                'guide'   => tssg_works_render_view(self::PARTIALS . 'mail-guide', $located),
                // Create, where the build, the license and the host
                // offer it for the domain (paid; absent from the free build)
                'create'  => $create && class_exists(HostMailboxes::class) ? tssg_works_render_view('admin.modules.mail.partials.mail-setup-create', $located) : '',
                'replies' => $create && class_exists(HostMailboxes::class) ? tssg_works_render_view('admin.modules.mail.partials.mail-setup-replies', $located) : '',
            ],
        ];
    }

    /**
     * How setup stands now, for the page to redraw after a mailbox
     * is connected or tested and each time the last step is opened,
     * since the steps before it save on their own.
     */
    public static function status(): array
    {
        return self::standing();
    }

    /**
     * Finish. Refused with the step to open while no mailbox is
     * connected. A second press answers as the first did.
     */
    public static function finish(): array
    {
        $refusal = MailSetup::finish();

        if ($refusal !== null) {
            throw new AjaxException($refusal, 400, ['step' => 'addresses']);
        }

        return ['message' => 'Automatic email is set up.'] + self::standing();
    }

    /** @return array{connected: bool, done: bool, html: array<string, string>} */
    private static function standing(): array
    {
        $standing = MailSetupController::standing();

        return [
            'connected' => $standing['mailbox'] !== null,
            'done'      => $standing['isDone'],
            'html'      => [
                'mailbox' => tssg_works_render_view(self::PARTIALS . 'mail-setup-mailbox', $standing),
                'test'    => tssg_works_render_view(self::PARTIALS . 'mail-setup-test-body', $standing),
                'done'    => tssg_works_render_view(self::PARTIALS . 'mail-setup-done-body', $standing),
            ],
        ];
    }
}
