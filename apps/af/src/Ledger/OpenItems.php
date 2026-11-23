<?php
// src/Ledger/OpenItems.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Ledger;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Data\SystemAccounts;
use TSSG\Works\Af\Database\Tables\JournalEntryTable;
use TSSG\Works\Af\Database\Tables\JournalLineTable;
use TSSG\Works\Af\Database\Tables\PostingTable;
use TSSG\Works\Af\Model\Account;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\Posting;
use TSSG\Works\Af\Repository\AccountRepository;
use TSSG\Works\Af\Repository\BillRepository;
use TSSG\Works\Af\Repository\ClientAliasRepository;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\Money;

/**
 * The receivable and payable lines read by the document each names
 * (modules/reports.md 3 and 5): the one read-side class beside
 * LedgerQuery that holds SQL. Two readers stand on it.
 *
 * An aging asks asOf(): the lines of one account through a day, by
 * document, with what is left on each. That is the journal as it
 * stands for the day, reversals and all, so the rows total the
 * account's balance on that day.
 *
 * The cash view (Reports\CashBasis) asks the rest. It needs to know
 * what each line is to its document, which the query works out from
 * the posting row behind the line's entry. A line in the entry that
 * stands for its own document is its booked amount, or a settlement
 * made inside that entry. A line in an entry an earlier revision of
 * its document posted, or in the reversal of one, counts for nothing.
 * A line in another document's standing entry is a balance that
 * document carries. Every other line settled the document, or took a
 * settlement back: a payment, a credit, a refund.
 *
 * Every figure leaves in minor units or as Money, on the side the
 * account grows on: a receivable's booked amount and a payable's are
 * both above zero, and a settlement above zero lowers what is owed.
 */
final class OpenItems
{
    public const RECEIVABLE = 'receivable';
    public const PAYABLE    = 'payable';

    public const SIDES = [self::RECEIVABLE, self::PAYABLE];

    /** The sources whose own entry books an open leg, which the cash view reads through what settled them. */
    public const DOCUMENT_TYPES = [Posting::SOURCE_INVOICE, Posting::SOURCE_BILL, Posting::SOURCE_EXPENSE];

    /** How many document ids one query names. */
    private const CHUNK = 400;

    /** How many of the lines that name no document an aging lists before it sums the rest. */
    public const LOOSE_LINES = 20;

    private \wpdb $db;
    private string $currency;

    /** @var array<string, int> side => the open account's id, 0 before the chart is set up */
    private array $accountIds = [];

    public function __construct()
    {
        global $wpdb;

        $this->db       = $wpdb;
        $this->currency = Settings::string(SettingKeys::DEFAULT_CURRENCY, 'USD');
    }

    /** The key a document goes by between this class and the cash view: 'invoice:12'. */
    public static function key(string $docType, int $docId): string
    {
        return $docType . ':' . $docId;
    }

    /** Accounts Receivable's or Accounts Payable's id; 0 before the chart is set up. */
    public function accountId(string $side): int
    {
        if (!isset($this->accountIds[$side])) {
            $account                 = (new AccountRepository())->findBySystemKey($side === self::PAYABLE ? SystemAccounts::AP : SystemAccounts::AR);
            $this->accountIds[$side] = $account instanceof Account ? (int) $account->id : 0;
        }

        return $this->accountIds[$side];
    }

    // -- The aging

