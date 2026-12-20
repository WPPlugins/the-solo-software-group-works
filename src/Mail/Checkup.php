<?php
// src/Mail/Checkup.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail;

defined('ABSPATH') || exit;

use Closure;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Mail\Hosts\DnsHosts;
use TSSG\Works\Mail\Hosts\HostGuides;
use TSSG\Works\Model\Mailbox;
use TSSG\Works\Service\EmailService;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Tasks\Scheduler;
use TSSG\Works\Utils\FormatUtils;

/**
 * What stands between the business's mail and the inbox, each with
 * its fix (MAIL.md, Part 8, The checkup): the rows that DNS and the
 * site's own settings answer, which both editions draw. Each row is
 * read from where the mail leaves: the automatic mailbox's server, or
 * this website's own mailer where there is none. The rows that ask
 * the web host or read mail back are the paid edition's, and
 * CheckupPremium adds them to a run where the build carries it and
 * the license allows.
 *
 * A row is:
 *   key    what it checks
 *   label  as the list names it
 *   state  pass, warn (worth a look), fail (needs fixing) or unread
 *          (Works could not tell from here)
 *   what   what the row checks, for a person who has not met the word
 *          (What is this?, MAIL.md, decision 67)
 *   says   what Works found
 *   found  records the row shows, each whole, or []: the records as
 *          they are where there are too many, under found_label, the
 *          line that says what they are
 *   fix    what to do, '' on a pass
 *   paste  a DNS record to set, ['name', 'type', 'value', 'where'],
 *          where naming the company that manages the domain's DNS
 *          where Works knows it by its name servers (DnsHosts), or null
 *   link   where it is changed, ['label', 'url'], or null: for a
 *          record to set, that company's own page on setting one
 *   press  a fix Works makes itself in one press, ['action', 'label',
 *          'busy', 'hint'], or null: the paid edition's, on a host
 *          whose panel answers
 *
 * A run is kept a week with what it was read against, so a page
 * draws the last one without asking DNS again, and a change of
 * mailbox or From address sets it aside. Check again reads every row
 * afresh. The sibling is SetupChecklist, whose rows are the setup
 * steps' as these are the mail's.
 */
final class Checkup
{
    public const PASS   = 'pass';
    public const WARN   = 'warn';
    public const FAIL   = 'fail';
    public const UNREAD = 'unread';

    private const LABELS = [
        'from'        => 'Who your emails are from',
        'spf'         => 'Servers allowed to send (SPF)',
        'dmarc'       => 'Your domain\'s policy (DMARC)',
        'mx'          => 'Mail to your domain (MX)',
        'plugin'      => 'Other mail plugins',
        'certificate' => 'The mail server\'s certificate',
        'cron'        => 'Sending on time (cron)',
    ];

    /** What each row checks, said once a press asks (What is this?). */
    private const WHAT = [
        'from'        => 'The address your emails say they come from. Gmail, Yahoo and Outlook turn away mail that claims one of their addresses but leaves another server, so it should be an address on your own domain.',
        'spf'         => 'A line in your domain\'s settings (its DNS) that names the servers allowed to send its email. A receiving server checks it, and mail from a server it does not name looks forged.',
        'dmarc'       => 'A line in your DNS that tells a receiving server what to do with mail that fails the checks above. Gmail and Yahoo expect one from every domain that sends to them.',
        'mx'          => 'Where email sent to your domain is delivered. Replies and bounced emails go there, so it should be where your mailbox is.',
        'plugin'      => 'A plugin such as WP Mail SMTP or FluentSMTP takes over the email this website sends, and can put its own From address on every one of them, Works\' included.',
        'certificate' => 'Proof the mail server is the one it says it is. Works checks it before every send, so nobody in between can read your emails or the mailbox password.',
        'cron'        => 'Works sends queued emails on a timer. A cron job at your web host keeps the timer on time; without one, emails wait for someone to visit the website.',
    ];

    /** What a row's state is called beside its label. */
    private const VERDICTS = [
        self::PASS   => 'Passed',
        self::WARN   => 'Worth a look',
        self::FAIL   => 'Needs fixing',
        self::UNREAD => 'Could not tell',
    ];

    /** Where to look when a row cannot be read here: a receiving server's own verdict, with no third party. */
    public const GMAIL_VERDICT = 'To see a receiving server\'s own verdict, open an email Works sent to a Gmail address and choose Show original.';

    public const AGAIN = 'Check again in a moment.';

    /** What a row's found records are, where the row does not say otherwise. */
    private const FOUND_AS_NOW = 'As they are now:';

    private const KEPT      = 'tssg_works_mail_checkup';
    private const KEPT_DAYS = 7;

    /**
     * Where each domain's DNS is managed (DnsHosts::of()), asked once a
     * request and only by a row with a record to set.
     *
     * @var array<string, array{name: string, url: string}|null>
     */
    private static array $dnsHosts = [];

    // -- Running it

