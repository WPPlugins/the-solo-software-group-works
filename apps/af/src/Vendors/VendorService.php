<?php
// src/Vendors/VendorService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Vendors;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal names the vendor and the open bills, payments or credits that
// hold it and is thrown to code, caught by the dispatch envelope or
// logged; none is written into HTML.

use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Af\Model\VendorActivityLog;
use TSSG\Works\Af\Repository\BillPaymentRepository;
use TSSG\Works\Af\Repository\BillRepository;
use TSSG\Works\Af\Repository\ExpenseRepository;
use TSSG\Works\Af\Repository\VendorCreditRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\Crypt;
use TSSG\Works\Utils\Lock;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Money;
use TSSG\Works\Utils\ValidationError;

/**
 * What a vendor does beyond its autosaved fields (modules/vendors.md
 * 5): the quick add that creates a named row in place, archive and
 * restore with the refusals that keep money owed in view, the tax id
 * written encrypted and never through the generic autosave, the staff
 * vendor a team member's reimbursement is paid to, and the balance
 * the vendor page and list show. Every refusal is a LedgerException
 * with the sentence the person reads; every change is logged against
 * the vendor with the actor.
 */
final class VendorService
{
    /** The source of a vendor saved from an email's sender (Mail\Actions\SaveAsVendor), which its Created line names. */
    public const SOURCE_MAIL = 'mail';

    private BillRepository $bills;
    private BillPaymentRepository $payments;
    private VendorCreditRepository $credits;

    public function __construct()
    {
        $this->bills    = new BillRepository();
        $this->payments = new BillPaymentRepository();
        $this->credits  = new VendorCreditRepository();
    }

    // -- Creating

    /** The quick add: a named, promoted row with the category and terms given; Created logged with its source. */
    public function create(string $name, ?int $defaultAccountId, int $termsDays, int $actorId, string $source = 'quick_add'): Vendor
    {
        $name = trim($name);
        if ($name === '') {
            throw new LedgerException("Enter the vendor's name.");
        }
        if (mb_strlen($name) > 255) {
            throw new LedgerException('A vendor name runs to 255 characters.');
        }
        if ($termsDays < 0 || $termsDays > 365) {
            throw new LedgerException('Terms run from 0 to 365 days.');
        }

        $vendor = new Vendor();
        if ($defaultAccountId !== null && $defaultAccountId > 0) {
            $check = $vendor->validateDefaultAccountId($defaultAccountId);
            if ($check instanceof ValidationError) {
                throw new LedgerException($check->message);
            }
            $vendor->default_account_id = $defaultAccountId;
        }

        $vendor->draft      = 1;
        $vendor->name       = $name;
        $vendor->terms_days = $termsDays;

        if (!$vendor->save() || $vendor->isDraft()) {
            throw new LedgerException('The vendor could not be saved.');
        }

        // A vendor saved from an email says so on its own activity, as
        // a client saved as a lead does (core's MAIL.md, Part 16).
        $created = 'Created ' . $vendor->displayTitle() . ($source === self::SOURCE_MAIL ? ' from an email' : '');

        VendorActivityLog::recordFor($vendor, VendorActivityLog::ACTION_VENDOR_CREATED, $created, ['source' => $source], $actorId);
        Log::debug('[af] vendor ' . $vendor->id . ' created by ' . $source);

        return $vendor;
    }

    /**
     * Find or create the vendor row for a team member who fronts
     * money (modules/expenses.md 5, Staff reimbursement): user_id set,
     * the display name, no address, never 1099; hidden from every
     * picker but the payment modal's.
     */
    public function staffVendorFor(int $userId): Vendor
    {
        if ($userId <= 0) {
            throw new LedgerException('A staff vendor names a team member.');
        }

        $existing = Vendor::findByUserId($userId);
        if ($existing instanceof Vendor) {
            return $existing;
        }

        // Find or make under one lock per team member: two requests at
        // once each found none and each made one, and a payable then
        // stood under two vendors for one person (security pass 5, R2).
        $lock = 'af_staff_vendor_' . $userId;
        if (!Lock::acquire($lock, 30, 15)) {
            throw new LedgerException('The team member\'s vendor is being made in another window. Try again in a moment.');
        }

        try {
            return Vendor::findByUserId($userId) ?? $this->makeStaffVendor($userId);
        } finally {
            Lock::release($lock);
        }
    }

