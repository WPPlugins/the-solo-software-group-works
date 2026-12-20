<?php
// src/Controllers/Admin/MailSetupController.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\Edition;
use TSSG\Works\Bootstrap\Enqueue\AssetConfig;
use TSSG\Works\Bootstrap\WizardSteps;
use TSSG\Works\Controllers\Admin\Abstract\AbstractController;
use TSSG\Works\Mail\Discovery;
use TSSG\Works\Mail\Hosts\HostMailboxes;
use TSSG\Works\Mail\Mailboxes;
use TSSG\Works\Mail\MailSetup;
use TSSG\Works\Service\EmailService;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Utils\FormatUtils;

/**
 * Mail setup (MAIL.md, Part 5): the wizard that connects the mailbox
 * automatic mail leaves through. On screen it is automatic email's
 * setup, "Set up automatic email" (MAIL.md, decision 58), since it
 * sets up that one mailbox and no other. A hidden page, a Works Admin's,
 * drawn on core's wizard shell (wizard-layout.blade.php, wizard.js)
 * as the Books wizard is: one render, one step shown, the open step
 * mirrored in ?step= so a reload returns to it.
 *
 * Nothing waits on this wizard. Until a mailbox is connected, mail
 * goes by the site's own mailer as it always has, so the page closes
 * nothing, the masthead's way out is a link back to Settings > Mail
 * that records nothing, and the wizard opens again whenever a
 * mailbox is to be changed.
 *
 * The page reads DNS once, for what the first step says. Every press
 * posts to MailSetupHandler or MailboxHandler from mail-setup.js, and
 * where Create is offered to MailHostHandler from mail-create.js; the
 * parts of a step a press changes are partials the page and the
 * handler both draw, from located() and standing().
 */
final class MailSetupController extends AbstractController
{
    public const SLUG = MailSetup::PAGE;

    protected function capability(): string
    {
        return Access::CAP_ADMIN;
    }

    /** No model: a mailbox is written by Mail\Mailboxes alone, and the page's tier is stated above. */
    protected function modelClass(): string
    {
        return '';
    }

    protected function viewPath(): string
    {
        return 'admin.modules.mail.mail-setup';
    }

    protected function pageTitle(): string
    {
        return 'Set up automatic email';
    }

    protected function menuTitle(): string
    {
        return '';
    }

    protected function menuSlug(): string
    {
        return self::SLUG;
    }

    public function render(): void
    {
        // The page is registered under this capability and core
        // refuses the request before this runs; the check is restated
        // here, where the page is drawn.
        if (!current_user_can($this->capability())) {
            wp_die('You do not have permission to access this page.', 'Access denied', ['response' => 403]);
        }

        $steps   = MailSetup::steps();
        $done    = MailSetup::isDone();
        $replyTo = Settings::string(SettingKeys::EMAIL_REPLY_TO, '');
        $reply   = SettingsController::mailReply();

        [$backLabel, $backUrl] = self::wayBack();

        tssg_works_display_view($this->viewPath(), [
            'brandUrl'        => AssetConfig::brandMark(),
            'productName'     => Edition::name(),
            'wizardTitle'     => $done ? 'Automatic email' : 'Set up automatic email',
            'wizardSubtitle'  => $done
                ? 'How your automatic emails are sent. Change anything here, or under Settings, Mail.'
                : 'The mailbox Works sends your invoices, reminders and notices from.',
            'wizardSkipLabel' => $backLabel,
            'wizardExitUrl'   => $backUrl,
            'backLabel'       => $backLabel,
            'backUrl'         => $backUrl,
            'steps'           => $steps,
            'resumeStep'      => self::resumeStep(array_keys($steps), $done),
            'replyTo'         => $replyTo,
            // Where a reply goes while the field is empty, which the
            // field's own line names; the main mailbox, once one is
            // named, whatever the field holds (mailReply)
            'replyToNow'      => $replyTo === '' && !$reply['main'] ? EmailService::businessReplyTo() : '',
            'mailReply'       => $reply,
            // Your team, where this edition walks it (MailSetup::steps())
            'team'            => isset($steps[MailSetup::STEP_TEAM]) && class_exists(MailboxesListController::class)
                ? MailboxesListController::team()
                : null,
        ] + self::located() + self::standing());
    }