    /**
     * What is left on each document on a day, and the lines that name
     * none by client or vendor, each a row with a balance other than
     * nothing. A merged client's rows read under the client that
     * survives it.
     *
     * @return list<OpenItem>
     */
    public function asOf(string $side, string $date): array
    {
        $account = $this->accountId($side);
        if ($account <= 0) {
            return [];
        }

        $party = $this->partyColumn($side);
        $rows  = $this->db->get_results(
            $this->db->prepare(
                'SELECT COALESCE(l.doc_type, %s) AS doc_type, COALESCE(l.doc_id, 0) AS doc_id,
                        CASE WHEN l.doc_id IS NULL THEN COALESCE(' . $party . ', 0) ELSE 0 END AS loose_party,
                        MAX(COALESCE(' . $party . ', 0)) AS party,
                        COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 WHERE l.account_id = %d AND e.entry_date <= %s
                 GROUP BY COALESCE(l.doc_type, %s), COALESCE(l.doc_id, 0),
                          CASE WHEN l.doc_id IS NULL THEN COALESCE(' . $party . ', 0) ELSE 0 END
                 HAVING COALESCE(SUM(l.debit), 0) <> COALESCE(SUM(l.credit), 0)',
                '',
                JournalLineTable::tableName(),
                JournalEntryTable::tableName(),
                $account,
                $date,
                ''
            ),
            ARRAY_A
        ) ?: [];

        $docs = [];
        foreach ($rows as $row) {
            if ((int) $row['doc_id'] > 0) {
                $docs[] = [(string) $row['doc_type'], (int) $row['doc_id']];
            }
        }

        $meta     = $this->postingMeta($docs);
        $survivor = $side === self::RECEIVABLE ? (new ClientAliasRepository())->survivors() : [];
        $items    = [];

        foreach ($rows as $row) {
            $debit   = Money::fromDecimal((string) $row['debit'], $this->currency);
            $credit  = Money::fromDecimal((string) $row['credit'], $this->currency);
            $docType = (string) $row['doc_type'];
            $docId   = (int) $row['doc_id'];
            $partyId = (int) $row['party'];
            $about   = $meta[self::key($docType, $docId)] ?? null;

            $items[] = new OpenItem(
                $docId > 0 ? $docType : '',
                $docId,
                (string) ($about['reference'] ?? ''),
                $about['document_date'] ?? null,
                $about['due_date'] ?? null,
                $survivor[$partyId] ?? $partyId,
                $side === self::RECEIVABLE ? $debit->minus($credit) : $credit->minus($debit)
            );
        }

        return $items;
    }

    /**
     * The lines of the open account through a day that name no
     * document, each as it was posted: an entry made by hand, a
     * statement line put on the account, a leg whose document the
     * ledger could not name. A line of an entry reversed by that day,
     * and of the reversal, is left out, since the pair sums to
     * nothing. Oldest first and at most $limit of them, every one
     * when it is null, beside the count and the sum of them all. The
     * amount is on the account's own side, as an OpenItem's balance
     * is.
     *
     * @return array{count: int, total: Money, lines: list<array{entry_id: int, reference: string, date: string, text: string, amount: Money}>}
     */
    public function looseLines(string $side, string $date, ?int $limit = self::LOOSE_LINES): array
    {
        $zero    = Money::ofMinor(0, $this->currency);
        $account = $this->accountId($side);
        if ($account <= 0) {
            return ['count' => 0, 'total' => $zero, 'lines' => []];
        }

        $from = 'FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 LEFT JOIN %i r ON r.reverses_id = e.id AND r.entry_date <= %s
                 WHERE l.account_id = %d AND (l.doc_id IS NULL OR l.doc_id = 0)
                   AND e.entry_date <= %s AND e.reverses_id IS NULL AND r.id IS NULL';
        $bind = [JournalLineTable::tableName(), JournalEntryTable::tableName(), JournalEntryTable::tableName(), $date, $account, $date];

        $sum = $this->db->get_row(
            $this->db->prepare('SELECT COUNT(*) AS line_count, COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit ' . $from, ...$bind),
            ARRAY_A
        ) ?: ['line_count' => 0, 'debit' => '0', 'credit' => '0'];

        $count = (int) $sum['line_count'];
        if ($count === 0) {
            return ['count' => 0, 'total' => $zero, 'lines' => []];
        }

        $rows = $this->db->get_results(
            $this->db->prepare(
                'SELECT l.entry_id, e.reference, e.entry_date, e.memo, l.description, l.debit, l.credit ' . $from . '
                 ORDER BY e.entry_date ASC, e.id ASC, l.id ASC
                 LIMIT %d',
                ...array_merge($bind, [$limit === null ? $count : max(1, $limit)])
            ),
            ARRAY_A
        ) ?: [];

        $onSide = fn(string $debit, string $credit): Money => $side === self::RECEIVABLE
            ? Money::fromDecimal($debit, $this->currency)->minus(Money::fromDecimal($credit, $this->currency))
            : Money::fromDecimal($credit, $this->currency)->minus(Money::fromDecimal($debit, $this->currency));

        $lines = [];
        foreach ($rows as $row) {
            $text    = trim((string) ($row['description'] ?? ''));
            $lines[] = [
                'entry_id'  => (int) $row['entry_id'],
                'reference' => (string) ($row['reference'] ?? ''),
                'date'      => (string) $row['entry_date'],
                'text'      => $text !== '' ? $text : trim((string) ($row['memo'] ?? '')),
                'amount'    => $onSide((string) $row['debit'], (string) $row['credit']),
            ];
        }

        return ['count' => $count, 'total' => $onSide((string) $sum['debit'], (string) $sum['credit']), 'lines' => $lines];
    }

