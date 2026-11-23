<?php
// src/Move/OpeningTieOut.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Move;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Ledger\LedgerQuery;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Settings\AfSettings;
use TSSG\Works\Af\Setup\BooksSetup;
use TSSG\Works\ImportExport\Move\ImportLinks;
use TSSG\Works\Model\ImportLink;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\FormatUtils;
use TSSG\Works\Utils\Money;

/**
 * The two figures a trial balance from another product must tie to
 * (modules/setup.md 5, Opening balances): what customers owed and
 * what the business owed its vendors on the day before the Books
 * start date. Neither is typed into the opening balances: each comes
 * in with the invoices, the bills and the credits themselves, so the
 * trial balance's own figure is set beside what the ledger holds on
 * that day.
 *
 * The other product keeps a customer's credit inside its receivable
 * and Books keeps it apart, so the receivable is read less Customer
 * Credits. A credit a person left out of the move, and a row of a
 * kind the cards do not read, each explains its own amount of a
 * difference and is named under the figure. A side is tied when the
 * two figures agree, or when what was left out is the whole of the
 * difference.
 *
 * What neither explains is not left as a bare figure. The ledger
 * says which document posted each line of the day's balance, and
 * the record of the move says which documents it brought in, so a
 * side that does not tie names the rest: the invoices or the bills
 * Works held from before the start date that did not come in
 * through this move, the credits a customer or a vendor held that
 * did not, and what else stands on the account. They are what Books
 * counts and the file never could, which is where a figure that
 * will not tie most often comes from. Naming them ties nothing: a
 * document that QuickBooks counted as well is in Works twice, and
 * only the person can say which it is.
 *
 * So the person says. Where every side still open is open by such
 * documents and nothing else, These are Works' own is offered, and
 * the person's OK is kept for each of those sides with the day, who
 * gave it and the gap it covers (QuickBooksBalances::acknowledge()).
 * A side whose gap is still that figure is tied by the OK. One whose
 * gap has moved is open again and says so, since the OK was given
 * for that figure and no other (the owner's answer of 19 November
 * 2026).
 */
final class OpeningTieOut
{
    /** The lists the two aging cards keep what they left out under: the CRM's and Books' own. */
    private const LIST_RECEIVABLE = 'credits';
    private const LIST_PAYABLE    = 'vendor_credits';

    /** The lists the two aging cards keep what they brought in under. */
    private const LIST_INVOICES = 'invoices';
    private const LIST_BILLS    = 'bills';

    /** How many documents a side names before it counts the rest. */
    private const NAMED = 3;

    /** A day before any entry, for a read of every line through a day. */
    private const EPOCH = '1970-01-01';

    /** The two sides, as the person's OK is kept under them. */
    public const RECEIVABLE = 'receivable';
    public const PAYABLE    = 'payable';

