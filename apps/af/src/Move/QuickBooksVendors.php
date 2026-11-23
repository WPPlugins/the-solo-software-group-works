<?php
// src/Move/QuickBooksVendors.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Move;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Af\Model\VendorActivityLog;
use TSSG\Works\Af\Model\VendorAlias;
use TSSG\Works\Af\Repository\VendorAliasRepository;
use TSSG\Works\Af\Repository\VendorRepository;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\Af\Vendors\VendorService;
use TSSG\Works\ImportExport\Move\AbstractMoveCard;
use TSSG\Works\ImportExport\Move\AddressLines;
use TSSG\Works\ImportExport\Move\Cells;
use TSSG\Works\ImportExport\Move\Fold;
use TSSG\Works\ImportExport\Move\Move;
use TSSG\Works\ImportExport\Move\Question;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\Log;

/**
 * The Vendors card of the move from QuickBooks (modules/setup.md 5):
 * the vendors export, or the VEND list of a Desktop file, a row a
 * vendor.
 *
 * A vendor is made as the quick add makes one
 * (VendorService::create(), source import) and then given what the
 * export carries: the contact, the address, the terms, the account
 * number and the 1099 switch. A tax ID is never read from a file: it
 * is typed on the vendor's page, where it is stored encrypted. One
 * that is inactive in QuickBooks comes in archived, unless the file
 * shows a balance open with it: a bill comes in only for a live
 * vendor, so that one stays live.
 *
 * A row is a vendor Works already has when a vendor that is no team
 * member carries exactly its name, or an Also known as says exactly
 * that name; that vendor is linked and its blanks are filled, and
 * nothing typed in Works is replaced. The export's open balance is
 * not brought in, since the bills carry it: it rides on the link, and
 * the Unpaid bills card names a vendor who had one and has no bill in
 * the aging detail.
 */
final class QuickBooksVendors extends AbstractMoveCard
{
    public const LIST = 'vendors';

    /** What a vendor may hold of each field the card fills, by its column's length. */
    private const LENGTHS = [
        'contact_name'   => 150,
        'email'          => 255,
        'phone'          => 50,
        'website'        => 255,
        'street'         => 255,
        'street_2'       => 255,
        'city'           => 100,
        'state'          => 100,
        'zip'            => 20,
        'country'        => 100,
        'account_number' => 100,
    ];

    /** @var ?array<string, int> folded name => vendor id, read once a pass */
    private ?array $byName = null;

    /** @var ?array<string, int> folded Also known as => vendor id, the ones that match exactly */
    private ?array $byAlias = null;

