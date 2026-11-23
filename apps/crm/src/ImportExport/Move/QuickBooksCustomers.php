<?php
// src/ImportExport/Move/QuickBooksCustomers.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\ImportExport\Move;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\ImportExport\ClientImportService;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\ClientActivityLog;
use TSSG\Works\Crm\Model\CommercialClient;
use TSSG\Works\Crm\Model\CompanyRelation;
use TSSG\Works\Crm\Repository\CompanyRelationRepository;
use TSSG\Works\Crm\Repository\ResidentialClientRepository;
use TSSG\Works\ImportExport\Move\AbstractMoveCard;
use TSSG\Works\ImportExport\Move\AddressLines;
use TSSG\Works\ImportExport\Move\Cells;
use TSSG\Works\ImportExport\Move\Fold;
use TSSG\Works\ImportExport\Move\ImportLinks;
use TSSG\Works\ImportExport\Move\Move;
use TSSG\Works\ImportExport\Move\Question;
use TSSG\Works\ImportExport\Readers\RowReader;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\ActivityLog;

/**
 * The Customers card of the move from QuickBooks (IMPORT_EXPORT.md,
 * The move): the customers export, or the CUST list of a Desktop
 * file, brought in as clients.
 *
 * A client it makes is made as the client import makes one, through
 * ClientImportService::createClient(): consent is never set and no
 * welcome goes out unless the result's own button is pressed. One
 * thing differs. The client import leaves a client with no email and
 * no phone a draft, for the person to finish, and the daily cleanup
 * deletes a draft nobody finished. A customer of the books is kept
 * on its name alone (AbstractClient::keepAsNamed()), since its
 * unpaid invoices come in under it, and the card names each one that
 * nothing can be sent to yet. One it matches is filled through
 * fillBlanks() with the row's email, phone, fax, notes and address
 * where it had none. What it is called is never the move's to write:
 * a company's trading name is its title, so a blank one filled from
 * the row would rename the client.
 *
 * A row is known by its name. After the record of the move, a client
 * Works already had is this row's when its name is exactly the row's;
 * a same-name client whose email and phone say otherwise is put to the
 * person. An email or a phone alone never makes a match: a client of
 * another name who has the row's is put to the person too, The same
 * person or Add as new, and nothing is linked or filled until they
 * answer. Two rows of one file are never one client: QuickBooks
 * customers share an email or a phone more often than a name (a
 * property manager's, a bookkeeper's, a parent's), so one that two
 * rows share identifies neither, and a client another row of the file
 * is, is left to that row.
 *
 * A customer is a company where the row gives it a Company, and
 * where it names a person who is not the name QuickBooks shows: the
 * shown name is then the company's, and the person its contact, so a
 * business nobody typed a Company for keeps the name it is known by.
 * A row whose person is the shown name is that person, and one whose
 * shown name is that person's with more in it, a household, a middle
 * name or a note set off after it, is a person under the name whole
 * (whose()). A name with nothing beside it, no Company and no
 * person, says nothing of which it is, and a client's type is not
 * changed afterwards, so the card asks once for the whole file:
 * People or Businesses (ALONE). It starts on People, what such a row
 * always came in as, and Check lists the rows the answer is for.
 *
 * A sub-customer, a name that holds a colon, comes in as a client of
 * its own, named with its parent ("Acme Corp: Warehouse 2"), since
 * Works has no sub-customers. It is matched by that whole name alone:
 * it usually carries its parent's email and phone. Check and the
 * result name every one, and where it and its parent are both
 * companies the card adds the relation Parent Company, as the client
 * page's own control does.
 */
final class QuickBooksCustomers extends AbstractMoveCard
{
    public const LIST = 'customers';

    private const PANEL = 'admin.modules.move.crm-move-customers-panel';

    /** What the row report says of a client that was kept with no way to reach it. */
    private const UNREACHABLE = 'No email or phone in the file: nothing can be sent to this client until one is added on its page';

    /** The fields the client import's own create and fill paths read, taken from the row as it stands. */
    private const PLAIN = ['email', 'fax', 'notes', 'street', 'street_2', 'city', 'state', 'zip', 'country'];

    /** What a client is called, in the client import's fields: made with a new client, never filled on one Works had. */
    private const NAMES = ['company_name', 'dba', 'first_name', 'last_name'];

    /**
     * Whose name QuickBooks shows a customer under, as whose() answers
     * it: the row's person's, that person's with more in it, or a
     * business's.
     */
    private const PERSON   = 'person';
    private const FULLER   = 'fuller';
    private const BUSINESS = 'business';

    /**
     * How a person's name is dressed: the titles and the generational
     * suffixes QuickBooks keeps in fields of their own beside First
     * and Last. They say nothing of whose name it is, so "Dr. Sam Lee
     * Jr." is Sam Lee's.
     */
    private const DRESS = ['mr', 'mrs', 'ms', 'miss', 'mx', 'dr', 'prof', 'rev', 'jr', 'sr', 'ii', 'iii', 'iv'];

    /**
     * The one question the card asks of a whole file: whether its
     * customers with a name and nothing else are people or
     * businesses. The answer rides the run's options, beside core's
     * own again, from the toggle the panel draws (data-move-key
     * "_run"); anything but Businesses is People.
     */
    public const ALONE          = 'alone';
    public const ALONE_PEOPLE   = 'people';
    public const ALONE_BUSINESS = 'businesses';