    /**
     * Reads every row afresh and keeps the answer. checked says when,
     * as the list says it under the rows.
     *
     * @return array{rows: list<array<string, mixed>>, at: string, checked: string, on: string}
     */
    public static function run(): array
    {
        $road = self::road();
        $at   = current_time('mysql');

        $rows = array_values(array_filter([
            self::from($road),
            self::spf($road),
            self::dmarc($road),
            self::mx($road),
            self::plugin($road),
            self::certificate($road),
            self::cron(),
        ]));

        if (class_exists(CheckupPremium::class) && Access::available(Access::FEATURE_MAIL)) {
            $rows = CheckupPremium::rows($rows, $road);
        }

        $run = [
            'rows'    => $rows,
            'at'      => $at,
            'checked' => 'Checked ' . FormatUtils::date($at) . ' at ' . FormatUtils::time($at) . '.',
            'on'      => self::fingerprint($road),
        ];

        set_transient(self::KEPT, $run, self::KEPT_DAYS * DAY_IN_SECONDS);

        return $run;
    }

    /**
     * The last run, or null where there is none, or it was read
     * against another mailbox or From address than the ones in use.
     *
     * @return array{rows: list<array<string, mixed>>, at: string, checked: string, on: string}|null
     */
    public static function last(): ?array
    {
        $run = get_transient(self::KEPT);

        if (!is_array($run) || !isset($run['rows'], $run['at'], $run['checked'], $run['on'])) {
            return null;
        }

        if ($run['on'] !== self::fingerprint(self::road())) {
            return null;
        }

        // A run kept before the rows said what they check says it now
        $run['rows'] = array_map(static fn (array $row): array => self::filled($row), $run['rows']);

        return $run;
    }

    /**
     * A kept row with what a row has carried since 3.0.4, what it
     * checks, the records found and where a record is set, and since
     * 3.0.5, what the records found are and a fix Works makes itself.
     *
     * A run is kept for days, so a line that held until a time is
     * not said once the time is past: a row that names one in
     * fix_until, as the paid edition's passing SPF row does while a
     * record Works set is new (CheckupPremium::settling()), is drawn
     * without its fix from then on.
     *
     * @param  array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function filled(array $row): array
    {
        $row += ['what' => self::WHAT[$row['key'] ?? ''] ?? '', 'found' => [], 'found_label' => self::FOUND_AS_NOW, 'press' => null];

        if (is_array($row['paste'] ?? null)) {
            $row['paste'] += ['where' => self::whereUnknown((string) ($row['paste']['type'] ?? 'TXT'))];
        }

        if (is_int($row['fix_until'] ?? null) && time() >= $row['fix_until']) {
            $row['fix'] = '';
        }

        return $row;
    }

    /**
     * How many rows of a run need fixing: what the status line counts.
     * A row worth a look is no fault, and one Works could not read is
     * none it knows of.
     *
     * @param array{rows: list<array<string, mixed>>}|null $run
     */
    public static function failing(?array $run): int
    {
        return $run === null
            ? 0
            : count(array_filter($run['rows'], static fn (array $row): bool => $row['state'] === self::FAIL));
    }

    /**
     * One of the rows a fix acts on, read afresh and as both editions
     * read it, so a press never acts on a kept answer.
     *
     * @return array<string, mixed>|null
     */
    public static function read(string $key): ?array
    {
        return match ($key) {
            'spf'   => self::spf(self::road()),
            'cron'  => self::cron(),
            default => null,
        };
    }

    // -- Said in a few words

    /**
     * A run in a few words, for a list folded under them (the
     * Checkup section of Settings > Mail): the bar's segments, one a
     * row, passed first and needs fixing last; how many passed; the
     * rows that did not, by state, worst first; and when it was read.
     * No percentage, since the rows do not weigh the same.
     *
     * @param array{rows: list<array<string, mixed>>, checked: string}|null $run
     * @return array{segments: list<string>, passed: string, others: list<array{state: string, words: string}>, checked: string}
     */
    public static function summary(?array $run): array
    {
        if ($run === null) {
            return ['segments' => [], 'passed' => 'Not checked yet', 'others' => [], 'checked' => ''];
        }

        $count  = array_count_values(array_map(static fn (array $row): string => (string) $row['state'], $run['rows']));
        $total  = array_sum($count);
        $passed = $count[self::PASS] ?? 0;

        $segments = [];
        foreach ([self::PASS, self::WARN, self::UNREAD, self::FAIL] as $state) {
            $segments = array_merge($segments, array_fill(0, $count[$state] ?? 0, $state));
        }

        $others = [];
        foreach ([self::FAIL, self::WARN, self::UNREAD] as $state) {
            $n = $count[$state] ?? 0;

            if ($n > 0) {
                $others[] = ['state' => $state, 'words' => $n . ' ' . self::tallyWords($state, $n)];
            }
        }

        return [
            'segments' => $segments,
            'passed'   => $passed === $total ? 'All ' . $total . ' checks passed' : $passed . ' of ' . $total . ' passed',
            'others'   => $others,
            'checked'  => (string) $run['checked'],
        ];
    }

    /** What the rows of one state are called after their number in the summary. */
    private static function tallyWords(string $state, int $n): string
    {
        return match ($state) {
            self::FAIL   => $n === 1 ? 'needs fixing' : 'need fixing',
            self::WARN   => 'worth a look',
            default      => 'could not be read',
        };
    }

    // -- Where the mail leaves

    /**
     * The automatic mailbox, the address mail is from, the From
     * address of this website's own mailer, and the domain the
     * address is on.
     *
     * @return array{mailbox: ?Mailbox, address: string, fallback: string, domain: string}
     */
    public static function road(): array
    {
        $mailbox  = Mailboxes::automatic();
        $fallback = strtolower(trim(EmailService::mailerFrom()));
        $address  = $mailbox !== null ? strtolower((string) $mailbox->address) : $fallback;

        return [
            'mailbox'  => $mailbox,
            'address'  => $address,
            'fallback' => $fallback,
            'domain'   => (string) substr((string) strrchr($address, '@'), 1),
        ];
    }