    /**
     * Both sides as they stand now.
     *
     * @param string $day        the day before the Books start date
     * @param string $receivable the file's receivable, a debit above zero
     * @param string $payable    the file's payable, a credit above zero
     * @param array<string, array{gap?: string, on?: string, by?: int}> $owned the person's OK, by side, as acknowledge() kept it
     * @return array{ready: bool, wait: string, tied: bool, offer: bool, sides: list<array<string, mixed>>}
     */
    public static function read(string $source, string $day, string $receivable, string $payable, array $owned = []): array
    {
        if (!BooksSetup::isLive()) {
            return ['ready' => false, 'wait' => 'before', 'tied' => false, 'offer' => false, 'sides' => []];
        }
        if (BooksSetup::isReading()) {
            return ['ready' => false, 'wait' => 'reading', 'tied' => false, 'offer' => false, 'sides' => []];
        }

        $currency = AfSettings::currency();
        $sums     = (new LedgerQuery())->balances($day);
        $accounts = new AccountRepository();
        $of       = static function (string $key) use ($sums, $accounts, $currency): Money {
            $account = $accounts->findBySystemKey($key);

            return $account instanceof Account && isset($sums[(int) $account->id]) ? $sums[(int) $account->id] : Money::ofMinor(0, $currency);
        };

        // A debit is above zero in the sums: the receivable less the
        // credits customers hold, and the payable turned to the side
        // it is owed on.
        $sides = [
            self::side(
                self::RECEIVABLE,
                'Accounts Receivable',
                'What customers owed, less the credits they held',
                Money::fromDecimal($receivable, $currency),
                $of(SystemAccounts::AR)->plus($of(SystemAccounts::CUSTOMER_CREDITS)),
                self::leftOut($source, self::LIST_RECEIVABLE, $currency),
                static fn(): array => self::receivableBeyond($source, $day, $currency),
                $owned[self::RECEIVABLE] ?? []
            ),
            self::side(
                self::PAYABLE,
                'Accounts Payable',
                'What you owed your vendors, less the credits they held for you',
                Money::fromDecimal($payable, $currency),
                $of(SystemAccounts::AP)->negate(),
                self::leftOut($source, self::LIST_PAYABLE, $currency),
                static fn(): array => self::payableBeyond($source, $day, $currency),
                $owned[self::PAYABLE] ?? []
            ),
        ];

        $open = array_filter($sides, static fn(array $side): bool => !$side['tied']);

        return [
            'ready' => true,
            'wait'  => '',
            'tied'  => $open === [],
            // Offered only where Works' own documents are all that is
            // left open: a gap with anything else in it is not the
            // person's to wave through.
            'offer' => $open !== [] && array_filter($open, static fn(array $side): bool => !$side['works']) === [],
            'sides' => $sides,
        ];
    }

    /**
     * One side: the file's figure, the ledger's, the difference and
     * what explains it. Where something is left that nothing
     * explains, what Books counts beyond the move is asked for
     * ($beyond) and named after it, with what would still be
     * unexplained were it set aside. Where that is all Works' own
     * documents ($works), the person may say so; their OK ties the
     * side while the gap is the figure it was given for ($ok), and a
     * gap that has moved since opens the side again with why.
     *
     * @param array{credits: array{count: int, amount: Money}, unread: array{count: int, amount: Money}} $left
     * @param callable(): array{amount: Money, named: list<string>, entries: bool}                       $beyond
     * @param array{gap?: string, on?: string, by?: int}                                                 $ok
     * @return array<string, mixed>
     */
    private static function side(string $key, string $label, string $hint, Money $file, Money $books, array $left, callable $beyond, array $ok): array
    {
        $currency   = AfSettings::currency();
        $shown      = static fn(Money $money): string => FormatUtils::currency($money->toDecimal(), $currency);
        $difference = $file->minus($books);

        // A credit left out is in the file and not in Works, so the
        // file's figure is lower by it; a row the cards do not read
        // moves the file's figure by its own amount.
        $explained   = $left['unread']['amount']->minus($left['credits']['amount']);
        $unexplained = $difference->minus($explained);
        $named       = [];

        if ($left['credits']['count'] > 0) {
            $named[] = number_format_i18n($left['credits']['count']) . ($left['credits']['count'] === 1 ? ' credit left out: ' : ' credits left out: ') . $shown($left['credits']['amount']);
        }
        if ($left['unread']['count'] > 0) {
            $named[] = number_format_i18n($left['unread']['count']) . ($left['unread']['count'] === 1 ? ' row the move does not read: ' : ' rows the move does not read: ') . $shown($left['unread']['amount']);
        }

        $agrees = $difference->isZero();
        $tied   = $agrees || $unexplained->isZero();

        // What Books counts and the move did not bring in lowers the
        // file's figure against the books' by its own amount.
        $others = $tied ? ['amount' => Money::ofMinor(0, $currency), 'named' => [], 'entries' => false] : $beyond();
        $after  = $unexplained->plus($others['amount']);

        // Works' own documents, and nothing else, make up the gap: no
        // entry that no document posted is in it.
        $works = !$tied && $others['named'] !== [] && $after->isZero() && !$others['entries'];

        $given    = isset($ok['gap']) && is_string($ok['gap']) && preg_match('/^-?\d+\.\d{2}$/', $ok['gap']) === 1 ? Money::fromDecimal($ok['gap'], $currency) : null;
        $holds    = !$tied && $given !== null && $unexplained->compare($given) === 0;
        $said     = $given === null ? '' : self::saidBy($ok, $shown($given->isNegative() ? $given->negate() : $given));
        $reopened = !$tied && $given !== null && !$holds;

        return [
            'key'         => $key,
            'gap'         => $unexplained->toDecimal(),
            'works'       => $works && !$holds,
            'owned'       => $holds ? $said : '',
            'reopened'    => $reopened ? $said . ' What is not explained is ' . $shown($unexplained->isNegative() ? $unexplained->negate() : $unexplained) . ' now, so this is open again.' : '',
            'label'       => $label,
            'hint'        => $hint,
            'file'        => $shown($file),
            'books'       => $shown($books),
            'difference'  => $shown($difference),
            'agrees'      => $agrees,
            'named'       => $agrees ? [] : $named,
            'unexplained' => $tied ? '' : $shown($unexplained),
            'beyond'      => $others['named'],
            'beyondWhole' => $others['named'] !== [] && $after->isZero(),
            'beyondLeft'  => $others['named'] !== [] && !$after->isZero() ? $shown($after) : '',
            'tied'        => $tied || $holds,
        ];
    }