    /** staffVendorFor(), under its lock, when the team member has none yet. */
    private function makeStaffVendor(int $userId): Vendor
    {
        $name = trim(UserSettings::displayName($userId));

        $vendor          = new Vendor();
        $vendor->draft   = 1;
        $vendor->name    = $name !== '' ? $name : 'Team member ' . $userId;
        $vendor->user_id = $userId;
        $vendor->is_1099 = 0;

        if (!$vendor->save() || $vendor->isDraft()) {
            throw new LedgerException('The staff vendor could not be saved.');
        }

        VendorActivityLog::recordFor($vendor, VendorActivityLog::ACTION_VENDOR_CREATED, 'Created ' . $vendor->displayTitle() . ' as a team member', ['source' => 'staff', 'user_id' => $userId]);

        return $vendor;
    }

    // -- Archiving

    /**
     * Refused while open bills, unapplied payments or available credits
     * exist, with the sentence that names what to settle first
     * (modules/vendors.md 15, question 1).
     */
    public function archive(Vendor $vendor, int $actorId): void
    {
        if ($vendor->isDraft()) {
            throw new LedgerException('Name the vendor before archiving it.');
        }
        if ($vendor->isArchived()) {
            throw new LedgerException($vendor->displayTitle() . ' is already archived.');
        }

        $refusal = $this->archiveRefusal($vendor);
        if ($refusal !== null) {
            Log::debug('[af] refused: archive of vendor ' . $vendor->id);
            throw new LedgerException($refusal);
        }

        $vendor->archived_at = current_time('mysql');
        if (!$vendor->save()) {
            throw new LedgerException('The vendor could not be archived.');
        }

        VendorActivityLog::recordFor($vendor, VendorActivityLog::ACTION_VENDOR_ARCHIVED, 'Archived ' . $vendor->displayTitle(), [], $actorId);
        Log::debug('[af] vendor ' . $vendor->id . ' archived');
    }

    /** "Home Depot has 2 open bills. Pay or void them first.", or the payments or credits sentence; null when nothing holds it. */
    public function archiveRefusal(Vendor $vendor): ?string
    {
        $id   = (int) $vendor->id;
        $name = $vendor->displayTitle();

        $open = $this->bills->countOpenByVendor($id);
        if ($open > 0) {
            return $name . ' has ' . $open . ($open === 1 ? ' open bill. Pay or void it first.' : ' open bills. Pay or void them first.');
        }

        $unapplied = count($this->payments->findUnappliedByVendor($id));
        if ($unapplied > 0) {
            return $name . ' has ' . $unapplied . ($unapplied === 1 ? ' unapplied payment. Apply or void it first.' : ' unapplied payments. Apply or void them first.');
        }

        $credits = count($this->credits->findAvailableByVendor($id));
        if ($credits > 0) {
            return $name . ' has ' . $credits . ($credits === 1 ? ' available credit. Apply or void it first.' : ' available credits. Apply or void them first.');
        }

        return null;
    }

    public function restore(Vendor $vendor, int $actorId): void
    {
        if (!$vendor->isArchived()) {
            throw new LedgerException($vendor->displayTitle() . ' is not archived.');
        }

        $vendor->archived_at = null;
        if (!$vendor->save()) {
            throw new LedgerException('The vendor could not be restored.');
        }

        VendorActivityLog::recordFor($vendor, VendorActivityLog::ACTION_VENDOR_RESTORED, 'Restored ' . $vendor->displayTitle(), [], $actorId);
    }

    // -- The tax id

    /**
     * Crypt::encrypt() the number, keep the last four and the kind, and
     * log Tax ID set with no digit in the row beyond those four. The
     * number arrives as typed; nine digits are required, and a number
     * no agency ever issued is refused (taxIdRefusal()).
     */
    public function saveTaxId(Vendor $vendor, string $taxId, string $kind, int $actorId): void
    {
        $digits = preg_replace('/\D+/', '', $taxId) ?? '';
        if (strlen($digits) !== 9) {
            throw new LedgerException('Enter the nine digits of the EIN or SSN.');
        }
        if (!isset(Vendor::TAX_ID_KINDS[$kind])) {
            throw new LedgerException('The tax ID is an EIN or an SSN.');
        }

        $refusal = self::taxIdRefusal($digits, $kind);
        if ($refusal !== null) {
            throw new LedgerException($refusal);
        }

        $vendor->tax_id       = Crypt::encrypt($digits);
        $vendor->tax_id_last4 = substr($digits, -4);
        $vendor->tax_id_kind  = $kind;

        if (!$vendor->save()) {
            throw new LedgerException('The tax ID could not be saved.');
        }

        VendorActivityLog::recordFor(
            $vendor,
            VendorActivityLog::ACTION_TAX_ID_SET,
            'Tax ID set for ' . $vendor->displayTitle() . ' (' . Vendor::TAX_ID_KINDS[$kind] . ' ending ' . $vendor->tax_id_last4 . ')',
            ['kind' => $kind, 'last4' => (string) $vendor->tax_id_last4],
            $actorId
        );
    }