    /**
     * Whether the mail leaves from the machine the site is on: by
     * this website's own mailer, with no plugin that sends it
     * elsewhere, or by a mailbox on this machine. Its web host then
     * signs it, and where the host has a filter, passes it on.
     *
     * @param array{mailbox: ?Mailbox} $road
     */
    public static function leavesHere(array $road): bool
    {
        $mailbox = $road['mailbox'];

        if ($mailbox !== null) {
            return $mailbox->isHosted() || Discovery::isHere(strtolower((string) $mailbox->smtp_host));
        }

        $plugin = self::mailPlugin();

        return $plugin === null || !$plugin['elsewhere'];
    }

    /** @param array{mailbox: ?Mailbox, fallback: string} $road */
    private static function fingerprint(array $road): string
    {
        $mailbox = $road['mailbox'];

        return md5((string) wp_json_encode([
            $mailbox !== null ? (int) $mailbox->id : 0,
            $mailbox !== null ? (string) $mailbox->address : '',
            $mailbox !== null ? (string) $mailbox->smtp_host : '',
            $mailbox !== null ? $mailbox->tlsName() : '',
            $road['fallback'],
        ]));
    }

    // -- The rows

    /** @param array<string, mixed> $road */
    private static function from(array $road): array
    {
        $address = $road['address'];

        if ($road['mailbox'] === null) {
            $says    = 'Your emails are from ' . $address . ', sent by this website\'s own mailer.';
            $claimed = ServerPresets::claimed($address);

            if ($claimed === null) {
                return self::row('from', self::PASS, $says);
            }

            return self::row(
                'from',
                self::FAIL,
                $says,
                $claimed['why'] . ' ' . $claimed['way'],
                null,
                $claimed['closed'] ? self::senderLink() : ['label' => 'Connect a mailbox', 'url' => MailSetup::url('addresses')]
            );
        }

        $says    = 'Your emails are from ' . $address . ', sent through its own server.';
        $claimed = ServerPresets::claimed($road['fallback']);

        if ($claimed === null) {
            return self::row('from', self::PASS, $says);
        }

        return self::row(
            'from',
            self::WARN,
            $says . ' While that server cannot be reached, this website\'s own mailer sends them from ' . $road['fallback'] . '.',
            $claimed['why'] . ' Use an address on your own domain as the From address.',
            null,
            self::senderLink()
        );
    }

    /**
     * Whether the domain's SPF record lets the mail's sender send for
     * it. A provider's own domain is the provider's to keep, so the
     * row is left out for an address on one.
     *
     * @param array<string, mixed> $road
     */
    private static function spf(array $road): ?array
    {
        $domain = $road['domain'];

        if ($domain === '' || ServerPresets::isProviderDomain($domain)) {
            return null;
        }

        $sender = self::sender($road);

        if ($sender['why'] !== '') {
            return self::row('spf', self::UNREAD, $sender['why'], $sender['look']);
        }

        $records = Spf::records($domain);

        if ($records === null) {
            return self::row('spf', self::UNREAD, 'DNS did not answer for ' . $domain . '.', self::AGAIN);
        }

        if ($records === []) {
            return self::row(
                'spf',
                self::FAIL,
                $domain . ' has no SPF record, so it names no server as allowed to send its mail.',
                'Add this record, which lets ' . $sender['who'] . ' send for ' . $domain . '.',
                self::txt($domain, $domain, 'v=spf1 ' . $sender['mechanism'] . ' ~all'),
                self::dnsLink($domain)
            );
        }

        // The records as they are, and one that says what they say
        // together, where one record can
        if (count($records) > 1) {
            $joined = self::joined($records);
            $mended = $joined !== null ? self::mended($domain, $joined, $sender) : null;

            return self::row(
                'spf',
                self::FAIL,
                $domain . ' has ' . count($records) . ' SPF records, and a server that finds more than one obeys none of them.',
                match (true) {
                    $mended !== null => 'Replace them with this one record, which says what they say together and lets ' . $sender['who'] . ' send for ' . $domain . '.',
                    $joined !== null => 'Join them into one record that names ' . $sender['who'] . '. Works could not write one a receiving server would read.',
                    default          => 'Join them into one record. One of them hands the check to another domain (redirect=), so Works cannot join them for you.',
                },
                $mended !== null ? self::txt($domain, $domain, $mended) : null,
                self::dnsLink($domain),
                $records
            );
        }

        $answer = self::spfAnswer($domain, $sender);

        if ($answer['result'] === Spf::PASS) {
            return self::row('spf', self::PASS, $domain . '\'s SPF record lets ' . $sender['who'] . ' send its mail.');
        }

        if ($answer['result'] === Spf::TEMPERROR) {
            return self::row('spf', self::UNREAD, 'DNS did not answer for a name ' . $domain . '\'s SPF record asks after.', self::AGAIN);
        }

        // The record a row offers is one Works itself reads as
        // letting the sender send, or the row offers none
        $mended = self::mended($domain, $records[0], $sender);
        $paste  = $mended !== null ? self::txt($domain, $domain, $mended) : null;
        $link   = $mended !== null ? self::dnsLink($domain) : null;
        $who    = $sender['who'];

        return match ($answer['result']) {
            Spf::PERMERROR => self::row(
                'spf',
                self::FAIL,
                'A receiving server cannot read ' . $domain . '\'s SPF record: ' . $answer['why'] . '.',
                $mended !== null
                    ? 'Change the record to this one, which names ' . $who . ' ahead of the part a receiving server cannot read.'
                    : 'Mend the record. Until then a receiving server counts your emails as failing ' . $domain . '\'s check.',
                $paste,
                $link
            ),
            Spf::UNREAD    => self::row(
                'spf',
                self::UNREAD,
                'Works could not confirm ' . $domain . '\'s SPF record from here: it asks something Works does not read (a macro, exists or ptr).'
                    . ($sender['note'] !== '' ? ' ' . $sender['note'] : ''),
                $mended !== null
                    ? 'To be sure of it, change the record to this one, which names ' . $who . ' ahead of the part Works cannot read.'
                    : self::GMAIL_VERDICT,
                $paste,
                $link
            ),
            default        => self::row(
                'spf',
                self::FAIL,
                $domain . '\'s SPF record does not let ' . $who . ' send its mail, so a receiving server may mark your emails as spam or turn them away.'
                    . ($sender['note'] !== '' ? ' ' . $sender['note'] : ''),
                $mended !== null
                    ? 'Change the record to this one, which adds ' . $who . '.'
                    : 'Change the record so that it names ' . $who . '.',
                $paste,
                $link
            ),
        };
    }