    /**
     * The reference and the two dates each document's latest posting
     * row keeps.
     *
     * @param  list<array{0: string, 1: int}> $docs
     * @return array<string, array{reference: string, document_date: ?string, due_date: ?string}>
     */
    private function postingMeta(array $docs): array
    {
        $out = [];

        foreach ($this->chunks($docs) as $type => $chunks) {
            foreach ($chunks as $ids) {
                $in   = implode(', ', array_fill(0, count($ids), '%d'));
                $rows = $this->db->get_results(
                    $this->db->prepare(
                        'SELECT p.source_id, p.reference, p.document_date, p.due_date
                         FROM %i p
                         INNER JOIN (
                             SELECT MAX(id) AS id FROM %i
                             WHERE journal_id IS NOT NULL AND source_type = %s AND source_id IN (' . $in . ')
                             GROUP BY source_id
                         ) latest ON latest.id = p.id',
                        ...array_merge([PostingTable::tableName(), PostingTable::tableName(), $type], $ids)
                    ),
                    ARRAY_A
                ) ?: [];

                foreach ($rows as $row) {
                    $out[self::key($type, (int) $row['source_id'])] = [
                        'reference'     => (string) ($row['reference'] ?? ''),
                        'document_date' => $row['document_date'] === null ? null : (string) $row['document_date'],
                        'due_date'      => $row['due_date'] === null ? null : (string) $row['due_date'],
                    ];
                }
            }
        }

        return $out;
    }

    // -- What the cash view asks

    /**
     * The documents a day leaves unfinished: every one whose
     * settlements through the day are not exactly what its standing
     * entry booked, every one a later document carries, and every one
     * whose standing entry is dated after the day. All the others
     * have counted each of their lines in full by then, which is why
     * the cash view can leave them alone. A bill from before the
     * Books start date is here whether it is finished or not: its
     * entry holds no cost line to count, so ownTotals() leaves it out
     * and the view reads it through what settled it
     * (modules/setup.md 5, The cash view). Each as position() answers.
     *
     * @return array<string, array<string, mixed>> by key()
     */
    public function unsettled(string $side, string $through): array
    {
        [$legs, $params] = $this->legs($side, '', []);

        $rows = $this->db->get_results(
            $this->db->prepare(
                'SELECT ' . self::POSITION_COLUMNS . ',
                        COALESCE(SUM(CASE WHEN legs.role = %s AND legs.entry_date <= %s THEN legs.settle - legs.booked ELSE 0 END), 0) AS settled_through
                 FROM (' . $legs . ') legs
                 GROUP BY legs.doc_type, legs.doc_id
                 HAVING own_booked - own_settled <> settled_through OR is_carried = 1 OR own_entry_date > %s
                     OR (own_opening = 1 AND legs.doc_type = %s)',
                ...array_merge(['own', 'own', 'own', 'own', 'own', 'own', 'carried', 'settle', $through], $params, [$through, Posting::SOURCE_BILL])
            ),
            ARRAY_A
        ) ?: [];

        return $this->positionsFrom($rows);
    }

    /**
     * The documents a window touches: every one a line settled, or
     * took a settlement back from, on a day inside it, and every one
     * whose standing entry is dated inside it.
     *
     * @return list<string> key()s
     */
    public function active(string $side, string $from, string $to): array
    {
        [$legs, $params] = $this->legs($side, '', []);

        $rows = $this->db->get_results(
            $this->db->prepare(
                'SELECT DISTINCT legs.doc_type, legs.doc_id
                 FROM (' . $legs . ') legs
                 WHERE legs.role IN (%s, %s) AND legs.entry_date BETWEEN %s AND %s',
                ...array_merge($params, ['settle', 'own', $from, $to])
            ),
            ARRAY_A
        ) ?: [];

        return array_map(static fn(array $row): string => self::key((string) $row['doc_type'], (int) $row['doc_id']), $rows);
    }