    /**
     * Why nine digits cannot be the number they are entered as, or
     * null. Only what was never issued is refused, so a real number
     * is never turned away: an SSN never starts with 000 or 666 and
     * holds no group of zeros (one starting with 9 is an ITIN, which
     * a contractor without an SSN gives in its place, and passes);
     * an EIN never starts with 00. vendors.js says the same before
     * the request is made.
     */
    public static function taxIdRefusal(string $digits, string $kind): ?string
    {
        if ($kind === Vendor::TAX_ID_SSN) {
            $area = substr($digits, 0, 3);
            if ($area === '000' || $area === '666' || substr($digits, 3, 2) === '00' || substr($digits, 5) === '0000') {
                return 'That is not an SSN: one never starts with 000 or 666, and neither its middle two digits nor its last four are all zeros.';
            }

            return null;
        }

        return str_starts_with($digits, '00') ? 'That is not an EIN: one never starts with 00.' : null;
    }

    public function clearTaxId(Vendor $vendor, int $actorId): void
    {
        $vendor->tax_id       = null;
        $vendor->tax_id_last4 = null;
        $vendor->tax_id_kind  = null;

        if (!$vendor->save()) {
            throw new LedgerException('The tax ID could not be cleared.');
        }

        VendorActivityLog::recordFor($vendor, VendorActivityLog::ACTION_TAX_ID_CLEARED, 'Tax ID cleared for ' . $vendor->displayTitle(), [], $actorId);
    }

    // -- The balance

    /** Open bills' balance_due, unapplied payments, available credits and the net, as Money, one query each. */
    public function balance(Vendor $vendor): VendorBalance
    {
        $currency = AfSettings::currency();
        $id       = (int) $vendor->id;
        $fronted  = $vendor->isStaff()
            ? (new ExpenseRepository())->sumUnreimbursedByUser((int) $vendor->user_id)
            : '0';

        return VendorBalance::of(
            Money::fromDecimal($this->decimal($this->bills->sumOpenBalanceByVendor($id)), $currency),
            Money::fromDecimal($this->decimal($this->payments->sumUnappliedByVendor($id)), $currency),
            Money::fromDecimal($this->decimal($this->credits->sumAvailableByVendor($id)), $currency),
            Money::fromDecimal($this->decimal($fronted), $currency)
        );
    }

    /**
     * The balances of a page of vendors in three grouped reads, for the
     * Vendors list (modules/vendors.md 4); every id asked for is
     * answered, a vendor with no money in play as settled.
     *
     * @param list<int> $vendorIds
     * @return array<int, VendorBalance>
     */
    public function balancesFor(array $vendorIds, array $staffUsers = []): array
    {
        $currency = AfSettings::currency();
        $ids      = array_values(array_unique(array_filter(array_map('intval', $vendorIds), fn(int $id) => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $open      = $this->bills->sumOpenBalanceByVendors($ids);
        $unapplied = $this->payments->sumUnappliedByVendors($ids);
        $credits   = $this->credits->sumAvailableByVendors($ids);
        $fronted   = $staffUsers === [] ? [] : (new ExpenseRepository())->sumUnreimbursedByUsers(array_values($staffUsers));

        $balances = [];
        foreach ($ids as $id) {
            $userId        = (int) ($staffUsers[$id] ?? 0);
            $balances[$id] = VendorBalance::of(
                Money::fromDecimal($this->decimal($open[$id] ?? '0'), $currency),
                Money::fromDecimal($this->decimal($unapplied[$id] ?? '0'), $currency),
                Money::fromDecimal($this->decimal($credits[$id] ?? '0'), $currency),
                Money::fromDecimal($this->decimal($userId > 0 ? ($fronted[$userId] ?? '0') : '0'), $currency)
            );
        }

        return $balances;
    }

    private function decimal(string $sum): string
    {
        $sum = trim($sum);

        return $sum === '' ? '0' : $sum;
    }
}
