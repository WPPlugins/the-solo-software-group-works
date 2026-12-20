<?php
// src/Expenses/ExpenseService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Expenses;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal names the expense and the invoice or lock date that holds it
// and is thrown to code, caught by the dispatch envelope or logged; none
// is written into HTML.

use TSSG\Works\Af\Expenses\AccountOptions;
use TSSG\Works\Af\Inbox\ReceiptInboxService;
use TSSG\Works\Af\Inbox\ReceiptReader;
use TSSG\Works\Af\Ledger\DocumentPoster;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Ledger\PeriodService;
use TSSG\Works\Af\Model\Expense;
use TSSG\Works\Af\Model\ExpenseActivityLog;
use TSSG\Works\Af\Model\ExpenseLine;
use TSSG\Works\Af\Model\InboxItem;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Af\Repository\InboxItemRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Af\Vendors\VendorResolver;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\Lock;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Money;

/**
 * An expense's path to the ledger and out of the list
 * (modules/expenses.md 5). The model calls the hooks: afterSave()
 * hands a promoted expense to DocumentPoster, which posts it once and
 * reposts it when the fingerprint moved; afterTrash() voids and
 * afterRestore() posts the state again. The handler-facing methods
 * refuse with the docs' sentences before the model acts: discard()
 * removes an unfinished draft for good, trash() asks deleteRefusal()
 * and restore() the lock rule. Every path a record is trashed or
 * restored on, the list's bulk bar included, runs through the model's
 * delete() and restore(), so the ledger follows whoever asked.
 *
 * fromInboxItem() (round C) is the receipt inbox's one write here: the
 * expense drafted from an item's reading, with the vendor resolved by
 * alias and name, the category from the vendor's history first and
 * the model's suggestion for a stranger, the files re-attached and
 * the item drafted; it promotes as any expense does the moment its
 * lines are complete, and afterSave() then settles the item to Done.
 */
final class ExpenseService
{
    /** The most lines a reading may draft, the editor's own ceiling. */
    private const MAX_LINES = 50;

    private DocumentPoster $poster;

    /** The person's last Paid from account, which a new expense preselects (modules/expenses.md 4). */
    public const LAST_PAID_FROM = 'af_last_paid_from';

    /** How long a receipt's draft is held to one request, and how long a second request waits for it (fromInboxItem()). */
    private const DRAFT_LOCK_TTL  = 60;
    private const DRAFT_LOCK_WAIT = 15;

    public function __construct(?DocumentPoster $poster = null)
    {
        $this->poster = $poster ?? new DocumentPoster();
    }

    // -- The model's hooks

    /** Promotion and fingerprint changes to DocumentPoster; a draft or a trashed expense posts nothing. */
    public function afterSave(Expense $expense): void
    {
        $this->rememberPaidFrom($expense);

        if (!$expense->isPostable()) {
            return;
        }

        $this->poster->post($expense);

        // The receipt it was drafted from is done once it posts; the
        // inbox is paid, so the class may be absent.
        if (class_exists(ReceiptInboxService::class)
            && in_array((string) $expense->source, [Expense::SOURCE_INBOX, Expense::SOURCE_FIELD], true)
        ) {
            (new ReceiptInboxService())->settleFor($expense);
        }
    }

    /** The paying account the person chose, kept for their next expense; a save that leaves it unchanged writes nothing. */
    private function rememberPaidFrom(Expense $expense): void
    {
        $account = (int) ($expense->paid_from_account_id ?? 0);
        $userId  = get_current_user_id();

        if ($account <= 0 || $userId <= 0 || (int) UserSettings::get(self::LAST_PAID_FROM, 0, $userId) === $account) {
            return;
        }

        UserSettings::set(self::LAST_PAID_FROM, $account, $userId);
    }

    public function afterTrash(Expense $expense): void
    {
        $this->poster->void($expense);
    }

    public function afterRestore(Expense $expense): void
    {
        $this->poster->post($expense);
    }