    /**
     * Where each document stands: what its standing entry booked for
     * it and settled inside itself, that entry's id and date, whether
     * it is an opening receivable, the client or vendor, and whether
     * a later document carries it. A document nothing stands for
     * answers zeros and no entry.
     *
     * @param  list<string> $keys
     * @return array<string, array<string, mixed>> by key()
     */
    public function positions(string $side, array $keys): array
    {
        $out = [];

        foreach ($this->filters($keys) as [$filter, $filterParams]) {
            [$legs, $params] = $this->legs($side, $filter, $filterParams);

            $rows = $this->db->get_results(
                $this->db->prepare(
                    'SELECT ' . self::POSITION_COLUMNS . '
                     FROM (' . $legs . ') legs
                     GROUP BY legs.doc_type, legs.doc_id',
                    ...array_merge(['own', 'own', 'own', 'own', 'own', 'own', 'carried'], $params)
                ),
                ARRAY_A
            ) ?: [];

            $out += $this->positionsFrom($rows);
        }

        return $out;
    }

    /**
     * What settled each document, by day and by client or vendor,
     * through every day there is: above zero settles, below zero
     * takes a settlement back. Lines inside a document's own entries
     * and balances another document carries are not here.
     *
     * @param  list<string> $keys
     * @return array<string, list<array{0: string, 1: int, 2: int}>> key() => [date, minor units, client or vendor], oldest first
     */
    public function settlements(string $side, array $keys): array
    {
        $out = [];

        foreach ($this->filters($keys) as [$filter, $filterParams]) {
            [$legs, $params] = $this->legs($side, $filter, $filterParams);

            $rows = $this->db->get_results(
                $this->db->prepare(
                    'SELECT legs.doc_type, legs.doc_id, legs.entry_date, legs.party,
                            COALESCE(SUM(legs.settle), 0) AS settle, COALESCE(SUM(legs.booked), 0) AS booked
                     FROM (' . $legs . ') legs
                     WHERE legs.role = %s
                     GROUP BY legs.doc_type, legs.doc_id, legs.entry_date, legs.party
                     ORDER BY legs.entry_date ASC',
                    ...array_merge($params, ['settle'])
                ),
                ARRAY_A
            ) ?: [];

            foreach ($rows as $row) {
                $amount = $this->minor((string) $row['settle']) - $this->minor((string) $row['booked']);
                if ($amount !== 0) {
                    $out[self::key((string) $row['doc_type'], (int) $row['doc_id'])][] = [(string) $row['entry_date'], $amount, (int) $row['party']];
                }
            }
        }

        return $out;
    }

    /**
     * The balances other documents carry of each document: the
     * carrying document, the day its standing entry is dated, the
     * amount and the client or vendor.
     *
     * @param  list<string> $keys
     * @return array<string, list<array{0: string, 1: string, 2: int, 3: int}>> key() => [carrier's key(), date, minor units, client or vendor]
     */
    public function carriers(string $side, array $keys): array
    {
        $out = [];

        foreach ($this->filters($keys) as [$filter, $filterParams]) {
            [$legs, $params] = $this->legs($side, $filter, $filterParams);

            $rows = $this->db->get_results(
                $this->db->prepare(
                    'SELECT legs.doc_type, legs.doc_id, legs.holder_type, legs.holder_id, legs.entry_date, legs.party,
                            COALESCE(SUM(legs.settle), 0) AS settle, COALESCE(SUM(legs.booked), 0) AS booked
                     FROM (' . $legs . ') legs
                     WHERE legs.role = %s
                     GROUP BY legs.doc_type, legs.doc_id, legs.holder_type, legs.holder_id, legs.entry_date, legs.party',
                    ...array_merge($params, ['carried'])
                ),
                ARRAY_A
            ) ?: [];

            foreach ($rows as $row) {
                $amount = $this->minor((string) $row['settle']) - $this->minor((string) $row['booked']);
                if ($amount !== 0) {
                    $out[self::key((string) $row['doc_type'], (int) $row['doc_id'])][] = [
                        self::key((string) $row['holder_type'], (int) $row['holder_id']),
                        (string) $row['entry_date'],
                        $amount,
                        (int) $row['party'],
                    ];
                }
            }
        }

        return $out;
    }