    /**
     * Who sends the mail, as an SPF record names it: a provider by the
     * record of its own the business's record includes, a web host's
     * outgoing filter the same way, or a server by its addresses. who
     * is how a sentence names it, mechanism what a record adds for it
     * and note what a row that does not pass says of it besides. why
     * says why Works cannot tell, and look where to, '' where it can.
     *
     * @param  array<string, mixed> $road
     * @return array{who: string, includes: list<string>, addresses: list<string>, mechanism: string, note: string, why: string, look: string}
     */
    private static function sender(array $road): array
    {
        $mailbox = $road['mailbox'];

        if ($mailbox !== null) {
            $server   = strtolower((string) $mailbox->smtp_host);
            $provider = ServerPresets::keyOfServer($server);

            if ($provider === null) {
                return self::filter(self::hostOf($server)) ?? self::server($server, $server);
            }

            $label    = (string) (ServerPresets::get($provider)['label'] ?? $server);
            $includes = ServerPresets::spfOf($server);

            return [
                'who'       => $label,
                'includes'  => $includes,
                'addresses' => [],
                'mechanism' => $includes !== [] ? 'include:' . $includes[0] : '',
                'note'      => '',
                'why'       => $includes !== [] ? '' : 'Works does not know which record ' . $label . ' asks a domain to name for ' . $server . '.',
                'look'      => $includes !== [] ? '' : $label . '\'s own setup pages give it. ' . self::GMAIL_VERDICT,
            ];
        }

        $plugin = self::mailPlugin();

        if ($plugin !== null && $plugin['elsewhere']) {
            return [
                'who'       => $plugin['name'],
                'includes'  => [],
                'addresses' => [],
                'mechanism' => '',
                'note'      => '',
                'why'       => 'Your emails leave through ' . $plugin['name'] . ', by the service it is set to, so the record has to name that service.',
                'look'      => $plugin['name'] . '\'s settings say which record it asks for.',
            ];
        }

        $name = strtolower((string) gethostname());

        return self::filter(HostGuides::here()) ?? self::server($name, 'this website\'s server (' . $name . ')');
    }

    /**
     * The web host a mailbox's server is a machine of, where Works
     * knows the host: by the server's own name, or by its being the
     * machine the site is on.
     *
     * @return array<string, mixed>|null
     */
    private static function hostOf(string $server): ?array
    {
        $key = HostGuides::ofMachine($server);

        if ($key !== null) {
            return HostGuides::get($key);
        }

        return Discovery::isHere($server) ? HostGuides::here() : null;
    }

    /**
     * The sender where a web host passes its machines' mail through
     * a filter of its own on the way out (HostGuides' outgoing): a
     * receiving server sees the filter's addresses and never the
     * machine's, and the host lists them in a record of its own, so
     * the filter is asked after as a provider is. Null for a host
     * whose machines send for themselves, and for none.
     *
     * @param  array<string, mixed>|null $host
     * @return array{who: string, includes: list<string>, addresses: list<string>, mechanism: string, note: string, why: string, look: string}|null
     */
    private static function filter(?array $host): ?array
    {
        $record = (string) ($host['outgoing'] ?? '');

        if ($record === '') {
            return null;
        }

        $name = (string) $host['name'];

        return [
            'who'       => $name . '\'s outgoing mail servers',
            'includes'  => [$record],
            'addresses' => [],
            'mechanism' => 'include:' . $record,
            'note'      => $name . ' sends its customers\' mail out through servers of its own, and those are the ones a receiving server sees.',
            'why'       => '',
            'look'      => '',
        ];
    }

    /** @return array{who: string, includes: list<string>, addresses: list<string>, mechanism: string, note: string, why: string, look: string} */
    private static function server(string $name, string $who): array
    {
        $addresses = Discovery::publicAddresses($name);

        return [
            'who'       => $who,
            'includes'  => [],
            'addresses' => $addresses,
            'mechanism' => 'a:' . $name,
            'note'      => '',
            'why'       => $addresses === [] ? 'Works could not tell which address ' . $name . ' sends from.' : '',
            'look'      => $addresses === [] ? self::GMAIL_VERDICT : '',
        ];
    }