    public static function source(): string
    {
        return Move::QUICKBOOKS;
    }

    public static function listKey(): string
    {
        return self::LIST;
    }

    public static function label(): string
    {
        return 'Customers';
    }

    public static function order(): int
    {
        return 30;
    }

    public static function iifList(): string
    {
        return 'CUST';
    }

    public static function whatToExport(): string
    {
        return 'In QuickBooks Online: Sales, Customers, then the export icon above the list; or Settings, Export data, Lists. '
            . 'In QuickBooks Desktop: File, Utilities, Export, Lists to IIF Files, with Customer List ticked.';
    }

    public static function guide(): string
    {
        return 'reads the customers export, or the customer list of a Desktop IIF file, and makes each a client as the client import does: '
            . 'nobody is welcomed unless Send a welcome is pressed on the result, and consent is never read from a file. '
            . 'A customer comes in as a company where its row has a Company, and where it names a person (First and Last Name, a Full Name, a Desktop contact) who is not the name QuickBooks shows: the company keeps the shown name and the person is its contact, and Check names each one read this way before anything is written. '
            . 'Where the shown name is that person\'s it comes in as a person; where it is theirs with more in it, a couple under one family name, a middle name, or a note set off after it such as a house or a number, as a person under the name whole. A customer with a name and nothing else, no Company and no person\'s name, says nothing of which it is: where a file has such rows, Check asks once for the whole file, People or Businesses, starting on People, and lists the rows the answer is for; each comes in as a person or a company under its name as answered. Works has no control that changes a client\'s type afterwards. '
            . 'A customer with no email or phone is kept all the same, since its unpaid invoices come in under it; Check and the result name each one, a company that has only a contact\'s name among them, and nothing can be sent to it until one is added on its page. '
            . 'A client Works already has under the same name is matched and takes the email, phone and address it lacked; what a client is called is never changed. '
            . 'An email or a phone alone never makes a match: a same-name client with another email and phone is asked about, and so is a client of another name who has the row\'s email or phone, The same person or Add as new, and the row waits until it is answered. '
            . 'A sub-customer ("Acme Corp:Warehouse 2") comes in as a client of its own named "Acme Corp: Warehouse 2", since Works has no sub-customers and cannot merge two clients; Check names each before anything is written. '
            . 'The open balance column is not read: the Unpaid invoices section imports what is owed.';
    }

    public static function panel(): string
    {
        return self::PANEL;
    }

    public static function resultView(): string
    {
        return self::PANEL;
    }

    public static function checklist(): array
    {
        return [
            'customers' => ['label' => 'Customers imported', 'complete' => self::standing() !== '', 'order' => 40],
        ];
    }

    /**
     * What the card's own view is drawn with, after a check and after
     * a run: the sub-customers the pass met that are new to Works, by
     * the name each has here; the customers it takes for a business
     * on the word of a person's name in the row, each with that
     * person; the ones with a name and nothing else, with the answer
     * the pass read them by; the ones nothing can be sent to; and how
     * many clients a run made, for the welcome it offers.
     */
    public static function panelData(array $run): array
    {
        $subs = [];
        foreach ($run['notes'] as $note) {
            if (($note['kind'] ?? '') === 'sub') {
                $subs[] = (string) ($note['name'] ?? '');
            }
        }

        $businesses = [];
        foreach ($run['notes'] as $note) {
            if (($note['kind'] ?? '') === 'business') {
                $businesses[] = (string) ($note['name'] ?? '') . ', with ' . (string) ($note['person'] ?? '') . ' as its contact';
            }
        }

        $unreachable = [];
        foreach ($run['notes'] as $note) {
            if (($note['kind'] ?? '') === 'unreachable') {
                $unreachable[] = (string) ($note['name'] ?? '');
            }
        }

        $alone = [];
        foreach ($run['notes'] as $note) {
            if (($note['kind'] ?? '') === self::ALONE) {
                $alone[] = (string) ($note['name'] ?? '');
            }
        }

        $state = (array) ($run['state'] ?? []);

        return [
            'pass'             => (string) ($state['pass'] ?? self::PASS_CHECK),
            'token'            => (string) ($run['token'] ?? ''),
            'subs'             => $subs,
            'subsShown'        => array_slice($subs, 0, 5),
            'subsMore'         => array_slice($subs, 5),
            'businesses'       => $businesses,
            'businessesShown'  => array_slice($businesses, 0, 5),
            'businessesMore'   => array_slice($businesses, 5),
            'unreachable'      => $unreachable,
            'unreachableShown' => array_slice($unreachable, 0, 5),
            'unreachableMore'  => array_slice($unreachable, 5),
            'alone'            => $alone,
            'aloneShown'       => array_slice($alone, 0, 5),
            'aloneMore'        => array_slice($alone, 5),
            'aloneAs'          => (string) ($state['options'][self::ALONE] ?? '') === self::ALONE_BUSINESS ? self::ALONE_BUSINESS : self::ALONE_PEOPLE,
            'made'             => count((array) ($state['created_ids'] ?? [])),
            'welcomed'         => !empty($state['welcome_queued']),
        ];
    }

    public static function resultData(array $run): array
    {
        return self::panelData($run);
    }