    /**
     * Every line of the entries given, in the order they were
     * written: the account, debits less credits in minor units, the
     * dimensions, the title a movement splits by (the description
     * of a line that names no item) and the document the line names,
     * if any.
     *
     * @param  list<int> $entryIds
     * @return array<int, list<array<string, mixed>>> entry id => its lines
     */
    public function entryLines(array $entryIds): array
    {
        $entryIds = array_values(array_unique(array_filter(array_map('intval', $entryIds), static fn(int $id): bool => $id > 0)));
        $out      = [];

        foreach (array_chunk($entryIds, self::CHUNK) as $ids) {
            $rows = $this->db->get_results(
                $this->db->prepare(
                    'SELECT l.entry_id, l.account_id, l.debit, l.credit, l.client_ref, l.job_ref, l.item_ref,
                            l.vendor_id, l.tax_component_id, l.doc_type, l.doc_id, ' . LedgerQuery::TITLE_EXPRESSION . ' AS title
                     FROM %i l
                     WHERE l.entry_id IN (' . implode(', ', array_fill(0, count($ids), '%d')) . ')
                     ORDER BY l.entry_id ASC, l.sort_order ASC, l.id ASC',
                    ...array_merge([JournalLineTable::tableName()], $ids)
                ),
                ARRAY_A
            ) ?: [];

            foreach ($rows as $row) {
                $out[(int) $row['entry_id']][] = [
                    'account_id' => (int) $row['account_id'],
                    'net'        => $this->minor((string) $row['debit']) - $this->minor((string) $row['credit']),
                    'client'     => (int) ($row['client_ref'] ?? 0),
                    'job'        => (int) ($row['job_ref'] ?? 0),
                    'item'       => (int) ($row['item_ref'] ?? 0),
                    'vendor'     => (int) ($row['vendor_id'] ?? 0),
                    'tax_part'   => (int) ($row['tax_component_id'] ?? 0),
                    'title'      => (string) ($row['title'] ?? ''),
                    'doc_type'   => (string) ($row['doc_type'] ?? ''),
                    'doc_id'     => (int) ($row['doc_id'] ?? 0),
                ];
            }
        }

        return $out;
    }

    /**
     * Every line of every document's standing entry but the lines on
     * the two open accounts that name a document, summed by account:
     * what all the documents of the books earned and cost, on either
     * side, whatever has settled them. An opening receivable's lines
     * come apart from the rest, since the cash view reads its equity
     * line as income. An opening bill's are left out altogether: its
     * one equity line stands for cost lines the entry does not hold,
     * which the view reads from the bill as each payment settles it
     * (openingBillLines()).
     *
     * @return list<array{account_id: int, opening: bool, net: int}> net in minor units, debits less credits
     */
    public function ownTotals(): array
    {
        $lines   = JournalLineTable::tableName();
        $entries = JournalEntryTable::tableName();

        $rows = $this->db->get_results(
            $this->db->prepare(
                'SELECT l.account_id, CASE WHEN LEFT(p.revision, %d) = %s THEN 1 ELSE 0 END AS opening,
                        COALESCE(SUM(l.debit), 0) AS debit, COALESCE(SUM(l.credit), 0) AS credit
                 FROM %i l
                 INNER JOIN %i e ON e.id = l.entry_id
                 INNER JOIN %i p ON p.journal_id = e.id
                 LEFT JOIN %i rv ON rv.reverses_id = e.id
                 WHERE e.reverses_id IS NULL AND rv.id IS NULL
                   AND p.source_type IN (%s, %s, %s)
                   AND NOT (p.source_type = %s AND LEFT(p.revision, %d) = %s)
                   AND EXISTS (SELECT 1 FROM %i o WHERE o.entry_id = e.id AND o.doc_type = p.source_type AND o.doc_id = p.source_id)
                   AND NOT (l.account_id IN (%d, %d) AND l.doc_id IS NOT NULL)
                 GROUP BY l.account_id, CASE WHEN LEFT(p.revision, %d) = %s THEN 1 ELSE 0 END',
                strlen(Posting::OPENING_PREFIX),
                Posting::OPENING_PREFIX,
                $lines,
                $entries,
                PostingTable::tableName(),
                $entries,
                Posting::SOURCE_INVOICE,
                Posting::SOURCE_BILL,
                Posting::SOURCE_EXPENSE,
                Posting::SOURCE_BILL,
                strlen(Posting::OPENING_PREFIX),
                Posting::OPENING_PREFIX,
                $lines,
                $this->accountId(self::RECEIVABLE),
                $this->accountId(self::PAYABLE),
                strlen(Posting::OPENING_PREFIX),
                Posting::OPENING_PREFIX
            ),
            ARRAY_A
        ) ?: [];

        return array_map(fn(array $row): array => [
            'account_id' => (int) $row['account_id'],
            'opening'    => (int) $row['opening'] === 1,
            'net'        => $this->minor((string) $row['debit']) - $this->minor((string) $row['credit']),
        ], $rows);
    }

