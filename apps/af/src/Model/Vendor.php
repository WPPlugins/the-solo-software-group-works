<?php
// src/Model/Vendor.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Model;

defined('ABSPATH') || exit;

use TSSG\Works\Traits\NotesChanges;
use TSSG\Works\Af\Repository\BillRepository;
use TSSG\Works\Af\Repository\VendorRepository;
use TSSG\Works\Af\Vendors\VendorBalance;
use TSSG\Works\Af\Vendors\VendorService;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Utils\Crypt;
use TSSG\Works\Utils\ValidationError;

/**
 * Someone the business pays (modules/vendors.md 3): a name, a way to
 * reach them, the terms they give, the category their bills usually
 * land in, the 1099 flag and an encrypted tax id. A vendor is a Books
 * record with its own six address columns, never a CRM client. The
 * row Add New creates is a draft that its name promotes
 * (meetsMinimumCriteria()); until then it is on no list and in no
 * picker, and core's daily cleanup purges one left unnamed. A staff
 * member who fronts money is a vendor with user_id set, created by
 * VendorService::staffVendorFor() and hidden from every picker but
 * the payment modal's.
 *
 * Archive over trash: a vendor any bill, payment, credit, expense or
 * journal line names is archived, never trashed, and deleteRefusal()
 * says so with the counts, so the cascade keys on bills, payments and
 * credits never fire against history. The vendor page autosaves the
 * fields editableFields() names through core's ModelSaveHandler; the
 * tax id is never among them, so the generic autosave can never store
 * it plain, and VendorService::saveTaxId() alone writes it, encrypted.
 *
 * The balance and the last bill date the list and the page show are
 * figures, not columns: a row reads its own, or the one the list
 * seeded for the page (seedBalances(), seedLastBills()), so a page of
 * rows costs three grouped reads and not three per vendor.
 */
class Vendor extends AbstractModel
{
    use NotesChanges;

    public const TAX_ID_EIN = 'ein';
    public const TAX_ID_SSN = 'ssn';

    public const TAX_ID_KINDS = [
        self::TAX_ID_EIN => 'EIN',
        self::TAX_ID_SSN => 'SSN',
    ];

    /** The fields whose change the activity log names (modules/vendors.md 8). */
    private const LOGGED_FIELDS = ['name', 'terms_days', 'default_account_id', 'is_1099'];
    /** The logged fields as the vendor page names them (NAVIGATION.md 5). */
    public const CHANGE_LABELS = [
        'name'               => 'Name',
        'terms_days'         => 'Terms (days)',
        'default_account_id' => 'Default category',
        'is_1099'            => '1099 contractor',
    ];

    /** @var array<int, VendorBalance> the page's balances, by vendor id */
    private static array $seededBalances = [];

    /** @var array<int, ?string> the page's last bill dates, by vendor id; null for a vendor with no bill */
    private static array $seededLastBills = [];

    // -- Field declarations

    protected function fieldTypes(): array
    {
        return [
            'name'               => 'text',
            'contact_name'       => 'text',
            'email'              => 'email',
            'phone'              => 'text',
            'street'             => 'text',
            'street_2'           => 'text',
            'city'               => 'text',
            'state'              => 'text',
            'zip'                => 'text',
            'country'            => 'text',
            'default_account_id' => 'fk',
            'is_1099'            => 'bool',
            'tax_id_kind'        => 'plaintext',
            'tax_id_last4'       => 'plaintext',
            'account_number'     => 'text',
            'notes'              => 'plaintext',
            'user_id'            => 'fk',
        ];
    }

    protected function fieldConstraints(): array
    {
        return [
            'name'           => ['required' => true, 'max_length' => 255],
            'contact_name'   => ['max_length' => 150],
            'email'          => ['max_length' => 255],
            'phone'          => ['max_length' => 50],
            'website'        => ['max_length' => 255],
            'street'         => ['max_length' => 255],
            'street_2'       => ['max_length' => 255],
            'city'           => ['max_length' => 100],
            'state'          => ['max_length' => 100],
            'zip'            => ['max_length' => 20],
            'country'        => ['max_length' => 100],
            'account_number' => ['max_length' => 100],
            'terms_days'     => ['min_value' => 0, 'max_value' => 365, 'range_message' => 'Terms run from 0 to 365 days.'],
            'tax_id_kind'    => [
                'in'         => fn() => array_keys(self::TAX_ID_KINDS),
                'in_message' => 'The tax ID is an EIN or an SSN.',
            ],
        ];
    }

    /** The vendor page's fields (modules/vendors.md 3); never tax_id, tax_id_last4, user_id, archived_at or draft. */
    protected function editableFields(): array
    {
        return [
            'name', 'contact_name', 'email', 'phone', 'website',
            'street', 'street_2', 'city', 'state', 'zip', 'country',
            'terms_days', 'default_account_id', 'is_1099',
            'account_number', 'notes',
        ];
    }

    protected function displayTitleField(): string
    {
        return 'name';
    }