    protected static function columns(): array
    {
        return [
            'name'              => 'Customer',
            'company'           => 'Company',
            'first_name'        => 'First Name',
            'last_name'         => 'Last Name',
            'full_name'         => 'Full Name',
            'email'             => 'Email',
            'phone'             => 'Phone',
            'mobile'            => 'Mobile',
            'fax'               => 'Fax',
            'street'            => 'Billing Street',
            'street_2'          => 'Billing Street 2',
            'city'              => 'Billing City',
            'state'             => 'Billing State',
            'zip'               => 'Billing ZIP',
            'country'           => 'Billing Country',
            'billing_address'   => 'Billing Address',
            'ship_street'       => 'Shipping Street',
            'ship_city'         => 'Shipping City',
            'ship_state'        => 'Shipping State',
            'ship_zip'          => 'Shipping ZIP',
            'ship_country'      => 'Shipping Country',
            'shipping_address'  => 'Shipping Address',
            'baddr1'            => 'Billing Line 1',
            'baddr2'            => 'Billing Line 2',
            'baddr3'            => 'Billing Line 3',
            'baddr4'            => 'Billing Line 4',
            'baddr5'            => 'Billing Line 5',
            'saddr1'            => 'Shipping Line 1',
            'saddr2'            => 'Shipping Line 2',
            'saddr3'            => 'Shipping Line 3',
            'saddr4'            => 'Shipping Line 4',
            'saddr5'            => 'Shipping Line 5',
            'notes'             => 'Notes',
            'taxable'           => 'Taxable',
            'tax_exempt_reason' => 'Tax Exempt Reason',
            'hidden'            => 'Inactive',
        ];
    }

    /** QuickBooks Online's column names, then the Desktop list file's. */
    protected static function synonyms(): array
    {
        return [
            'customer name'          => 'name',
            'display name'           => 'name',
            'customer full name'     => 'name',
            'name'                   => 'name',
            'company name'           => 'company',
            'companyname'            => 'company',
            'firstname'              => 'first_name',
            'given name'             => 'first_name',
            'lastname'               => 'last_name',
            'family name'            => 'last_name',
            'contact'                => 'full_name',
            'cont1'                  => 'full_name',
            'email address'          => 'email',
            'e mail'                 => 'email',
            'main email'             => 'email',
            'phone number'           => 'phone',
            'phone numbers'          => 'phone',
            'main phone'             => 'phone',
            'phone1'                 => 'phone',
            'mobile phone'           => 'mobile',
            'phone2'                 => 'mobile',
            'faxnum'                 => 'fax',
            'fax number'             => 'fax',
            'street address'         => 'street',
            'street'                 => 'street',
            'bill street'            => 'street',
            'billing address line 1' => 'street',
            'billing address line 2' => 'street_2',
            'city'                   => 'city',
            'bill city'              => 'city',
            'state'                  => 'state',
            'bill state'             => 'state',
            'billing state province' => 'state',
            'zip'                    => 'zip',
            'zip code'               => 'zip',
            'postal code'            => 'zip',
            'bill zip'               => 'zip',
            'billing zip code'       => 'zip',
            'billing postal code'    => 'zip',
            'country'                => 'country',
            'bill country'           => 'country',
            'bill to'                => 'billing_address',
            'bill address'           => 'billing_address',
            'ship street'            => 'ship_street',
            'shipping address line 1' => 'ship_street',
            'ship city'              => 'ship_city',
            'ship state'             => 'ship_state',
            'ship zip'               => 'ship_zip',
            'shipping zip code'      => 'ship_zip',
            'shipping postal code'   => 'ship_zip',
            'ship country'           => 'ship_country',
            'ship to'                => 'shipping_address',
            'ship address'           => 'shipping_address',
            'note'                   => 'notes',
            'notepad'                => 'notes',
            'taxable customer'       => 'taxable',
            'tax exempt reason'      => 'tax_exempt_reason',
            'exemption reason'       => 'tax_exempt_reason',
            'resalenum'              => 'tax_exempt_reason',
            'hidden'                 => 'hidden',
            'inactive'               => 'hidden',
        ];
    }

    protected static function expects(): array
    {
        return ['name'];
    }

    public function normalize(string $key, string $raw): array
    {
        if ($key === 'taxable' || $key === 'hidden') {
            $yes = Cells::yes($raw);

            return ['value' => $yes === null ? null : ($yes ? '1' : '0'), 'warning' => null];
        }

        return parent::normalize($key, $raw);
    }

    // -- The loop's questions

    protected function nameOf(array $fields): string
    {
        return (string) ($fields['name'] ?? '');
    }