    // -- The card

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
        return 'Vendors';
    }

    public static function order(): int
    {
        return 20;
    }

    public static function iifList(): string
    {
        return 'VEND';
    }

    public static function whatToExport(): string
    {
        return 'In QuickBooks Online: Expenses, Vendors, then the export icon above the list. '
            . 'In QuickBooks Desktop: File, Utilities, Export, Lists to IIF Files, with Vendor List ticked.';
    }

    public static function guide(): string
    {
        return 'reads the vendors export, or the vendor list of a Desktop IIF file, a row a vendor: the name, the contact, the address, the terms, the account number and the 1099 switch. '
            . 'A tax ID is never read from a file; it is typed on the vendor\'s page. A vendor that is inactive in QuickBooks comes in archived, unless the file shows a balance still open with it: that one stays live, so its bills can come in. '
            . 'A vendor Works already has, by exactly its name or by an Also known as that says exactly that name, is matched and only its blanks are filled. '
            . 'The open balance in the file is not imported, since the Unpaid bills section imports each bill; that section names a vendor who had a balance and has no bill in its file.';
    }

    public static function blocked(): ?string
    {
        return BooksSetup::isLive() ? null : 'Set up Books first.';
    }

    public static function unblock(): array
    {
        return ['label' => 'Set up Books', 'url' => BooksSetup::wizardUrl()];
    }

    public static function checklist(): array
    {
        return [
            'vendors' => ['label' => 'Vendors imported', 'complete' => self::standing() !== '', 'order' => 30],
        ];
    }

    // -- Columns

    protected static function columns(): array
    {
        return [
            'name'           => 'Vendor',
            'company'        => 'Company',
            'contact_name'   => 'Full Name',
            'first_name'     => 'First Name',
            'last_name'      => 'Last Name',
            'email'          => 'Email',
            'phone'          => 'Phone',
            'website'        => 'Website',
            'street'         => 'Street Address',
            'street_2'       => 'Street Address 2',
            'city'           => 'City',
            'state'          => 'State',
            'zip'            => 'ZIP',
            'country'        => 'Country',
            'address'        => 'Billing Address',
            'addr1'          => 'Address Line 1',
            'addr2'          => 'Address Line 2',
            'addr3'          => 'Address Line 3',
            'addr4'          => 'Address Line 4',
            'addr5'          => 'Address Line 5',
            'terms'          => 'Terms',
            'account_number' => 'Account No.',
            'is_1099'        => 'Track payments for 1099',
            'open_balance'   => 'Open Balance',
            'notes'          => 'Notes',
            'hidden'         => 'Inactive',
        ];
    }

    /** QuickBooks Online's column names, then the Desktop list file's. */
    protected static function synonyms(): array
    {
        return [
            'name'                    => 'name',
            'vendor name'             => 'name',
            'display name'            => 'name',
            'vendor full name'        => 'name',
            'company name'            => 'company',
            'companyname'             => 'company',
            'contact'                 => 'contact_name',
            'cont1'                   => 'contact_name',
            'firstname'               => 'first_name',
            'lastname'                => 'last_name',
            'email address'           => 'email',
            'main email'              => 'email',
            'phone number'            => 'phone',
            'phone numbers'           => 'phone',
            'main phone'              => 'phone',
            'phone1'                  => 'phone',
            'web site'                => 'website',
            'street'                  => 'street',
            'billing street'          => 'street',
            'bill street'             => 'street',
            'billing address line 1'  => 'street',
            'billing address line 2'  => 'street_2',
            'billing city'            => 'city',
            'bill city'               => 'city',
            'billing state'           => 'state',
            'bill state'              => 'state',
            'zip code'                => 'zip',
            'postal code'             => 'zip',
            'billing zip'             => 'zip',
            'billing zip code'        => 'zip',
            'bill zip'                => 'zip',
            'billing country'         => 'country',
            'bill country'            => 'country',
            'address'                 => 'address',
            'bill from'               => 'address',
            'account no'              => 'account_number',
            'account number'          => 'account_number',
            // "Account #", which folds to the one word.
            'account'                 => 'account_number',
            'acct no'                 => 'account_number',
            '1099'                    => 'is_1099',
            '1099 tracking'           => 'is_1099',
            'track 1099'              => 'is_1099',
            'eligible for 1099'       => 'is_1099',
            'vendor eligible for 1099' => 'is_1099',
            'balance'                 => 'open_balance',
            'balance total'           => 'open_balance',
            'note'                    => 'notes',
            'notepad'                 => 'notes',
            'hidden'                  => 'hidden',
        ];
    }

    protected static function expects(): array
    {
        return ['name'];
    }

    public function normalize(string $key, string $raw): array
    {
        if ($key === 'is_1099' || $key === 'hidden') {
            return ['value' => Cells::yes($raw) === true ? '1' : '', 'warning' => null];
        }

        if ($key === 'open_balance') {
            return ['value' => trim($raw) === '' ? '' : (Cells::amount($raw) ?? ''), 'warning' => null];
        }

        return parent::normalize($key, $raw);
    }

    // -- A row

    protected function nameOf(array $fields): string
    {
        return trim((string) ($fields['name'] ?? ''));
    }

    /** A vendor of exactly the row's name, then one an Also known as names exactly. */
    protected function existing(array $fields): AbstractModel|Question|null
    {
        $name = $this->nameOf($fields);
        $id   = $this->byName()[Fold::key($name)] ?? 0;

        if ($id > 0) {
            $vendor = Vendor::find($id);
            if ($vendor instanceof Vendor && !$vendor->isDeleted()) {
                return $vendor;
            }
        }

        $id     = $this->byAlias()[Fold::key($name)] ?? 0;
        $vendor = $id > 0 ? Vendor::find($id) : null;

        return $vendor instanceof Vendor && !$vendor->isDraft() && !$vendor->isDeleted() && !$vendor->isStaff() ? $vendor : null;
    }

    protected function create(array $fields, array &$warnings): ?AbstractModel
    {
        $actor   = (int) get_current_user_id();
        $service = new VendorService();

        try {
            $vendor = $service->create(mb_substr($this->nameOf($fields), 0, 255), null, self::termsOf($fields) ?? 30, $actor, 'import');
        } catch (LedgerException $e) {
            $warnings[] = $e->getMessage();
            Log::debug('[af] move: a vendor could not be made');

            return null;
        }

        $this->give($vendor, $fields, $warnings);

        if (($fields['is_1099'] ?? '') === '1') {
            $vendor->is_1099 = 1;
        }
        $vendor->save();

        // Inactive in QuickBooks: the vendor is kept, out of the
        // pickers. One with a balance stays live, since a bill can
        // only be brought in for a live vendor.
        if (($fields['hidden'] ?? '') === '1') {
            if ($this->carried($fields) !== []) {
                $warnings[] = 'Inactive in QuickBooks with a balance open, so it is live in Works';
            } else {
                try {
                    $service->archive($vendor, $actor);
                    $warnings[] = 'Inactive in QuickBooks, so it is archived in Works';
                } catch (LedgerException $e) {
                    $warnings[] = $e->getMessage();
                }
            }
        }

        return Vendor::find((int) $vendor->id) ?? $vendor;
    }

    /** A vendor Works already had takes what it lacks and keeps what it has. */
    protected function fill(AbstractModel $record, array $fields, array &$warnings): bool
    {
        if (!$record instanceof Vendor || !$this->give($record, $fields, $warnings)) {
            return false;
        }

        $record->save();
        VendorActivityLog::recordFor($record, VendorActivityLog::ACTION_VENDOR_EDITED, 'Filled what was blank from QuickBooks', ['source' => 'import'], (int) get_current_user_id());

        return true;
    }

    /** The open balance, for the Unpaid bills card to set beside its file. */
    protected function carried(array $fields): array
    {
        $open = (string) ($fields['open_balance'] ?? '');

        return $open !== '' && abs((float) $open) > 0.004 ? ['open_balance' => $open] : [];
    }

    // -- What a vendor is given

    /**
     * Each field the row carries, put where the vendor has none. The
     * terms and the 1099 switch are never blank on a vendor, so a
     * vendor Works had keeps its own.
     *
     * @return bool whether anything was set
     */
    private function give(Vendor $vendor, array $fields, array &$warnings): bool
    {
        $set = false;

        foreach ($this->valuesOf($fields, $warnings) as $key => $value) {
            if ($value === '' || trim((string) ($vendor->{$key} ?? '')) !== '') {
                continue;
            }
            $vendor->{$key} = $value;
            $set            = true;
        }

        return $set;
    }

    /**
     * The row as a vendor's fields: the contact from its own column
     * or its first and last name, the address from its columns, its
     * one cell or a list file's lines, the country as its code.
     *
     * @return array<string, string>
     */
    private function valuesOf(array $fields, array &$warnings): array
    {
        $name    = $this->nameOf($fields);
        $text    = static fn(string $key): string => trim((string) ($fields[$key] ?? ''));
        $contact = $text('contact_name') !== '' ? $text('contact_name') : trim($text('first_name') . ' ' . $text('last_name'));

        $email = $text('email');
        if ($email !== '' && !is_email($email)) {
            $warnings[] = 'The email "' . $email . '" is not an address, so it is not kept';
            $email      = '';
        }

        $address = array_filter([
            'street'   => $text('street'),
            'street_2' => $text('street_2'),
            'city'     => $text('city'),
            'state'    => $text('state'),
            'zip'      => $text('zip'),
            'country'  => $text('country'),
        ], static fn(string $value): bool => $value !== '');

        if (array_diff_key($address, ['country' => true]) === []) {
            $address = AddressLines::parse(
                array_merge([$text('address')], array_map($text, ['addr1', 'addr2', 'addr3', 'addr4', 'addr5'])),
                [$name, $text('company'), $contact]
            ) + $address;
        }

        // A country is kept as its code; an address whose country
        // cannot be read takes the site's own.
        $country = AddressLines::countryCode((string) ($address['country'] ?? ''));
        if ($country === '' && array_diff_key($address, ['country' => true]) !== []) {
            $country = strtoupper(Settings::string('default_country', 'US'));
        }
        $address['country'] = $country;

        $values = [
            'contact_name'   => Fold::same($contact, $name) ? '' : $contact,
            'email'          => $email,
            'phone'          => $text('phone'),
            'website'        => $text('website') !== '' ? esc_url_raw($text('website')) : '',
            'account_number' => $text('account_number'),
        ] + $address;

        foreach (self::LENGTHS as $key => $length) {
            if (isset($values[$key])) {
                $values[$key] = mb_substr((string) $values[$key], 0, $length);
            }
        }

        return $values + ['notes' => $text('notes')];
    }

    /**
     * The days a vendor gives to pay, from QuickBooks' terms: "Net
     * 30" is 30, "1% 10 Net 30" is 30, "Due on receipt" is 0. Null
     * for a row with no terms or with ones that name no day count.
     */
    private static function termsOf(array $fields): ?int
    {
        $terms = strtolower(trim((string) ($fields['terms'] ?? '')));
        if ($terms === '') {
            return null;
        }

        if (str_contains($terms, 'receipt')) {
            return 0;
        }

        if (preg_match('/net\s*(\d{1,3})/', $terms, $m) === 1 || preg_match('/^(\d{1,3})(\s*days?)?$/', $terms, $m) === 1) {
            return min(365, (int) $m[1]);
        }

        return null;
    }

    /** @return array<string, int> folded pattern => vendor id, for every Also known as that matches exactly */
    private function byAlias(): array
    {
        if ($this->byAlias === null) {
            $this->byAlias = [];
            foreach ((new VendorAliasRepository())->findAllAliases() as $alias) {
                if ((string) $alias->match_kind === VendorAlias::MATCH_EXACT) {
                    $this->byAlias[Fold::key((string) $alias->pattern)] ??= (int) $alias->vendor_id;
                }
            }
        }

        return $this->byAlias;
    }

    /** @return array<string, int> folded name => vendor id, a live vendor ahead of an archived one of the same name */
    private function byName(): array
    {
        if ($this->byName === null) {
            $this->byName = [];
            foreach ((new VendorRepository())->names() as $id => $name) {
                $this->byName[Fold::key($name)] ??= $id;
            }
        }

        return $this->byName;
    }
}