    /** The vendor page, for the short record routes and the assistant's links. */
    public function adminEditUrl(): string
    {
        return $this->id ? admin_url('admin.php?page=tssg-vendor-edit&id=' . (int) $this->id) : '';
    }

    // -- Sanitizers

    protected function sanitizeWebsite(mixed $value): ?string
    {
        $url = esc_url_raw(trim((string) ($value ?? '')));

        return $url === '' ? null : $url;
    }

    /** Terms run from 0 (due on receipt) to 365; the column is never null. */
    protected function sanitizeTermsDays(mixed $value): int
    {
        return max(0, (int) ($value ?? 0));
    }

    // -- Validation

    /** The default category is a live expense or cost of sales account, the ones the Category picker lists. */
    public function validateDefaultAccountId(mixed $value): true|ValidationError
    {
        $accountId = (int) $value;
        if ($accountId <= 0) {
            return true;
        }

        $account = Account::find($accountId);
        if (!$account instanceof Account || $account->isArchived()
            || !in_array($account->type, [Account::TYPE_EXPENSE, Account::TYPE_COST_OF_SALES], true)
        ) {
            return ValidationError::validation('default_account_id', 'Choose a live expense or cost of sales account.');
        }

        return true;
    }

    /**
     * The default category as a live id, for the first line of a new
     * bill or expense and for the editors' fill the moment the vendor
     * is picked (modules/vendors.md 4): the account the vendor names
     * while it is a live expense or cost of sales account, else 0.
     */
    public function defaultCategoryId(): int
    {
        $accountId = (int) ($this->default_account_id ?? 0);
        if ($accountId <= 0) {
            return 0;
        }

        $account = Account::find($accountId);
        if (!$account instanceof Account || $account->isArchived()
            || !in_array($account->type, [Account::TYPE_EXPENSE, Account::TYPE_COST_OF_SALES], true)
        ) {
            return 0;
        }

        return $accountId;
    }

    // -- Labels

    /** The header's title: the name, or New vendor until one is typed. */
    public function displayTitle(): string
    {
        $name = trim((string) ($this->name ?? ''));

        return $name !== '' ? $name : 'New vendor';
    }

    public function taxIdKindLabel(): string
    {
        return self::TAX_ID_KINDS[(string) ($this->tax_id_kind ?? '')] ?? '';
    }

    /** The Terms cell: "Due on receipt" at 0 days, else the days with their unit. */
    public function termsLabel(): string
    {
        $days = (int) ($this->terms_days ?? 0);

        return $days === 0 ? 'Due on receipt' : $days . ' days';
    }

    // -- Figures

    /** The balance (modules/vendors.md 4): the page's seed, or one read of this vendor's own. */
    public function balance(): VendorBalance
    {
        $id = (int) ($this->id ?? 0);

        if (!isset(self::$seededBalances[$id])) {
            self::$seededBalances[$id] = (new VendorService())->balance($this);
        }

        return self::$seededBalances[$id];
    }

    /** The latest bill's date, or null while the vendor has none. */
    public function lastBillDate(): ?string
    {
        $id = (int) ($this->id ?? 0);

        if (!array_key_exists($id, self::$seededLastBills)) {
            self::$seededLastBills[$id] = (new BillRepository())->lastBillDatesByVendors([$id])[$id] ?? null;
        }

        return self::$seededLastBills[$id];
    }

    // -- Page seeds

    /** @param array<int, VendorBalance> $balances vendor id => balance */
    public static function seedBalances(array $balances): void
    {
        foreach ($balances as $id => $balance) {
            if ($balance instanceof VendorBalance) {
                self::$seededBalances[(int) $id] = $balance;
            }
        }
    }

    /**
     * Seed the page's last bill dates; an id with no bill is seeded
     * null so the row draws nothing without asking again.
     *
     * @param array<int, string> $dates vendor id => Y-m-d
     * @param list<int> $ids every id on the page
     */
    public static function seedLastBills(array $dates, array $ids = []): void
    {
        foreach ($ids as $id) {
            self::$seededLastBills[(int) $id] = null;
        }
        foreach ($dates as $id => $date) {
            self::$seededLastBills[(int) $id] = (string) $date;
        }
    }

    // -- State

    /** An archived vendor is read-only until it is restored, as its page draws it. */
    public function fieldSaveRefusal(): ?string
    {
        return $this->isArchived() ? 'This vendor is archived. Restore it to change it.' : null;
    }

    public function isArchived(): bool
    {
        return !empty($this->archived_at);
    }

    /** A team member who fronts money, reimbursed through payments like any vendor. */
    public function isStaff(): bool
    {
        return (int) ($this->user_id ?? 0) > 0;
    }

    public function is1099(): bool
    {
        return !empty($this->is_1099);
    }

    public function hasTaxId(): bool
    {
        return trim((string) ($this->tax_id ?? '')) !== '';
    }