    /**
     * What the file says as a whole, read before its first row: every
     * name it holds, and the emails and phones that more than one of
     * its rows carry, which therefore identify none of them.
     */
    protected function begin(RowReader $reader, array $mapping): array
    {
        $at     = array_flip(array_filter($mapping));
        $names  = [];
        $emails = [];
        $phones = [];

        for ($offset = 0; ; $offset += 500) {
            $rows = $reader->rows($offset, 500);

            foreach ($rows as $row) {
                $cells = (array) ($row['cells'] ?? []);
                $name  = trim((string) ($cells[$at['name'] ?? -1] ?? ''));
                if ($name === '') {
                    continue;
                }

                $names[Fold::key($name)] = true;

                $email = self::emailOf((string) ($cells[$at['email'] ?? -1] ?? ''));
                if ($email !== '') {
                    $emails[$email] = ($emails[$email] ?? 0) + 1;
                }

                $digits = self::digitsOf((string) ($cells[$at['phone'] ?? -1] ?? ''));
                if ($digits !== '') {
                    $phones[$digits] = ($phones[$digits] ?? 0) + 1;
                }
            }

            if (count($rows) < 500) {
                break;
            }
        }

        $shared = static fn(array $counts): array => array_fill_keys(
            array_map('strval', array_keys(array_filter($counts, static fn(int $n): bool => $n > 1))),
            true
        );

        return ['names' => $names, 'emails' => $shared($emails), 'phones' => $shared($phones)];
    }

    protected function existing(array $fields): AbstractModel|Question|null
    {
        $name = $this->nameOf($fields);
        $repo = new ResidentialClientRepository();

        // A sub-customer is known by its whole name and nothing else.
        if (self::isSub($name)) {
            foreach ($repo->findByExactName(self::worksName($name)) as $client) {
                if (!$this->taken($client) && !$this->isAnothers($client, $name)) {
                    return $client;
                }
            }

            return null;
        }

        $known  = $this->known();
        $email  = self::emailOf((string) ($fields['email'] ?? ''));
        $digits = self::digitsOf((string) ($fields['phone'] ?? ($fields['mobile'] ?? '')));

        // An email or a phone two rows of the file share is nobody's.
        $byEmail = $email !== '' && !isset($known['emails'][$email]) ? $email : '';
        $byPhone = $digits !== '' && !isset($known['phones'][$digits]) ? $digits : '';

        $match  = $byEmail !== '' || $byPhone !== '' ? $repo->findIdentityMatch($byEmail, $byPhone) : null;
        $sharer = $match !== null ? AbstractClient::resolveById((int) $match['id']) : null;

        if ($sharer !== null && ($this->taken($sharer) || $this->isAnothers($sharer, $name))) {
            $sharer = null;
        }

        // The row's name and its email or phone: plainly this row,
        // ahead of another client who has the name alone.
        if ($sharer !== null && self::goesBy($sharer, $fields)) {
            return $sharer;
        }

        foreach ($repo->findByExactName($name) as $client) {
            if ($this->taken($client) || $this->isAnothers($client, $name)) {
                continue;
            }

            if (self::contradicts($client, $email, $digits)) {
                return new Question(
                    'is in Works already with another email and phone.',
                    $client,
                    self::details($client, $fields)
                );
            }

            return $client;
        }

        // An email or a phone under another name is never a match by
        // itself: a household, an office and a bookkeeper each put one
        // number on several customers. It may also be a customer
        // renamed since the move brought it in. Only the person knows.
        if ($sharer !== null) {
            $held = self::heldUnder($sharer);
            $what = self::shared($sharer, $byEmail, $byPhone);
            $who  = trim((string) ($sharer->title ?? ''));

            return new Question(
                match (true) {
                    $held !== '' => 'has the ' . $what . ' of ' . ($who !== '' ? $who : 'a client') . ', who was imported as ' . $held . '.',
                    $who === ''  => 'has the ' . $what . ' of an unfinished record in Works that has no name yet.',
                    default      => 'has the ' . $what . ' of ' . $who . ', a client Works already has.',
                },
                $sharer,
                self::details($sharer, $fields)
            );
        }

        return null;
    }

    protected function create(array $fields, array &$warnings): ?AbstractModel
    {
        $name   = $this->nameOf($fields);
        $import = self::importFields($fields, $this->alonesAreBusinesses());
        $client = (new ClientImportService())->createClient(
            $import['type'],
            $import,
            ['status' => ($fields['hidden'] ?? '') === '1' ? 'inactive' : 'active'],
            $warnings
        );

        if ($client === null) {
            return null;
        }

        // The client import leaves a client nobody can reach a draft,
        // for the person to finish. This one is a customer with books
        // behind it, so it is kept, and its row says what it lacks. A
        // company that has a person and no more is no draft, and has
        // no email or phone all the same, so its row says so too.
        $draft = $client->isDraft();

        if ($draft ? $client->keepAsNamed() : !self::reachable($import)) {
            $warnings[] = self::UNREACHABLE;
            $this->note('unreachable', ['name' => self::worksName($name)]);
        }

        $reason = trim((string) ($fields['tax_exempt_reason'] ?? ''));
        if ($reason !== '' && !empty($client->tax_exempt)) {
            $client->tax_exempt_note = $reason;
            $client->save();
        }

        $parent = self::parentOf($name);

        ActivityLog::recordAdmin(
            $client,
            ClientActivityLog::ACTION_CREATED,
            $parent !== ''
                ? 'Imported from QuickBooks, where it was a sub-customer of ' . $parent . '.'
                : 'Imported from QuickBooks.'
        );

        return $client;
    }