    /**
     * What the record says of the sender: of a provider or a host's
     * filter, by its own record; of a server, the first answer that
     * is not a pass among its addresses, since mail may leave from
     * any of them. $read stands in for DNS where a record that is not
     * published yet is the one asked about.
     *
     * @param  array{includes: list<string>, addresses: list<string>} $sender
     * @return array{result: string, why: string}
     */
    private static function spfAnswer(string $domain, array $sender, ?Closure $read = null): array
    {
        if ($sender['includes'] !== []) {
            return Spf::forProvider($domain, $sender['includes'], $read);
        }

        $answer = ['result' => Spf::NONE, 'why' => ''];

        foreach ($sender['addresses'] as $address) {
            $answer = Spf::forAddress($domain, $address, $read);

            if ($answer['result'] !== Spf::PASS) {
                return $answer;
            }
        }

        return $answer;
    }

    /**
     * The record with the sender's mechanism in it, as Works would
     * have it set: before the term that ends the record, which leaves
     * every other sender as it was, and where that is not enough,
     * first, ahead of whatever stops a reading before it reaches the
     * sender. Each is read as a receiving server would read it, and
     * null is the answer where neither lets the sender send.
     *
     * @param array{includes: list<string>, addresses: list<string>, mechanism: string} $sender
     */
    private static function mended(string $domain, string $record, array $sender): ?string
    {
        if ($sender['mechanism'] === '') {
            return null;
        }

        foreach ([false, true] as $first) {
            $candidate = self::placed($record, $sender['mechanism'], $first);

            if (self::lets($domain, $candidate, $sender)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Whether Works reads a record, standing as the domain's own, as
     * letting the sender send. Every other name is read from DNS.
     *
     * @param array{includes: list<string>, addresses: list<string>} $sender
     */
    private static function lets(string $domain, string $record, array $sender): bool
    {
        $read = static fn (string $name, int $kind): ?array => $kind === DNS_TXT && strcasecmp(rtrim($name, '.'), $domain) === 0
            ? [['txt' => $record]]
            : Discovery::records($name, $kind);

        return self::spfAnswer($domain, $sender, $read)['result'] === Spf::PASS;
    }

    /**
     * The record with a mechanism in it once: first, right after
     * v=spf1, or before the term that ends the record, all or
     * redirect=, where the record does not hold it already.
     */
    private static function placed(string $record, string $mechanism, bool $first): string
    {
        $terms = preg_split('/\s+/', trim($record)) ?: [];
        $head  = (string) array_shift($terms);
        $held  = static fn (string $term): bool => strcasecmp(ltrim($term, '+'), $mechanism) === 0;

        if ($first) {
            $terms = array_values(array_filter($terms, static fn (string $term): bool => !$held($term)));

            return implode(' ', array_merge([$head, $mechanism], $terms));
        }

        if (array_filter($terms, $held) !== []) {
            return implode(' ', array_merge([$head], $terms));
        }

        foreach ($terms as $i => $term) {
            if (preg_match('/^([+\-~?]?all|redirect=.*)$/i', $term) === 1) {
                array_splice($terms, $i, 0, [$mechanism]);

                return implode(' ', array_merge([$head], $terms));
            }
        }

        return implode(' ', array_merge([$head], $terms, [$mechanism]));
    }

    /**
     * Several SPF records as one: each term of each, once, in the order
     * they come, and the first record's all. Null where one hands the
     * check to another domain (redirect=), which one record cannot do
     * for two.
     *
     * @param list<string> $records
     */
    private static function joined(array $records): ?string
    {
        $terms = [];
        $all   = '';

        foreach ($records as $record) {
            // The first term of each is its v=spf1
            foreach (array_slice(preg_split('/\s+/', trim($record)) ?: [], 1) as $term) {
                if (stripos($term, 'redirect=') === 0) {
                    return null;
                }

                if (preg_match('/^[+\-~?]?all$/i', $term) === 1) {
                    $all = $all !== '' ? $all : $term;
                    continue;
                }

                $terms[strtolower($term)] ??= $term;
            }
        }

        return 'v=spf1 ' . implode(' ', $terms) . ' ' . ($all !== '' ? $all : '~all');
    }

    /**
     * Whether the domain publishes a DMARC policy: its own, or its
     * parent's, which a receiving server reads where the domain has
     * none of its own.
     *
     * @param array<string, mixed> $road
     */
    private static function dmarc(array $road): ?array
    {
        $domain = $road['domain'];

        if ($domain === '' || ServerPresets::isProviderDomain($domain)) {
            return null;
        }

        $name    = $domain;
        $records = self::dmarcRecords($name);

        while ($records === [] && substr_count($name, '.') > 1) {
            $name    = (string) substr($name, strpos($name, '.') + 1);
            $records = self::dmarcRecords($name);
        }

        if ($records === null) {
            return self::row('dmarc', self::UNREAD, 'DNS did not answer for ' . $domain . '\'s DMARC record.', self::AGAIN);
        }

        if ($records === []) {
            return self::row(
                'dmarc',
                self::FAIL,
                $domain . ' has no DMARC record, the policy Gmail and Yahoo ask a domain that sends to them to publish.',
                'Add this record. p=none turns nothing away: it publishes the policy, which can be made stricter once your emails pass.',
                self::txt($domain, '_dmarc.' . $domain, 'v=DMARC1; p=none'),
                self::dnsLink($domain)
            );
        }

        // The records as they are, and the one to keep: the first that
        // names a policy, else the first with p=none put in
        if (count($records) > 1) {
            $named = array_values(array_filter($records, static fn (string $record): bool => self::policyOf($record) !== ''));

            return self::row(
                'dmarc',
                self::FAIL,
                '_dmarc.' . $name . ' has ' . count($records) . ' DMARC records, and a server that finds more than one obeys none of them.',
                $named !== []
                    ? 'Keep only this one, the first that names a policy, and delete the others.'
                    : 'Replace them with this one record. p=none turns nothing away: it publishes the policy, which can be made stricter once your emails pass.',
                self::txt($domain, '_dmarc.' . $name, $named[0] ?? self::withPolicy($records[0])),
                self::dnsLink($domain),
                $records
            );
        }

        $policy = self::policyOf($records[0]);

        if ($policy === '') {
            return self::row(
                'dmarc',
                self::FAIL,
                '_dmarc.' . $name . ' names no policy, so a receiving server sets it aside.',
                'Change it to this one, with p=none after v=DMARC1. p=none turns nothing away.',
                self::txt($domain, '_dmarc.' . $name, self::withPolicy($records[0])),
                self::dnsLink($domain)
            );
        }

        $whose = $name === $domain ? $domain . ' has a DMARC record' : $domain . ' follows ' . $name . '\'s DMARC record';

        $means = match ($policy) {
            'none'       => 'It asks nothing of a receiving server yet.',
            'quarantine' => 'Mail that fails the checks goes to spam.',
            default      => 'Mail that fails the checks is turned away.',
        };

        return self::row('dmarc', self::PASS, $whose . ', with the policy p=' . $policy . '. ' . $means);
    }

    /**
     * A name's DMARC records, each whole, or null where DNS gave no
     * answer.
     *
     * @return list<string>|null
     */
    private static function dmarcRecords(string $domain): ?array
    {
        $found = Discovery::records('_dmarc.' . $domain, DNS_TXT);

        if ($found === null) {
            return null;
        }

        $records = [];

        foreach ($found as $record) {
            $text = isset($record['entries']) && is_array($record['entries'])
                ? implode('', $record['entries'])
                : (string) ($record['txt'] ?? '');

            if (preg_match('/^v\s*=\s*DMARC1\s*(;|$)/i', $text) === 1) {
                $records[] = $text;
            }
        }

        return $records;
    }

    /** The policy a DMARC record names, none, quarantine or reject, or '' for none. */
    private static function policyOf(string $record): string
    {
        return preg_match('/;\s*p\s*=\s*(none|quarantine|reject)\s*(;|$)/i', $record, $found) === 1
            ? strtolower($found[1])
            : '';
    }

    /** A DMARC record with p=none after its version, and any p= that named no policy left out. */
    private static function withPolicy(string $record): string
    {
        $tags = array_values(array_filter(array_map('trim', explode(';', $record)), static fn (string $tag): bool => $tag !== ''));
        $rest = array_filter(array_slice($tags, 1), static fn (string $tag): bool => preg_match('/^p\s*=/i', $tag) !== 1);

        return implode('; ', array_merge(['v=DMARC1', 'p=none'], $rest));
    }

    /**
     * Where mail for the domain is delivered, and, with a mailbox,
     * whether that is where the mailbox is: mail sent back to its
     * address, a reply or a note that an email was not delivered,
     * lands there.
     *
     * @param array<string, mixed> $road
     */
    private static function mx(array $road): ?array
    {
        $domain = $road['domain'];

        if ($domain === '' || ServerPresets::isProviderDomain($domain)) {
            return null;
        }

        $at = Discovery::locate($domain);

        if ($at['where'] === Discovery::UNREAD) {
            return self::row('mx', self::UNREAD, 'DNS did not answer for ' . $domain . '\'s mail servers.', self::AGAIN);
        }

        // The way to email at this website's own host, where Works
        // knows the host and its steps
        if ($at['where'] === Discovery::NOWHERE) {
            $host = HostGuides::get((string) HostGuides::ofMachine((string) gethostname()));

            return self::row(
                'mx',
                self::FAIL,
                $domain . ' names no mail server, so mail sent back to ' . $road['address'] . ' has nowhere to go.',
                'Set up email for ' . $domain . ' with your web host or an email provider.',
                null,
                $host !== null && $host['link'] !== null
                    ? ['label' => 'How to make a mailbox at ' . $host['name'], 'url' => $host['link']['url']]
                    : null
            );
        }

        $where   = self::whereNamed($at);
        $mailbox = $road['mailbox'];

        if ($mailbox === null) {
            return self::row('mx', self::PASS, 'Mail for ' . $domain . ' is delivered to ' . $where . '.');
        }

        $delivers = Discovery::deliversTo($domain, (string) $mailbox->smtp_host);

        if ($delivers === null) {
            return self::row('mx', self::UNREAD, 'DNS did not answer for ' . $domain . '\'s mail servers.', self::AGAIN);
        }

        if ($delivers) {
            return self::row('mx', self::PASS, 'Mail for ' . $domain . ' is delivered to ' . $where . ', where ' . $road['address'] . ' is.');
        }

        return self::row(
            'mx',
            self::WARN,
            'Mail for ' . $domain . ' is delivered to ' . $where . ', not to the server ' . $road['address'] . ' sends through.',
            'Replies to ' . $road['address'] . ', and notes that an email could not be delivered, land at ' . $where
                . ' and never reach this mailbox. Connect a mailbox there instead, or have ' . $domain . '\'s mail delivered where this one is.',
            null,
            ['label' => 'Connect a mailbox', 'url' => MailSetup::url('addresses')]
        );
    }

    /** @param array{where: string, key: string, server: string} $at */
    private static function whereNamed(array $at): string
    {
        return match ($at['where']) {
            Discovery::HERE     => 'this website\'s server',
            Discovery::PROVIDER => (string) (ServerPresets::get($at['key'])['label'] ?? $at['server']),
            Discovery::HOST     => (string) (HostGuides::get($at['key'])['name'] ?? $at['server']),
            default             => $at['server'],
        };
    }

    /**
     * Whether a mail plugin puts another From address on the mail
     * this website's own mailer sends. Left out where none is on.
     *
     * @param array<string, mixed> $road
     */
    private static function plugin(array $road): ?array
    {
        $plugin = self::mailPlugin();

        if ($plugin === null) {
            return null;
        }

        $name = $plugin['name'];

        if ($road['mailbox'] !== null) {
            return self::row('plugin', self::PASS, $name . ' is on. Your emails leave through ' . $road['address'] . ' without it, so it changes nothing of theirs.');
        }

        if ($plugin['forced'] !== '' && $plugin['forced'] !== $road['address']) {
            return self::row(
                'plugin',
                self::FAIL,
                $name . ' puts ' . $plugin['forced'] . ' as the From address on every email this website\'s own mailer sends, in place of ' . $road['address'] . '.',
                'Turn off ' . $plugin['setting'] . ' in ' . $name . ', or connect a mailbox, which ' . $name . ' leaves alone.',
                null,
                ['label' => $name . '\'s settings', 'url' => $plugin['url']]
            );
        }

        return self::row('plugin', self::PASS, $name . ' is on and leaves your From address as it is.');
    }

    /**
     * The mail plugin that has the website's own mailer, where one is
     * on: its name, the From address it puts on every email where it
     * forces one, whether it sends by a service of its own rather than
     * by this server, and where the setting is.
     *
     * @return array{name: string, forced: string, elsewhere: bool, setting: string, url: string}|null
     */
    private static function mailPlugin(): ?array
    {
        if (function_exists('wp_mail_smtp')) {
            return self::wpMailSmtp();
        }

        if (defined('FLUENTMAIL')) {
            return self::fluentSmtp();
        }

        return null;
    }

    /**
     * WP Mail SMTP keeps its settings in one option, or in constants
     * where WPMS_ON is set. It forces its From address unless told
     * not to, and its mailer "mail" is PHP's own.
     *
     * @return array{name: string, forced: string, elsewhere: bool, setting: string, url: string}
     */
    private static function wpMailSmtp(): array
    {
        $option = get_option('wp_mail_smtp', []);
        $mail   = is_array($option) && is_array($option['mail'] ?? null) ? $option['mail'] : [];
        $fixed  = defined('WPMS_ON') && (bool) constant('WPMS_ON');

        $from   = $fixed && defined('WPMS_MAIL_FROM') ? (string) constant('WPMS_MAIL_FROM') : (string) ($mail['from_email'] ?? '');
        $force  = $fixed && defined('WPMS_MAIL_FROM_FORCE') ? (bool) constant('WPMS_MAIL_FROM_FORCE') : (bool) ($mail['from_email_force'] ?? true);
        $mailer = $fixed && defined('WPMS_MAILER') ? (string) constant('WPMS_MAILER') : (string) ($mail['mailer'] ?? 'mail');

        return [
            'name'      => 'WP Mail SMTP',
            'forced'    => $force ? strtolower(trim($from)) : '',
            'elsewhere' => $mailer !== '' && $mailer !== 'mail',
            'setting'   => 'Force From Email',
            'url'       => admin_url('admin.php?page=wp-mail-smtp'),
        ];
    }

    /**
     * FluentSMTP sends an email by the connection its From address is
     * listed under, else by the default one, which puts its own sender
     * on the email where it forces one. Its provider "default" is
     * PHP's own mailer.
     *
     * @return array{name: string, forced: string, elsewhere: bool, setting: string, url: string}
     */
    private static function fluentSmtp(): array
    {
        $option      = get_option('fluentmail-settings', []);
        $settings    = is_array($option) ? $option : [];
        $from        = strtolower(trim(EmailService::mailerFrom()));
        $connections = is_array($settings['connections'] ?? null) ? $settings['connections'] : [];
        $mappings    = is_array($settings['mappings'] ?? null) ? array_change_key_case($settings['mappings']) : [];

        $key = isset($mappings[$from])
            ? (string) $mappings[$from]
            : (string) ($settings['misc']['default_connection'] ?? '');

        $connection = is_array($connections[$key]['provider_settings'] ?? null) ? $connections[$key]['provider_settings'] : [];
        $forced     = !isset($mappings[$from]) && ($connection['force_from_email'] ?? '') === 'yes';
        $provider   = (string) ($connection['provider'] ?? 'default');

        return [
            'name'      => 'FluentSMTP',
            'forced'    => $forced ? strtolower(trim((string) ($connection['sender_email'] ?? ''))) : '',
            'elsewhere' => $provider !== '' && $provider !== 'default',
            'setting'   => 'Force Sender Email',
            'url'       => admin_url('options-general.php?page=fluent-mail#/connections'),
        ];
    }

    /**
     * Whether the mailbox's server is signed in to by the name its
     * certificate carries. One in another name works, since Works
     * checks it against the name confirmed, and stays worth a look.
     *
     * @param array<string, mixed> $road
     */
    private static function certificate(array $road): ?array
    {
        $mailbox = $road['mailbox'];

        if ($mailbox === null) {
            return null;
        }

        $server = (string) $mailbox->smtp_host;
        $name   = $mailbox->tlsName();

        if (strcasecmp($name, $server) === 0) {
            return self::row('certificate', self::PASS, 'The certificate of ' . $server . ' is in its own name, and Works checks it on every send.');
        }

        return self::row(
            'certificate',
            self::WARN,
            'The certificate of ' . $server . ' is in the name ' . $name . '. Works checks it against that name, as was confirmed when the mailbox was connected.',
            'Connect the mailbox again with ' . $name . ' as its server, the name its certificate carries.',
            null,
            ['label' => 'Connect it again', 'url' => MailSetup::url('addresses')]
        );
    }

    /** Whether a real cron calls the website, so queued emails leave on time (CRON.md). */
    private static function cron(): array
    {
        if (Scheduler::externalHitSeen()) {
            return self::row('cron', self::PASS, 'A real cron calls this website, so queued emails leave on time.');
        }

        return self::row(
            'cron',
            self::WARN,
            'No real cron has called this website yet, so queued emails leave with the next visit to the site.',
            'Have your web host\'s cron call the address under Settings, System, Background tasks.',
            null,
            ['label' => 'Background tasks', 'url' => Settings::sectionUrl('system', 'tssg-background-tasks')]
        );
    }

    // -- Shapes

    /**
     * @param  array{name: string, type: string, value: string, where: string}|null $paste
     * @param  array{label: string, url: string}|null                               $link
     * @param  list<string>                                                         $found
     * @return array<string, mixed>
     */
    private static function row(string $key, string $state, string $says, string $fix = '', ?array $paste = null, ?array $link = null, array $found = []): array
    {
        return self::rowOf($key, self::LABELS[$key], self::WHAT[$key], $state, $says, $fix, $paste, $link, $found);
    }

    /**
     * A row in the one shape every row has, for a row that brings its
     * own label and paragraph: the rows the paid edition adds.
     *
     * @param  array{name: string, type: string, value: string, where: string}|null $paste
     * @param  array{label: string, url: string}|null                               $link
     * @param  list<string>                                                         $found
     * @param  array{action: string, label: string, busy: string, hint: string}|null $press
     * @return array{key: string, label: string, state: string, verdict: string, what: string, says: string, found: list<string>, found_label: string, fix: string, paste: ?array, link: ?array, press: ?array}
     */
    public static function rowOf(
        string $key,
        string $label,
        string $what,
        string $state,
        string $says,
        string $fix = '',
        ?array $paste = null,
        ?array $link = null,
        array $found = [],
        ?array $press = null
    ): array {
        return [
            'key'         => $key,
            'label'       => $label,
            'state'       => $state,
            'verdict'     => self::VERDICTS[$state],
            'what'        => $what,
            'says'        => $says,
            'found'       => $found,
            'found_label' => self::FOUND_AS_NOW,
            'fix'         => $fix,
            'paste'       => $paste,
            'link'        => $link,
            'press'       => $press,
        ];
    }

    /**
     * A TXT record to set on $name, in $domain's DNS, with where it is
     * set: at the company that manages that DNS where Works knows it by
     * its name servers, else where DNS is usually managed.
     *
     * @return array{name: string, type: string, value: string, where: string}
     */
    public static function txt(string $domain, string $name, string $value): array
    {
        $host = self::dnsHost($domain);

        return [
            'name'  => $name,
            'type'  => 'TXT',
            'value' => $value,
            'where' => $host !== null
                ? 'A TXT record, set at ' . $host['name'] . ', where ' . $domain . '\'s DNS is managed.'
                : self::whereUnknown('TXT'),
        ];
    }

    /** Where a record is set, for a domain whose DNS host Works does not know. */
    private static function whereUnknown(string $type): string
    {
        return 'A ' . $type . ' record, set where your domain\'s DNS is managed: often your web host, or the company the domain was bought from.';
    }

    /** The DNS host's own page on setting a record, or null where Works does not know the host. */
    public static function dnsLink(string $domain): ?array
    {
        $host = self::dnsHost($domain);

        return $host !== null ? ['label' => 'How to add a DNS record at ' . $host['name'], 'url' => $host['url']] : null;
    }

    /** @return array{name: string, url: string}|null */
    private static function dnsHost(string $domain): ?array
    {
        if (!array_key_exists($domain, self::$dnsHosts)) {
            self::$dnsHosts[$domain] = DnsHosts::of($domain);
        }

        return self::$dnsHosts[$domain];
    }

    /** @return array{label: string, url: string} */
    private static function senderLink(): array
    {
        return ['label' => 'Change the From address', 'url' => Settings::sectionUrl('mail', 'tssg-mail-sender')];
    }
}