    // -- The handlers' actions

    /** A draft only: the row goes for good, its lines with it. */
    public function discard(Expense $expense, int $actorId): void
    {
        if (!$expense->isDraft()) {
            throw new LedgerException('Only an unfinished expense is discarded; a saved one is trashed.');
        }

        if (!$expense->forceDelete()) {
            throw new LedgerException('The expense could not be discarded.');
        }

        Log::debug('[af] expense draft ' . $expense->id . ' discarded by ' . $actorId);
    }

    /** deleteRefusal() first, then the model's delete(), which voids the posting. */
    public function trash(Expense $expense, int $actorId): void
    {
        $refusal = $expense->deleteRefusal();
        if ($refusal !== null) {
            throw new LedgerException($refusal);
        }

        if (!$expense->delete()) {
            throw new LedgerException('The expense could not be trashed.');
        }

        Log::debug('[af] expense ' . $expense->referenceLabel() . ' trashed by ' . $actorId);
    }

    /** The lock rule first, then the model's restore(), which posts the state again. */
    public function restore(Expense $expense, int $actorId): void
    {
        $refusal = $expense->lockRefusal();
        if ($refusal !== null) {
            throw new LedgerException($refusal);
        }

        if (!$expense->restore()) {
            throw new LedgerException('The expense could not be restored.');
        }

        Log::debug('[af] expense ' . $expense->referenceLabel() . ' restored by ' . $actorId);
    }

    // -- The receipt inbox (round C)

    /**
     * The expense an inbox item becomes, once: the one it already
     * stands behind while that stands, else a new row from the
     * reading. The vendor the reading names, by alias or name, else the
     * vendor whose own address sent it, else the name as typed; the
     * date read, else the day it arrived, never before the
     * first open day; a team member's receipt paid by them, anyone
     * else's by the business from the actor's last account or the one
     * paying account the chart has; the lines
     * as read on the vendor's own category, else the category the
     * model suggested where it names a live one; the files attached
     * again. The item moves to Drafted with the expense's id.
     *
     * The expense is held for review unless $confirmed says a person
     * confirmed the reading as the worklist showed it: what Open and
     * the assistant make from a reading is a draft until someone
     * approves it in its editor (the owner's decision D2 of security
     * pass 5), where until then the model's date and category posted
     * before anyone had seen them. A confirm releases a hold an
     * earlier Open left.
     */
    public function fromInboxItem(InboxItem $item, int $actorId, bool $confirmed = false): Expense
    {
        // One receipt makes one expense. Two requests for it at once,
        // a double press, a second tab, Confirm beside a bank line's
        // match, each found no expense on the item and each drafted
        // one, and both posted (pass 5 of the security review,
        // P5-21). The second now waits for the first and finds what it
        // drafted, read as it stands, past any transaction it is in.
        $lock = 'af_inbox_item_' . (int) $item->id;
        if (!Lock::acquire($lock, self::DRAFT_LOCK_TTL, self::DRAFT_LOCK_WAIT)) {
            throw new LedgerException('This receipt is being opened somewhere else. Try again in a moment.');
        }

        try {
            $current = (new InboxItemRepository())->currentExpenseId((int) $item->id);
            if ($current !== (int) ($item->expense_id ?? 0)) {
                $item = InboxItem::findAny((int) $item->id) ?? $item;
            }

            return $this->draftFromItem($item, $actorId, $confirmed);
        } finally {
            Lock::release($lock);
        }
    }