    /**
     * A client Works already had takes the row's email, phone, fax,
     * notes and address where it has none. Its names are left out of
     * what fillBlanks() is handed: a blank trading name filled from the
     * row would become the company's title, and a blank last name a
     * person's, and the client would be somebody else on every page.
     * A record nobody has named yet is the one that takes the row's
     * name: an unfinished one the person said is this customer.
     */
    protected function fill(AbstractModel $record, array $fields, array &$warnings): bool
    {
        if (!$record instanceof AbstractClient) {
            return false;
        }

        $import = self::importFields($fields, $this->alonesAreBusinesses());

        $import = trim((string) ($record->title ?? '')) !== ''
            ? array_diff_key($import, array_flip(self::NAMES))
            : self::namedAs($record, $import, self::worksName($this->nameOf($fields)));

        return (new ClientImportService())->fillBlanks($record, $import, $warnings);
    }

    /**
     * The row's names for a record nobody has named, as that record's
     * own type can hold them, since the type is not the move's to
     * change. A person's record cannot take a company: it takes the
     * name the customer is known by, whole, as a person's whose name
     * stands alone does. A company's record that the row has no
     * company name for takes the same name as its own.
     *
     * @param  array<string, string> $import
     * @return array<string, string>
     */
    private static function namedAs(AbstractClient $record, array $import, string $name): array
    {
        $company = $record instanceof CommercialClient;

        if ($company && ($import['company_name'] ?? '') === '') {
            return ['company_name' => $name] + $import;
        }

        if (!$company && ($import['type'] ?? '') === 'commercial') {
            return ['first_name' => $name] + array_diff_key($import, array_flip(self::NAMES));
        }

        return $import;
    }

    /** A sub-customer's link keeps the name of the customer it was filed under. */
    protected function carried(array $fields): array
    {
        $parent = self::parentOf($this->nameOf($fields));

        return $parent !== '' ? ['parent' => $parent] : [];
    }

    /**
     * What the card's notices name, each by the name it has in Works:
     * the sub-customers a pass is bringing in; the customers it takes
     * for a business because the row names a person who is not the
     * shown name, since a client's type is not changed afterwards and
     * the person should see that reading before it is written; the
     * customers with a name and nothing else, which the file's one
     * question is for; and on a check the customers that will come in
     * with no way to reach them, which create() notes itself once it
     * has kept one.
     */
    protected function observe(array $fields, string $outcome, ?AbstractModel $record): void
    {
        if ($outcome !== self::BROUGHT) {
            return;
        }

        $name   = $this->nameOf($fields);
        $import = self::importFields($fields, $this->alonesAreBusinesses());

        if (self::isSub($name)) {
            $this->note('sub', ['name' => self::worksName($name)]);
        }

        if (self::alone($fields)) {
            $this->note(self::ALONE, ['name' => self::worksName($name)]);
        }

        if (trim((string) ($fields['company'] ?? '')) === '' && self::shownAs($fields) === self::BUSINESS) {
            $this->note('business', [
                'name'   => self::worksName($name),
                'person' => trim(($import['first_name'] ?? '') . ' ' . ($import['last_name'] ?? '')),
            ]);
        }

        if ($this->checking() && !self::reachable($import)) {
            $this->note('unreachable', ['name' => self::worksName($name)]);
        }
    }

    /**
     * Whether anything can be sent to the client a row makes: the row
     * has an email or a phone. A company's person, who becomes its
     * contact, keeps it from being a draft and is no way to reach it.
     */
    private static function reachable(array $import): bool
    {
        return ($import['email'] ?? '') !== '' || ($import['phone'] ?? '') !== '';
    }

    /** The file's answer for its customers with a name and nothing else: Businesses, or People. */
    private function alonesAreBusinesses(): bool
    {
        return $this->option(self::ALONE) === self::ALONE_BUSINESS;
    }