    /**
     * Where the masthead's link and the button that takes Finish's
     * place lead, and what they say: the page Mail setup was opened
     * from where its address names one (MailSetup::FROM), the
     * install wizard's Connections step or the dashboard, else
     * Settings > Mail (MAIL.md, decision 64).
     *
     * @return array{0: string, 1: string}
     */
    private static function wayBack(): array
    {
        return match (WizardSteps::from(MailSetup::FROM)) {
            MailSetup::FROM_SETUP     => [
                'Back to setup',
                admin_url('admin.php?page=' . InstallWizardController::SLUG . '&step=connections'),
            ],
            MailSetup::FROM_DASHBOARD => ['Back to dashboard', admin_url('admin.php?page=' . self::PARENT_SLUG)],
            default                   => ['Back to Settings', Settings::sectionUrl('mail')],
        };
    }

    /**
     * What the first step says of the domain setup reads, and what
     * the second shows for it: the guide to making a mailbox there
     * and the address it suggests. For the page, and for the handler
     * when a person names another domain or looks it up again. Reads
     * DNS, so lookedAt is now.
     *
     * @return array<string, mixed>
     */
    public static function located(): array
    {
        $domain    = MailSetup::domain();
        $found     = MailSetup::found($domain);
        $suggested = MailSetup::suggestedAddress($found, $domain);
        $create    = self::create($domain, $found, $suggested);

        // Where the host makes the mailbox in one press, the answer
        // says so in place of how to make it by hand
        if ($create !== null) {
            $found['next'] = MailSetup::nextWithCreate();
        }

        return [
            'domain'    => $domain,
            'found'     => $found,
            'guide'     => MailSetup::guide($found),
            'suggested' => $suggested,
            'create'    => $create,
            'lookedAt'  => FormatUtils::time(current_time('mysql')),
        ];
    }

    /**
     * What Create offers on the Mailbox step (MAIL.md, Part 5,
     * Create, on cPanel): the web host's name, the mailboxes the
     * account has on the domain, and the name suggested for the one automatic
     * mail leaves through. Null where it is not offered, and the step
     * offers the guided path: the build or the license does not carry
     * it, the mail is not on this server, or the panel did not answer.
     *
     * @param array{where: string} $found
     * @return array{host: string, existing: list<string>, name: string}|null
     */
    private static function create(string $domain, array $found, string $suggested): ?array
    {
        if ($found['where'] !== Discovery::HERE || !Access::available(Access::FEATURE_MAIL) || !class_exists(HostMailboxes::class)) {
            return null;
        }

        $offer = HostMailboxes::offer($domain);

        return $offer !== null ? $offer + ['name' => (string) strstr($suggested, '@', true)] : null;
    }

    /**
     * How setup stands: the mailbox automatic mail leaves through,
     * the test, and the last step's list. For the page, and for the
     * handler, which answers the parts drawn from it fresh after a
     * press that changed one.
     *
     * @return array<string, mixed>
     */
    public static function standing(): array
    {
        $mailbox = Mailboxes::automatic();

        return [
            'mailbox'     => $mailbox !== null ? Mailboxes::describe($mailbox) : null,
            // Without Mail's paid feature a site sends through one
            // mailbox, and connecting another takes its place
            'oneMailbox'  => !Access::available(Access::FEATURE_MAIL),
            'testTo'      => (string) wp_get_current_user()->user_email,
            'tested'      => MailSetup::tested($mailbox),
            'settling'    => MailSetup::settling(),
            'summary'     => MailSetup::summary(),
            'isDone'      => MailSetup::isDone(),
            'madeAtHost'  => MailSetup::madeAtHost(),
            'settingsUrl' => Settings::sectionUrl('mail'),
        ];
    }

    /**
     * The step the page opens on: the one its address names, else
     * the one after the last completed, else the first. Once setup
     * is finished a visit is to change something, and starts at the
     * first.
     *
     * @param list<string> $keys
     */
    private static function resumeStep(array $keys, bool $done): string
    {
        $requested = WizardSteps::requested($keys);

        if ($requested !== '') {
            return $requested;
        }

        $index = $done ? false : array_search((string) (MailSetup::progress()['step'] ?? ''), $keys, true);

        return $index === false ? $keys[0] : $keys[min($index + 1, count($keys) - 1)];
    }
}