    /**
     * The cost lines of the bills given, each in entryLines()' shape:
     * what an opening bill's entry would have debited had the bill
     * been dated inside the books (DocumentMapper::costLines()), on
     * each line's own account with its client, job and vendor. The
     * cash view puts them where the entry's one equity line stands. A
     * bill that is gone, a draft or without a line answers nothing,
     * and the view then reads the entry as it was posted.
     *
     * @param  list<int> $billIds
     * @return array<int, list<array<string, mixed>>> bill id => its lines
     */
    public function openingBillLines(array $billIds): array
    {
        $mapper = new DocumentMapper();
        $out    = [];

        foreach ((new BillRepository())->findByIds($billIds) as $bill) {
            if (!$bill instanceof Bill || $bill->isDraft()) {
                continue;
            }

            foreach ($mapper->costLines($bill) as $line) {
                $out[(int) $bill->id][] = [
                    'account_id' => $line->accountId,
                    'net'        => $line->amount()->minor(),
                    'client'     => (int) ($line->clientRef ?? 0),
                    'job'        => (int) ($line->jobRef ?? 0),
                    'item'       => 0,
                    'vendor'     => (int) ($line->vendorId ?? 0),
                    'tax_part'   => 0,
                    'title'      => (string) ($line->description ?? ''),
                    'doc_type'   => '',
                    'doc_id'     => 0,
                ];
            }
        }

        return $out;
    }

    // -- The legs and what each is to its document

    /** The grouped columns unsettled() and positions() share; each bound value is a role. */
    private const POSITION_COLUMNS = 'legs.doc_type, legs.doc_id,
        COALESCE(SUM(CASE WHEN legs.role = %s THEN legs.booked ELSE 0 END), 0) AS own_booked,
        COALESCE(SUM(CASE WHEN legs.role = %s THEN legs.settle ELSE 0 END), 0) AS own_settled,
        MAX(CASE WHEN legs.role = %s THEN legs.entry_id END) AS own_entry_id,
        MAX(CASE WHEN legs.role = %s THEN legs.entry_date END) AS own_entry_date,
        MAX(CASE WHEN legs.role = %s THEN legs.opening ELSE 0 END) AS own_opening,
        MAX(CASE WHEN legs.role = %s THEN legs.party ELSE 0 END) AS own_party,
        MAX(CASE WHEN legs.role = %s THEN 1 ELSE 0 END) AS is_carried';