    /**
     * Whether a row has a name and nothing that says whose it is: no
     * Company, and no first, last or full name of a person. An email,
     * a phone or an address tells a business from a person no better.
     */
    private static function alone(array $fields): bool
    {
        foreach (['company', 'first_name', 'last_name', 'full_name'] as $key) {
            if (trim((string) ($fields[$key] ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Once the run has read its last row, a sub-customer that is a
     * company is given its parent, where the parent is one too. Done
     * here and not as each row is read, since a file may list a
     * sub-customer above the customer it is filed under.
     */
    protected function ran(array $state, array $counters): void
    {
        $relations = new CompanyRelationRepository();

        foreach (ImportLinks::ofRun($this->runToken(), self::LIST) as $link) {
            $parentName = (string) ($link->carried()['parent'] ?? '');
            if ($parentName === '' || $link->isLeft()) {
                continue;
            }

            $child  = $link->target();
            $parent = ImportLinks::find(self::source(), self::LIST, $parentName)?->target();

            if (!$child instanceof CommercialClient
                || !$parent instanceof CommercialClient
                || $relations->relationExists((int) $child->id, (int) $parent->id)
            ) {
                continue;
            }

            $relation                    = new CompanyRelation();
            $relation->client_id         = (int) $child->id;
            $relation->related_client_id = (int) $parent->id;
            $relation->relation_type     = 'parent';
            $relations->create($relation);
        }
    }

    /** Queues a welcome for each client the run made, when the result's button is pressed. */
    public function welcome(array $createdIds): int
    {
        return (new ClientImportService())->welcome($createdIds);
    }

    // -- Names

    /** A sub-customer: QuickBooks keeps the colon for filing one customer under another. */
    public static function isSub(string $name): bool
    {
        return str_contains($name, ':');
    }

    /** The name a QuickBooks customer has in Works: its own, a space after each colon of a sub-customer's. */
    public static function worksName(string $name): string
    {
        return implode(': ', array_filter(array_map('trim', explode(':', $name)), static fn(string $p): bool => $p !== ''));
    }

    /** The customer a sub-customer is filed under, by its own QuickBooks name; '' for a customer that is none. */
    private static function parentOf(string $name): string
    {
        $at = strrpos($name, ':');

        return $at === false ? '' : trim(substr($name, 0, $at));
    }

    // -- Matching

    /** The QuickBooks name the record of the move holds a client under, '' when the move never met it. */
    private static function heldUnder(AbstractClient $client): string
    {
        foreach (ImportLinks::forRecord($client) as $link) {
            if ((string) $link->list === self::LIST && !$link->isLeft() && !$link->isForgotten()) {
                return (string) $link->external_name;
            }
        }

        return '';
    }

    /**
     * Whether a client is another row's: the record holds it under a
     * QuickBooks name this file has, and that name is not this row's.
     */
    private function isAnothers(AbstractClient $client, string $name): bool
    {
        $held = self::heldUnder($client);

        return $held !== ''
            && !Fold::same($held, $name)
            && isset($this->known()['names'][Fold::key($held)]);
    }

    /**
     * Whether a client goes by the row's name: the name QuickBooks
     * shows, or the row's company, is the client's title, its company
     * or trading name, or its first and last name in either order,
     * once folded.
     */
    private static function goesBy(AbstractClient $client, array $fields): bool
    {
        $first = trim((string) ($client->first_name ?? ''));
        $last  = trim((string) ($client->last_name ?? ''));

        $theirs = array_filter(array_map([Fold::class, 'name'], [
            (string) ($client->title ?? ''),
            (string) ($client->company_name ?? ''),
            (string) ($client->dba ?? ''),
            $first . ' ' . $last,
            $last . ' ' . $first,
        ]));

        $ours = array_filter(array_map([Fold::class, 'name'], [
            self::worksName((string) ($fields['name'] ?? '')),
            (string) ($fields['company'] ?? ''),
        ]));

        return array_intersect($ours, $theirs) !== [];
    }

    /** Which of the two a client has that the row has too, as the question says it. */
    private static function shared(AbstractClient $client, string $email, string $digits): string
    {
        $sameEmail = $email !== '' && self::emailOf((string) ($client->email ?? '')) === $email;
        $samePhone = $digits !== '' && self::digitsOf((string) ($client->phone ?? '')) === $digits;

        return match (true) {
            $sameEmail && $samePhone => 'email and phone number',
            $sameEmail               => 'email',
            $samePhone               => 'phone number',
            default                  => 'email or phone number',
        };
    }

    /**
     * Whether a same-name client's email and phone say it is somebody
     * else: at least one of the two is on both sides, and none that
     * is on both sides agrees.
     */
    private static function contradicts(AbstractClient $client, string $email, string $digits): bool
    {
        $theirEmail  = self::emailOf((string) ($client->recipientEmail() ?? $client->email ?? ''));
        $theirDigits = self::digitsOf((string) ($client->phone ?? ''));

        $pairs = array_filter([
            $email !== '' && $theirEmail !== '' ? [$email, $theirEmail] : null,
            $digits !== '' && $theirDigits !== '' ? [$digits, $theirDigits] : null,
        ]);

        foreach ($pairs as [$ours, $theirs]) {
            if ($ours === $theirs) {
                return false;
            }
        }

        return $pairs !== [];
    }

    /** @return array<string, string> what the person compares before answering */
    private static function details(AbstractClient $client, array $fields): array
    {
        $said = static fn(array $parts): string => implode(', ', array_filter(array_map('trim', $parts))) ?: 'No email or phone';

        return [
            'In Works'    => $said([(string) $client->title, (string) ($client->recipientEmail() ?? $client->email ?? ''), (string) ($client->phone ?? '')]),
            'In the file' => $said([(string) ($fields['name'] ?? ''), (string) ($fields['email'] ?? ''), (string) ($fields['phone'] ?? ($fields['mobile'] ?? ''))]),
        ];
    }

    private static function emailOf(string $raw): string
    {
        // QuickBooks lets a customer hold several, comma-separated; the first is the one invoices go to.
        return strtolower(trim((string) (preg_split('/[,;\s]+/', trim($raw))[0] ?? '')));
    }

    private static function digitsOf(string $raw): string
    {
        $digits = (string) preg_replace('/\D+/', '', $raw);

        if (strlen($digits) === 11 && str_starts_with($digits, '1')) {
            $digits = substr($digits, 1);
        }

        return strlen($digits) >= 10 ? $digits : '';
    }

    // -- The row as the client import reads one

    /**
     * A row's fields as the client import's canonical ones, with the
     * type worked out. A row that names a company is one, and its
     * trading name is the name QuickBooks shows where that differs
     * from the company's, so the client reads here as it read there.
     * A row with no company that names a person who is not the shown
     * name is a company too, under the shown name, with that person
     * as its contact: the name a customer is known by is never
     * dropped for the name of whoever answers its phone. A row with a
     * name and nothing else is a company under it where the file was
     * answered Businesses ($aloneAsBusiness). Any other row is a
     * person: under the first and last name the row gives where the
     * shown name is theirs, else under the shown name whole, as the
     * client import reads a Name column. A sub-customer's name is its
     * whole name.
     *
     * @return array<string, string>
     */
    private static function importFields(array $fields, bool $aloneAsBusiness = false): array
    {
        $shown   = (string) ($fields['name'] ?? '');
        $name    = self::worksName($shown);
        $company = trim((string) ($fields['company'] ?? ''));
        $first   = trim((string) ($fields['first_name'] ?? ''));
        $last    = trim((string) ($fields['last_name'] ?? ''));
        $full    = trim((string) ($fields['full_name'] ?? ''));
        $sub     = self::isSub($shown);
        $whose   = self::shownAs($fields);

        if ($first === '' && $last === '' && $full !== '') {
            [$first, $last] = self::splitName($full);
        }

        $out = [];

        if ($company !== '') {
            $out['type']         = 'commercial';
            $out['company_name'] = $sub ? $name : $company;
            $out['first_name']   = $first;
            $out['last_name']    = $last;

            if (!$sub && !Fold::same($company, $name)) {
                $out['dba'] = $name;
            }
        } elseif ($whose === self::BUSINESS || ($whose === '' && $aloneAsBusiness)) {
            $out['type']         = 'commercial';
            $out['company_name'] = $name;
            $out['first_name']   = $first;
            $out['last_name']    = $last;
        } else {
            $out['type'] = 'residential';

            // With no name of a person in the row, the customer's name
            // stands whole, as the client import reads a Name column;
            // so does a sub-customer's, and a fuller name than the
            // row's first and last can hold.
            if ($sub || $whose !== self::PERSON) {
                $out['first_name'] = $name;
            } else {
                $out['first_name'] = $first;
                $out['last_name']  = $last;
            }
        }

        foreach (self::PLAIN as $key) {
            $out[$key] = trim((string) ($fields[$key] ?? ''));
        }

        $out['email'] = self::emailOf($out['email']);
        $out['phone'] = trim((string) ($fields['phone'] ?? ($fields['mobile'] ?? '')));

        $out = self::withAddress($out, $fields, $name, $company);

        // An address keeps its country as a code; one this cannot
        // read is left off, and the address takes the site's own.
        $out['country'] = AddressLines::countryCode((string) ($out['country'] ?? ''));

        if (($fields['taxable'] ?? '') === '0') {
            $out['tax_exempt'] = '1';
        }

        return array_filter($out, static fn(string $v): bool => $v !== '');
    }

    /**
     * The address a client is given: the billing one, from its own
     * columns, its one cell or its lines; the shipping one where the
     * row has no billing address at all.
     */
    private static function withAddress(array $out, array $fields, string $name, string $company): array
    {
        if ($out['street'] !== '' || $out['city'] !== '') {
            return $out;
        }

        $names = [$name, $company, (string) ($fields['name'] ?? ''), (string) ($fields['full_name'] ?? '')];

        $billing = AddressLines::parse(
            array_merge(
                [(string) ($fields['billing_address'] ?? '')],
                array_map(static fn(int $n): string => (string) ($fields['baddr' . $n] ?? ''), [1, 2, 3, 4, 5])
            ),
            $names
        );

        if ($billing === []) {
            $billing = array_filter([
                'street'  => trim((string) ($fields['ship_street'] ?? '')),
                'city'    => trim((string) ($fields['ship_city'] ?? '')),
                'state'   => trim((string) ($fields['ship_state'] ?? '')),
                'zip'     => trim((string) ($fields['ship_zip'] ?? '')),
                'country' => trim((string) ($fields['ship_country'] ?? '')),
            ]);
        }

        if ($billing === []) {
            $billing = AddressLines::parse(
                array_merge(
                    [(string) ($fields['shipping_address'] ?? '')],
                    array_map(static fn(int $n): string => (string) ($fields['saddr' . $n] ?? ''), [1, 2, 3, 4, 5])
                ),
                $names
            );
        }

        return array_merge($out, $billing);
    }

    /** @return array{0: string, 1: string} first and last, the last word the last name */
    private static function splitName(string $full): array
    {
        $full = trim((string) preg_replace('/\s+/', ' ', $full));
        $at   = strrpos($full, ' ');

        return $at === false ? [$full, ''] : [substr($full, 0, $at), substr($full, $at + 1)];
    }

    // -- Whose name QuickBooks shows

    /** whose() for a row: '' where it names no person, so nothing says whose its name is. */
    private static function shownAs(array $fields): string
    {
        $first = trim((string) ($fields['first_name'] ?? ''));
        $last  = trim((string) ($fields['last_name'] ?? ''));
        $full  = trim((string) ($fields['full_name'] ?? ''));

        return $first . $last . $full === ''
            ? ''
            : self::whose((string) ($fields['name'] ?? ''), $first, $last, $full);
    }

    /**
     * Whose name QuickBooks shows a customer under, for a row that
     * names a person: that person's, theirs with more in it, or a
     * business's.
     *
     * The person's, when the shown name is the row's first and last
     * name or its full name, in any order ("Lee, Sam"), and when every
     * word of it is a word of theirs: with or without the middle name
     * the full name carries, a title, a suffix or an initial, and a
     * shorter form of it. Theirs with more in it: a household's, a
     * middle name the row's own columns lack (fuller()), or a note
     * set off after it (noted()). Anything else is a business: a name
     * that holds none of the person's ("Heron Dental"), part of it
     * ("Lee Dental") or the whole of it running on into a trade ("Sam
     * Lee Plumbing").
     *
     * A name is compared by its words and where they stand. Nothing
     * is read from what a word means beyond the "and" that joins two
     * people and how a name is dressed (DRESS): no list of trades or
     * of company endings decides. A sub-customer is read by each name
     * its colons part, so "Dana Reyes:Kitchen" is Dana Reyes's job.
     */
    private static function whose(string $shown, string $first, string $last, string $full): string
    {
        $firsts = self::bare(self::words($first));
        $lasts  = self::bare(self::words($last));
        $fulls  = self::bare(self::words($full));

        // A full name alone is read as splitName() reads it: its last word the family name.
        if ($firsts === [] && $lasts === [] && count($fulls) > 1) {
            $firsts = array_slice($fulls, 0, -1);
            $lasts  = array_slice($fulls, -1);
        }

        $person = array_unique(array_merge($firsts, $lasts, $fulls));
        $named  = array_filter([self::sorted(self::words($first . ' ' . $last)), self::sorted(self::words($full))]);
        $answer = self::BUSINESS;

        foreach (explode(':', $shown) as $part) {
            $words = self::words($part);
            $bare  = self::bare($words);

            if ($words === []) {
                continue;
            }

            if (in_array(self::sorted($words), $named, true) || ($bare !== [] && array_diff($bare, $person) === [])) {
                return self::PERSON;
            }

            if (self::fuller($words, $bare, $firsts, $lasts) || self::noted($part, $firsts, $lasts, $person)) {
                $answer = self::FULLER;
            }
        }

        return $answer;
    }

    /**
     * Whether a name is the row's person's with more in it, by where
     * the first and the family name stand in it: the first name, more,
     * then the family name ("John Quincy Adams", "John & Mary Smith");
     * the family name, the first name, then more ("Adams, John
     * Quincy", "Smith, John and Mary"); or the family name at either
     * end of a name that joins the first name to another with "and"
     * ("Mary & John Smith"). A name that only begins with the
     * person's ("Sam Lee Plumbing") or only ends with it ("Law Office
     * of Sam Lee") is none of these.
     *
     * @param list<string> $words  the name's words
     * @param list<string> $bare   the same, undressed
     * @param list<string> $firsts the person's first name
     * @param list<string> $lasts  the person's family name
     */
    private static function fuller(array $words, array $bare, array $firsts, array $lasts): bool
    {
        $f = count($firsts);
        $l = count($lasts);

        if ($f === 0 || $l === 0 || array_diff($firsts, $bare) !== []) {
            return false;
        }

        $ends   = array_slice($bare, -$l) === $lasts;
        $starts = array_slice($bare, 0, $l) === $lasts;

        return ($ends && array_slice($bare, 0, $f) === $firsts)
            || ($starts && array_slice($bare, $l, $f) === $firsts)
            || (($ends || $starts) && in_array('and', $words, true));
    }

    /**
     * Whether a name is the row's person's with a note set off after
     * it by a dash, a bracket, a slash, a number sign or a number:
     * "John Smith - 12 Oak St", "John Smith (2)", "John Smith 2".
     * QuickBooks wants each customer's name to be the only one of its
     * kind, so a person it holds twice, once for each house, carries
     * such a note. A name that runs on in words ("Sam Lee Plumbing")
     * carries none, and a dash inside a family name ("Lee-Smith")
     * sets nothing off.
     *
     * @param list<string> $firsts the person's first name
     * @param list<string> $lasts  the person's family name
     * @param list<string> $person every word of the person's name
     */
    private static function noted(string $part, array $firsts, array $lasts, array $person): bool
    {
        $cut  = preg_split('/\s+[-\x{2013}\x{2014}]|\s*[(\/#]|\s+(?=\p{N})/u', trim($part), 2) ?: [];
        $head = self::bare(self::words((string) ($cut[0] ?? '')));

        return count($cut) === 2
            && $head !== []
            && array_diff($head, $person) === []
            && array_diff(array_merge($firsts, $lasts), $head) === [];
    }

    /**
     * A name as the words it is made of, for whose(): in lower case,
     * its punctuation gone, "&" and "+" read as "and". An apostrophe
     * parts nothing, so "O'Brien" is one word and "Smith's" is not
     * Smith.
     *
     * @return list<string>
     */
    private static function words(string $name): array
    {
        $name = str_replace(["'", "\u{2019}", "\u{2018}", '`'], '', $name);
        $name = Fold::name(str_replace(['&', '+'], ' and ', $name));
        $name = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name));

        return $name === '' ? [] : explode(' ', $name);
    }

    /**
     * The words that are the name itself: not how it is dressed
     * (DRESS), and not a lone letter, which is an initial.
     *
     * @param  list<string> $words
     * @return list<string>
     */
    private static function bare(array $words): array
    {
        return array_values(array_filter(
            $words,
            static fn(string $word): bool => !in_array($word, self::DRESS, true) && preg_match('/^\p{L}$/u', $word) !== 1
        ));
    }

    /**
     * A name's words in one order, so two names of the same words are
     * the same whichever way round they were written.
     *
     * @param  list<string> $words
     * @return list<string>
     */
    private static function sorted(array $words): array
    {
        sort($words);

        return $words;
    }
}