    /**
     * Who said a side's gap is Works' own and when, as a side tied or
     * reopened by it reads: "On Nov 19, 2026, Sam Lee said the
     * $835.25 not explained here was Works' own, documents QuickBooks
     * never had."
     *
     * @param array{gap?: string, on?: string, by?: int} $ok
     */
    private static function saidBy(array $ok, string $amount): string
    {
        $on  = isset($ok['on']) && is_string($ok['on']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ok['on']) === 1 ? FormatUtils::date($ok['on']) : '';
        $who = (int) ($ok['by'] ?? 0) > 0 ? UserSettings::displayName((int) $ok['by']) : '';

        return ($on !== '' ? 'On ' . $on . ', ' : '')
            . ($who !== '' ? $who : 'a Works Admin')
            . ' said the ' . $amount . ' not explained here was Works\' own, documents QuickBooks never had.';
    }

    // -- What Books counts that the move did not bring in

    /**
     * The receivable's side: the invoices the ledger holds on the day
     * that are no invoice of this move, the credits customers held
     * that are no credit of it, which lower the figure, and what else
     * stands on either account. The amount is what they add to the
     * books' figure together.
     *
     * @return array{amount: Money, named: list<string>, entries: bool}
     */
    private static function receivableBeyond(string $source, string $day, string $currency): array
    {
        $zero    = Money::ofMinor(0, $currency);
        $owed    = self::standing(SystemAccounts::AR, $day, $zero);
        $credits = self::standing(SystemAccounts::CUSTOMER_CREDITS, $day, $zero);
        $named   = [];

        [$invoices, $refs] = self::beyondOf($owed, Posting::SOURCE_INVOICE, self::broughtIn($source, self::LIST_INVOICES), $zero);
        if ($refs !== []) {
            $named[] = self::counted(count($refs), 'invoice', 'invoices') . ' Works held from before your start date that this move did not import, '
                . self::shown($invoices) . ': ' . self::listed($refs);
        }

        // A credit is a credit balance, so it reads below zero here.
        [$held, $heldRefs] = self::beyondOf($credits, Posting::SOURCE_CREDIT_NOTE, self::broughtIn($source, self::LIST_RECEIVABLE), $zero, true);
        if ($heldRefs !== []) {
            $named[] = self::counted(count($heldRefs), 'credit', 'credits') . ' a customer held that this move did not import, '
                . self::shown($held->negate()) . ': ' . self::listed($heldRefs);
        }

        $other = self::otherThan($owed, [Posting::SOURCE_INVOICE], $zero);
        if (!$other->isZero()) {
            $named[] = 'Entries on Accounts Receivable that no invoice posted, ' . self::shown($other);
        }

        $loose = self::otherThan($credits, [Posting::SOURCE_CREDIT_NOTE], $zero);
        if (!$loose->isZero()) {
            $named[] = 'Entries on Customer Credits that no credit note posted, ' . self::shown($loose->negate());
        }

        return [
            'amount'  => $invoices->plus($held)->plus($other)->plus($loose),
            'named'   => $named,
            'entries' => !$other->isZero() || !$loose->isZero(),
        ];
    }