    /**
     * The nine digits of the stored tax id, or '' where none is stored
     * or the stored value no longer reads. A change of the site's key
     * (Crypt: without TSSG_WORKS_ENCRYPTION_KEY, the auth salts) leaves
     * the cipher in place and its number gone, and the 1099 list called
     * such a vendor complete while the filing file wrote its cell blank
     * (security pass 5, R10 F2).
     */
    public function taxIdDigits(): string
    {
        if (!$this->hasTaxId()) {
            return '';
        }

        $digits = preg_replace('/\D+/', '', Crypt::decrypt((string) $this->tax_id)) ?? '';

        return strlen($digits) === 9 ? $digits : '';
    }

    /** Whether a tax id is stored and still reads as nine digits. */
    public function taxIdReadable(): bool
    {
        return $this->taxIdDigits() !== '';
    }

    /** A name promotes the draft; until then the row is the vendor page's alone. */
    protected function meetsMinimumCriteria(): bool
    {
        return trim((string) ($this->name ?? '')) !== '';
    }

    // -- Trash

    /**
     * "Home Depot has 12 bills, 3 payments and 1 credit. Archive it
     * instead.", naming only the kinds that exist; null for a vendor
     * nothing names (modules/vendors.md 3). The repository's
     * softDelete() throws the same sentence, so the rule holds for
     * any caller.
     */
    public function deleteRefusal(): ?string
    {
        if (!$this->id) {
            return null;
        }

        $counts = static::repo()?->countsNaming((int) $this->id) ?? [];
        $parts  = [];
        foreach ([
            'bills'    => ['bill', 'bills'],
            'payments' => ['payment', 'payments'],
            'credits'  => ['credit', 'credits'],
            'expenses' => ['expense', 'expenses'],
            'lines'    => ['journal line', 'journal lines'],
        ] as $key => $nouns) {
            $count = (int) ($counts[$key] ?? 0);
            if ($count > 0) {
                $parts[] = $count . ' ' . ($count === 1 ? $nouns[0] : $nouns[1]);
            }
        }

        if ($parts === []) {
            return null;
        }

        $last  = array_pop($parts);
        $named = $parts === [] ? $last : implode(', ', $parts) . ' and ' . $last;

        return $this->displayTitle() . ' has ' . $named . '. Archive it instead.';
    }

    public function delete(): bool
    {
        if ($this->deleteRefusal() !== null) {
            return false;
        }

        if (!parent::delete()) {
            return false;
        }

        VendorActivityLog::recordFor(
            $this,
            VendorActivityLog::ACTION_VENDOR_TRASHED,
            'Trashed ' . $this->displayTitle(),
            [],
            get_current_user_id()
        );

        return true;
    }

    public function restore(): bool
    {
        if (!parent::restore()) {
            return false;
        }

        VendorActivityLog::recordFor(
            $this,
            VendorActivityLog::ACTION_VENDOR_RESTORED,
            'Restored ' . $this->displayTitle() . ' from the trash',
            [],
            get_current_user_id()
        );

        return true;
    }

    // -- Activity

    protected function setAutoFields(): void
    {
        parent::setAutoFields();
        $this->noteChanges(self::LOGGED_FIELDS);
    }

    /**
     * Created is logged when the name promotes the draft (the quick
     * add, the staff flow and the AI create log their own with their
     * source); an edit of a logged field carries the old and new
     * values. The insert logs nothing, and neither does a draft's
     * edit: a draft is on no list until it promotes.
     */
    protected function afterSave(): void
    {
        $notes = $this->takeNotes();
        if ($notes['insert'] || $this->isDraft()) {
            return;
        }

        if ($notes['promoted']) {
            VendorActivityLog::recordFor(
                $this,
                VendorActivityLog::ACTION_VENDOR_CREATED,
                'Created ' . $this->displayTitle(),
                ['source' => 'page'],
                get_current_user_id()
            );

            return;
        }

        if ($notes['changes'] === []) {
            return;
        }

        VendorActivityLog::recordFor(
            $this,
            VendorActivityLog::ACTION_VENDOR_EDITED,
            'Edited ' . $this->displayTitle() . ': ' . $this->changedFieldLabels($notes['changes']),
            ['changes' => $notes['changes']],
            get_current_user_id()
        );
    }

    // -- Model wrappers (cached repo access)

    public static function findByUserId(int $userId): ?Vendor
    {
        return static::repo()?->findByUserId($userId);
    }

    /**
     * @return Vendor[]
     */
    public static function findLive(bool $includeStaff = false): array
    {
        return static::repo()?->findLive($includeStaff) ?? [];
    }

    // -- Filters

    /** The list's filters (modules/vendors.md 4): the archived view (live is the default), the 1099 flag and the balance. */
    public static function getFilterOptions(string $filterName): array
    {
        return match ($filterName) {
            'has_archived_at' => ['1' => 'Archived vendors'],
            'is_1099'         => ['1' => '1099 contractors', '0' => 'Not 1099'],
            'owed'            => ['1' => 'Has a balance'],
            default           => [],
        };
    }

    // -- Repo

    protected static function repositoryClass(): string
    {
        return VendorRepository::class;
    }
}