    /** fromInboxItem() under its lock. */
    private function draftFromItem(InboxItem $item, int $actorId, bool $confirmed): Expense
    {
        if ($item->isDeleted()) {
            throw new LedgerException('This receipt is in the trash.');
        }

        $existing = $item->expense();
        if ($existing instanceof Expense && !$existing->isDeleted()) {
            if ($confirmed && $existing->isHeldForReview()) {
                $existing->recurring_review = 0;
                $existing->save();
                $existing = Expense::find((int) $existing->id) ?? $existing;
            }

            return $existing;
        }

        $reading  = $item->reading();
        $currency = self::readCurrency((string) ($reading['currency'] ?? ''));
        $vendor   = $this->readVendor($item, (string) ($reading['vendor_name'] ?? ''));
        $staff    = (int) ($item->submitted_by ?? 0);
        $byStaff  = $staff > 0 && !Access::isCrmUser($staff);
        $markup   = AfSettings::billableMarkupPercent();

        $expense                       = new Expense();
        $expense->expense_date         = $this->readDate((string) ($reading['date'] ?? ''), (string) ($item->received_at ?? ''));
        $expense->vendor_id            = $vendor instanceof Vendor ? (int) $vendor->id : null;
        $expense->payee                = $vendor instanceof Vendor ? null : (mb_substr(trim((string) ($reading['vendor_name'] ?? '')), 0, 255) ?: null);
        $expense->paid_by              = $byStaff ? Expense::PAID_BY_STAFF : Expense::PAID_BY_ACCOUNT;
        $expense->paid_by_user_id      = $byStaff ? $staff : null;
        $expense->paid_from_account_id = $byStaff ? null : AccountOptions::defaultPayingAccount($actorId);
        $expense->method               = self::readMethod((string) ($reading['payment_hint'] ?? ''));
        $expense->currency             = $currency;
        $expense->tax_amount           = self::readAmount((string) ($reading['tax'] ?? ''), $currency)?->toDecimal() ?? '0.00';
        $expense->markup_percent       = $markup === '' ? null : $markup;
        $expense->memo                 = (string) $item->source === InboxItem::SOURCE_EMAIL ? (mb_substr(trim((string) ($item->subject ?? '')), 0, 255) ?: null) : null;
        $expense->source               = (string) $item->source === InboxItem::SOURCE_FIELD ? Expense::SOURCE_FIELD : Expense::SOURCE_INBOX;
        $expense->created_by           = $actorId > 0 ? $actorId : null;
        $expense->recurring_review     = $confirmed ? 0 : 1;

        if (!$expense->save() || !$expense->id) {
            throw new LedgerException('The expense could not be drafted.');
        }

        $account = $this->readAccount($vendor, (string) ($reading['category_suggestion'] ?? ''));
        $this->draftLines($expense, is_array($reading['lines'] ?? null) ? $reading['lines'] : [], self::readAmount((string) ($reading['total'] ?? ''), $currency), $account, $currency);

        foreach ($item->files() as $file) {
            $expense->attachFile((int) $file->attachment_id);
        }

        $fresh = Expense::find((int) $expense->id) ?? $expense;
        $fresh->settle();
        $fresh = Expense::find((int) $expense->id) ?? $fresh;

        $item->expense_id = (int) $fresh->id;
        $item->status     = InboxItem::STATUS_DRAFTED;
        $item->save();

        ExpenseActivityLog::recordFor(
            $item,
            ExpenseActivityLog::ACTION_EDITED,
            'Drafted ' . $fresh->displayTitle() . ' from the receipt',
            ['expense_id' => (int) $fresh->id],
            $actorId
        );

        Log::debug('[af] inbox item ' . $item->id . ' drafted expense ' . $fresh->id);

        return $fresh;
    }

    /** The lines as read, each on the one account; the total alone when the reading has no lines that add up. */
    private function draftLines(Expense $expense, array $lines, ?Money $total, int $account, string $currency): void
    {
        $written = 0;
        $sum     = Money::ofMinor(0, $currency);

        foreach (array_slice($lines, 0, self::MAX_LINES) as $raw) {
            if (!is_array($raw)) {
                continue;
            }

            $amount = self::readAmount((string) ($raw['amount'] ?? ''), $currency);
            if ($amount === null || $amount->isZero() || $amount->isNegative()) {
                continue;
            }

            $this->writeLine($expense, $account, mb_substr(trim((string) ($raw['description'] ?? '')), 0, 255), $amount, $written);
            $sum = $sum->plus($amount);
            $written++;
        }

        // Lines that do not reach the total leave the rest as one more
        // line, so the expense carries what was paid.
        if ($total !== null && !$total->isZero() && !$total->isNegative() && $sum->compare($total) < 0) {
            $this->writeLine($expense, $account, $written === 0 ? '' : 'The rest of the receipt', $total->minus($sum), $written);
        }
    }