    /**
     * The payable's side: the bills the ledger holds on the day that
     * are no bill of this move, the credits vendors held for the
     * business that are no credit of it, which lower the figure, and
     * what else stands on the account. A debit is above zero in what
     * stands, so each figure is turned to the side it is owed on.
     *
     * @return array{amount: Money, named: list<string>, entries: bool}
     */
    private static function payableBeyond(string $source, string $day, string $currency): array
    {
        $zero  = Money::ofMinor(0, $currency);
        $owed  = self::standing(SystemAccounts::AP, $day, $zero);
        $named = [];

        [$bills, $refs] = self::beyondOf($owed, Posting::SOURCE_BILL, self::broughtIn($source, self::LIST_BILLS), $zero);
        if ($refs !== []) {
            $named[] = self::counted(count($refs), 'bill', 'bills') . ' Works held from before your start date that this move did not import, '
                . self::shown($bills->negate()) . ': ' . self::listed($refs);
        }

        [$held, $heldRefs] = self::beyondOf($owed, Posting::SOURCE_VENDOR_CREDIT, self::broughtIn($source, self::LIST_PAYABLE), $zero, true);
        if ($heldRefs !== []) {
            $named[] = self::counted(count($heldRefs), 'credit', 'credits') . ' a vendor held for you that this move did not import, '
                . self::shown($held) . ': ' . self::listed($heldRefs);
        }

        $other = self::otherThan($owed, [Posting::SOURCE_BILL, Posting::SOURCE_VENDOR_CREDIT], $zero);
        if (!$other->isZero()) {
            $named[] = 'Entries on Accounts Payable that no bill and no vendor credit posted, ' . self::shown($other->negate());
        }

        return [
            'amount'  => $bills->plus($held)->plus($other)->negate(),
            'named'   => $named,
            'entries' => !$other->isZero(),
        ];
    }

    /**
     * What stands on one account on a day, under the document that
     * posted each line, a debit above zero. A reversal reads under
     * the document whose entry it reverses, so a document that was
     * posted and taken back by that day is here with nothing left.
     * Lines no document posted, an entry made by hand, read together
     * under no type.
     *
     * @return list<array{type: string, id: int, reference: string, party: int, net: Money}>
     */
    private static function standing(string $systemKey, string $day, Money $zero): array
    {
        $account = (new AccountRepository())->findBySystemKey($systemKey);
        if (!$account instanceof Account) {
            return [];
        }

        $held = [];

        foreach ((new LedgerQuery())->lines(self::EPOCH, $day, [(int) $account->id])['lines'] as $line) {
            $key = $line['source_type'] . ':' . $line['source_id'];

            $held[$key] ??= ['type' => $line['source_type'], 'id' => $line['source_id'], 'reference' => $line['source_reference'], 'party' => 0, 'net' => $zero];

            $held[$key]['party'] = $held[$key]['party'] ?: ($line['client_ref'] ?: $line['vendor_id']);
            $held[$key]['net']   = $held[$key]['net']->plus($line['debit'])->minus($line['credit']);
        }

        return array_values($held);
    }