    /**
     * Every line of one side that names a document, with what it is
     * to that document: own (in the entry that stands for it), dead
     * (in an entry an earlier revision posted, a reversal, or a
     * carrying entry that no longer stands), carried (in another
     * document's standing entry) or settle. booked and settle are
     * the line's two sides, named for what each does to the document.
     *
     * @param  list<int|string> $filterParams
     * @return array{0: string, 1: list<int|string>} the SELECT, for a derived table, and its values
     */
    private function legs(string $side, string $filter, array $filterParams): array
    {
        $lines   = JournalLineTable::tableName();
        $entries = JournalEntryTable::tableName();
        $booked  = $side === self::RECEIVABLE ? 'l.debit' : 'l.credit';
        $settle  = $side === self::RECEIVABLE ? 'l.credit' : 'l.debit';
        $own     = '(q.id IS NOT NULL AND q.source_type = l.doc_type AND q.source_id = l.doc_id)';
        $stands  = '(e.reverses_id IS NULL AND rv.id IS NULL)';

        $sql = 'SELECT l.doc_type, l.doc_id, ' . $booked . ' AS booked, ' . $settle . ' AS settle,
                       COALESCE(' . $this->partyColumn($side) . ', 0) AS party,
                       e.id AS entry_id, e.entry_date,
                       CASE WHEN LEFT(q.revision, %d) = %s THEN 1 ELSE 0 END AS opening,
                       q.source_type AS holder_type, q.source_id AS holder_id,
                       CASE
                           WHEN ' . $own . ' THEN (CASE WHEN ' . $stands . ' THEN %s ELSE %s END)
                           WHEN q.id IS NOT NULL AND q.source_type IN (%s, %s, %s) AND EXISTS (
                                    SELECT 1 FROM %i o
                                    WHERE o.entry_id = e.id AND o.doc_type = q.source_type AND o.doc_id = q.source_id
                                ) THEN (CASE WHEN ' . $stands . ' THEN %s ELSE %s END)
                           ELSE %s
                       END AS role
                FROM %i l
                INNER JOIN %i e ON e.id = l.entry_id
                LEFT JOIN %i q ON q.journal_id = COALESCE(e.reverses_id, e.id)
                LEFT JOIN %i rv ON rv.reverses_id = e.id
                WHERE l.account_id = %d AND l.doc_id IS NOT NULL' . $filter;

        $params = array_merge(
            [
                strlen(Posting::OPENING_PREFIX),
                Posting::OPENING_PREFIX,
                'own',
                'dead',
                Posting::SOURCE_INVOICE,
                Posting::SOURCE_BILL,
                Posting::SOURCE_EXPENSE,
                $lines,
                'carried',
                'dead',
                'settle',
                $lines,
                $entries,
                PostingTable::tableName(),
                $entries,
                $this->accountId($side),
            ],
            $filterParams
        );

        return [$sql, $params];
    }

    /**
     * The condition that narrows legs() to the documents given, one
     * for each chunk of them.
     *
     * @param  list<string> $keys
     * @return list<array{0: string, 1: list<int|string>}>
     */
    private function filters(array $keys): array
    {
        $docs = [];
        foreach (array_unique($keys) as $key) {
            [$type, $id] = array_pad(explode(':', (string) $key, 2), 2, '0');
            if ($type !== '' && (int) $id > 0) {
                $docs[] = [$type, (int) $id];
            }
        }

        $out = [];
        foreach ($this->chunks($docs) as $type => $chunks) {
            foreach ($chunks as $ids) {
                $out[] = [
                    ' AND l.doc_type = %s AND l.doc_id IN (' . implode(', ', array_fill(0, count($ids), '%d')) . ')',
                    array_merge([$type], $ids),
                ];
            }
        }

        return $out;
    }

    /**
     * @param  list<array{0: string, 1: int}> $docs
     * @return array<string, list<list<int>>> type => chunks of ids
     */
    private function chunks(array $docs): array
    {
        $byType = [];
        foreach ($docs as [$type, $id]) {
            $byType[$type][$id] = $id;
        }

        return array_map(static fn(array $ids): array => array_chunk(array_values($ids), self::CHUNK), $byType);
    }

    /**
     * @param  list<array<string, mixed>> $rows
     * @return array<string, array<string, mixed>>
     */
    private function positionsFrom(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $out[self::key((string) $row['doc_type'], (int) $row['doc_id'])] = [
                'booked'     => $this->minor((string) $row['own_booked']),
                'in_entry'   => $this->minor((string) $row['own_settled']),
                'entry_id'   => $row['own_entry_id'] === null ? null : (int) $row['own_entry_id'],
                'entry_date' => $row['own_entry_date'] === null ? null : (string) $row['own_entry_date'],
                'opening'    => (int) $row['own_opening'] === 1,
                'party'      => (int) $row['own_party'],
                'carried'    => (int) $row['is_carried'] === 1,
            ];
        }

        return $out;
    }

    private function partyColumn(string $side): string
    {
        return $side === self::RECEIVABLE ? 'l.client_ref' : 'l.vendor_id';
    }

    private function minor(string $decimal): int
    {
        return Money::fromDecimal($decimal === '' ? '0' : $decimal, $this->currency)->minor();
    }
}