    private function writeLine(Expense $expense, int $account, string $description, Money $amount, int $sortOrder): void
    {
        $line              = new ExpenseLine();
        $line->expense_id  = (int) $expense->id;
        $line->account_id  = $account;
        $line->description = $description === '' ? null : $description;
        $line->amount      = $amount->toDecimal();
        $line->sort_order  = $sortOrder;
        $line->save();
    }

    private function readVendor(InboxItem $item, string $name): ?Vendor
    {
        $resolver = new VendorResolver();
        $vendor   = trim($name) !== '' ? $resolver->resolve($name) : null;

        if ($vendor instanceof Vendor && !$vendor->isStaff() && !$vendor->isArchived()) {
            return $vendor;
        }

        $sender = class_exists(ReceiptReader::class) ? ReceiptReader::senderVendor($item) : null;

        return $sender instanceof Vendor && !$sender->isStaff() && !$sender->isArchived() ? $sender : null;
    }

    /** The vendor's own category first; a stranger's from the suggestion where it names a live category by its name. */
    private function readAccount(?Vendor $vendor, string $suggestion): int
    {
        $default = $vendor instanceof Vendor ? $vendor->defaultCategoryId() : 0;
        if ($default > 0) {
            return $default;
        }

        $wanted = mb_strtolower(trim($suggestion));
        if ($wanted === '') {
            return 0;
        }

        foreach (AccountOptions::categories() as $id => $label) {
            $name = mb_strtolower(trim((string) preg_replace('/\s*\([^)]*\)\s*$/', '', (string) $label)));
            if ($name === $wanted || str_contains($name, $wanted) || str_contains($wanted, $name)) {
                return (int) $id;
            }
        }

        return 0;
    }

    /** The date read when it is a calendar date on or after the first open day; else the arrival day held to the same floor. */
    private function readDate(string $read, string $receivedAt): string
    {
        $periods = new PeriodService();
        $first   = $periods->firstOpenDay();
        $start   = $periods->booksStartDate();
        if ($start !== null && $start > $first) {
            $first = $start;
        }

        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($read)) && strtotime(trim($read)) !== false ? trim($read) : '';
        if ($date === '') {
            $date = $receivedAt !== '' && strtotime($receivedAt) !== false ? gmdate('Y-m-d', strtotime($receivedAt)) : current_time('Y-m-d');
        }

        $latest = $periods->latestEntryDate();

        return max($first, min($date, $latest));
    }

    private static function readCurrency(string $code): string
    {
        $code = strtoupper(trim($code));

        return preg_match('/^[A-Z]{3}$/', $code) ? $code : AfSettings::currency();
    }

    private static function readAmount(string $value, string $currency): ?Money
    {
        $value = str_replace([',', ' ', '$'], '', trim($value));

        return preg_match('/^-?\d+(\.\d{1,2})?$/', $value) ? Money::fromDecimal($value, $currency) : null;
    }

    private static function readMethod(string $hint): ?string
    {
        $hint = mb_strtolower($hint);

        return match (true) {
            str_contains($hint, 'card') || preg_match('/\b\d{4}\b/', $hint) === 1 => 'card',
            str_contains($hint, 'cash')                                           => 'cash',
            str_contains($hint, 'check')                                          => 'check',
            str_contains($hint, 'ach') || str_contains($hint, 'transfer')         => 'ach',
            default                                                               => null,
        };
    }
}