    /**
     * Of what stands on an account, the documents of one kind that
     * the move did not bring in: what they come to, and each by its
     * reference.
     *
     * A credit is never edited: one that is split ends, and two stand
     * in its place that the ledger cannot trace to it. So where a
     * credit of this move has ended ($splits), another credit of the
     * same client or vendor is passed over, since it may be what is
     * left of that one.
     *
     * @param  list<array{type: string, id: int, reference: string, party: int, net: Money}> $standing
     * @param  array<int, true>                                                              $brought the ids the move brought in or matched
     * @return array{0: Money, 1: list<string>}
     */
    private static function beyondOf(array $standing, string $type, array $brought, Money $zero, bool $splits = false): array
    {
        $ended = [];
        foreach ($splits ? $standing : [] as $held) {
            if ($held['type'] === $type && isset($brought[$held['id']]) && $held['net']->isZero()) {
                $ended[$held['party']] = true;
            }
        }

        $total = $zero;
        $refs  = [];

        foreach ($standing as $held) {
            if ($held['type'] !== $type || $held['net']->isZero() || isset($brought[$held['id']]) || isset($ended[$held['party']])) {
                continue;
            }

            $total  = $total->plus($held['net']);
            $refs[] = $held['reference'] !== '' ? $held['reference'] : ucfirst(str_replace('_', ' ', $type)) . ' ' . $held['id'];
        }

        return [$total, $refs];
    }

    /**
     * What stands on an account that no document of the kinds named
     * posted: an entry made by hand, a line another kind of document
     * put there.
     *
     * @param list<array{type: string, id: int, reference: string, party: int, net: Money}> $standing
     * @param list<string>                                                                  $types
     */
    private static function otherThan(array $standing, array $types, Money $zero): Money
    {
        $sum = $zero;

        foreach ($standing as $held) {
            if (!in_array($held['type'], $types, true)) {
                $sum = $sum->plus($held['net']);
            }
        }

        return $sum;
    }

    /** @return array<int, true> the ids of the records a list of the move brought in or matched */
    private static function broughtIn(string $source, string $list): array
    {
        $ids = [];

        foreach (ImportLinks::carrying($source, $list) as $link) {
            if (!$link->isLeft() && (int) $link->target_id > 0) {
                $ids[(int) $link->target_id] = true;
            }
        }

        return $ids;
    }

    private static function counted(int $count, string $one, string $many): string
    {
        return number_format_i18n($count) . ' ' . ($count === 1 ? $one : $many);
    }

    /** The first few of a list by name, the rest counted. */
    private static function listed(array $names): string
    {
        $shown = array_slice($names, 0, self::NAMED);
        $more  = count($names) - count($shown);

        return implode(', ', $shown) . ($more > 0 ? ' and ' . number_format_i18n($more) . ' more' : '');
    }

    private static function shown(Money $money): string
    {
        return FormatUtils::currency($money->toDecimal(), AfSettings::currency());
    }

    /**
     * What the aging card of a side left out, from the record of the
     * move: the credits a person chose to leave or the site could not
     * hold, and the rows of a kind the card does not read, each with
     * the amount it wrote down.
     *
     * @return array{credits: array{count: int, amount: Money}, unread: array{count: int, amount: Money}}
     */
    private static function leftOut(string $source, string $list, string $currency): array
    {
        $out = [
            'credits' => ['count' => 0, 'amount' => Money::ofMinor(0, $currency)],
            'unread'  => ['count' => 0, 'amount' => Money::ofMinor(0, $currency)],
        ];

        foreach (ImportLinks::carrying($source, $list) as $link) {
            if (!$link->isLeft()) {
                continue;
            }

            $carried = $link->carried();
            $amount  = (string) ($carried['amount'] ?? '');
            if ($amount === '' || !is_numeric($amount)) {
                continue;
            }

            $kind                  = ($carried['why'] ?? '') === ImportLink::LEFT_UNREAD ? 'unread' : 'credits';
            $out[$kind]['count']  += 1;
            $out[$kind]['amount']  = $out[$kind]['amount']->plus(Money::fromDecimal(number_format((float) $amount, 2, '.', ''), $currency));
        }

        return $out;
    }
}
