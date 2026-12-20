<?php
// src/Repository/VendorRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal names the vendor and the counts it carries and is thrown to
// code, caught by the dispatch envelope or logged; none is written into
// HTML.

use TSSG\Works\Af\Database\Tables\BillPaymentAllocationTable;
use TSSG\Works\Af\Database\Tables\BillPaymentTable;
use TSSG\Works\Af\Database\Tables\BillTable;
use TSSG\Works\Af\Database\Tables\ExpenseTable;
use TSSG\Works\Af\Database\Tables\JournalLineTable;
use TSSG\Works\Af\Database\Tables\VendorAliasTable;
use TSSG\Works\Af\Database\Tables\VendorCreditTable;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\Bill;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Af\Model\VendorCredit;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;
use TSSG\Works\Repository\SearchJoin;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\Pagination\SortCriteria;

/**
 * Vendors (modules/vendors.md 3). The paginated reads, which the
 * Vendors list and its counts come from, list live vendors unless the
 * archived filter (has_archived_at, the chart's Live / Archived
 * toggle) asks for the archived ones, on top of the All and Trash
 * views every CRM list has; drafts stay out of every read but find().
 * The list's search reaches the aliases through a SearchJoin, and
 * its balance filter (owed) is the Balance column's own arithmetic in
 * SQL, so the filter and the figure agree; neither is a column, so
 * both are read off the collection before it expands.
 * softDelete() throws the deleteRefusal() sentence, so a vendor any
 * bill, payment, credit, expense or journal line names archives
 * rather than trashes whoever asks; restore() and hardDelete() are
 * core's, the latter purging an unnamed draft through the cleanup.
 */
final class VendorRepository extends AbstractRepository
{
    protected string $table = 'tssg_af_vendors';
    protected ?string $modelClass = Vendor::class;

    // -- The list's reads

    public function findPaginated(
        FilterCollection $filters,
        SortCriteria $sort,
        int $perPage,
        int $page,
        string $viewMode = 'default'
    ): array {
        $query = $this->listQuery($filters, $viewMode, $sort);

        $query->sort($this->declaredSort($sort))
              ->paginate($perPage, $page);

        return $this->execute($query);
    }

    public function countFiltered(FilterCollection $filters, string $viewMode = 'default'): int
    {
        return $this->executeCount($this->listQuery($filters, $viewMode, null));
    }

    /**
     * The list's query: the view's scope, the Live / Archived switch,
     * the balance filter, the column filters and the search, which
     * orders the page by relevance.
     */
    private function listQuery(FilterCollection $filters, string $viewMode, ?SortCriteria $sort): QueryBuilder
    {
        $showArchived = $filters->has('has_archived_at');
        $owed         = (string) $filters->getValue('owed', '') === '1';
        $expanded     = $filters->expand($this->modelClass);
        $expanded->remove('owed');

        $query = $this->query();
        $this->scopeForViewMode($query, $viewMode);

        if (!$showArchived) {
            $query->where('archived_at IS NULL');
        }
        if ($owed) {
            $this->whereOwed($query);
        }

        $query->filters($expanded);

        if ($expanded->has('search')) {
            $ids = $this->getSearchOrderedIds((string) $expanded->getValue('search'), $sort);
            $ids = array_values(array_unique(array_map('intval', $ids)));
            $query->withOrderedIds($ids === [] ? [-1] : $ids);
        }

        return $query;
    }

    /**
     * The Balance column in SQL: the open bills' balance due less the
     * payments' unapplied remainder and the available credits, above
     * nothing (VendorBalance::of()). The alias join lives in the
     * search alone, so the vendor row is the bare table here.
     */
    private function whereOwed(QueryBuilder $query): void
    {
        $query->wherePrepared(
            '((SELECT COALESCE(SUM(b.balance_due), 0) FROM %i b
                WHERE b.vendor_id = %i.id AND b.draft = 0 AND b.deleted_at IS NULL AND b.status IN (%s, %s))
              - (SELECT COALESCE(SUM(p.amount - (SELECT COALESCE(SUM(a.amount), 0) FROM %i a WHERE a.payment_id = p.id)), 0) FROM %i p
                WHERE p.vendor_id = %i.id AND p.voided_at IS NULL)
              - (SELECT COALESCE(SUM(c.amount), 0) FROM %i c
                WHERE c.vendor_id = %i.id AND c.status = %s AND c.voided_at IS NULL)) > 0',
            BillTable::tableName(),
            $this->table,
            Bill::STATUS_OPEN,
            Bill::STATUS_PARTIAL,
            BillPaymentAllocationTable::tableName(),
            BillPaymentTable::tableName(),
            $this->table,
            VendorCreditTable::tableName(),
            $this->table,
            VendorCredit::STATUS_AVAILABLE
        );
    }

    /**
     * Archived vendors marked 1099 contractor, named and untrashed, by
     * name: the 1099 list reads them beside the live ones, since a
     * contractor archived during a year was still paid in it
     * (modules/taxes.md 5, the owner's decision of 10 November 2026).
     *
     * @return Vendor[]
     */
    public function findArchivedContractors(): array
    {
        return $this->execute(
            $this->query()
                ->excludeDrafts()
                ->excludeDeleted()
                ->where('archived_at IS NOT NULL')
                ->where('user_id IS NULL')
                ->filter('is_1099', 1)
                ->sortBy('name', 'ASC')
        );
    }

    /** The Live / Archived toggle's counts: named, untrashed vendors on each side. */
    public function countLive(): int
    {
        return $this->executeCount(
            $this->query()->excludeDrafts()->excludeDeleted()->where('archived_at IS NULL')
        );
    }

    public function countArchived(): int
    {
        return $this->executeCount(
            $this->query()->excludeDrafts()->excludeDeleted()->where('archived_at IS NOT NULL')
        );
    }

    /** Name, contact name and email on the row, and every alias the vendor is known as (modules/vendors.md 4). */
    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['name', 'contact_name', 'email'],
            joins: [
                new SearchJoin('LEFT JOIN %i va ON va.vendor_id = t.id', VendorAliasTable::tableName(), ['va.pattern']),
            ],
            dateFields: ['created_at', 'updated_at'],
            defaultSortField: 'name',
            defaultSortDirection: 'ASC',
        );
    }

    // -- Lookups

    /**
     * Every named, untrashed vendor by name, archived ones included
     * since history names them: the Expenses and Bills filters'
     * vendor list.
     *
     * @return array<int, string> vendor id => name
     */
    public function options(): array
    {
        $options = [];
        foreach ($this->execute($this->query()->excludeDrafts()->excludeDeleted()->sortBy('name', 'ASC')) as $vendor) {
            $options[(int) $vendor->id] = $vendor->displayTitle() . ($vendor->isArchived() ? ' (archived)' : '');
        }

        return $options;
    }

    /**
     * Every named, untrashed vendor that is no team member, live ones
     * first: what the move's Vendors card reads to tell whether a row
     * is a vendor Works already has. An archived vendor is among
     * them, since its name is still its own.
     *
     * @return array<int, string> vendor id => name
     */
    public function names(): array
    {
        $live     = [];
        $archived = [];

        foreach ($this->execute($this->query()->excludeDrafts()->excludeDeleted()->where('user_id IS NULL')->sortBy('id', 'ASC')) as $vendor) {
            if ($vendor->isArchived()) {
                $archived[(int) $vendor->id] = (string) $vendor->name;
            } else {
                $live[(int) $vendor->id] = (string) $vendor->name;
            }
        }

        return $live + $archived;
    }

    /** The staff vendor of a team member, or null while none has been created. */
    public function findByUserId(int $userId): ?Vendor
    {
        return $userId > 0 ? $this->findOneBy('user_id', $userId) : null;
    }

    /**
     * Named, untrashed, unarchived vendors by name; staff vendors
     * only when asked, since a bill or an expense is never addressed
     * to a team member (modules/vendors.md 15, question 6).
     *
     * @return Vendor[]
     */
    public function findLive(bool $includeStaff = false): array
    {
        $query = $this->query()
            ->excludeDrafts()
            ->excludeDeleted()
            ->where('archived_at IS NULL')
            ->sortBy('name', 'ASC');

        if (!$includeStaff) {
            $query->where('user_id IS NULL');
        }

        return $this->execute($query);
    }

    /**
     * Live vendors whose name or contact name carries the term, for
     * the picker's remote list; the resolver adds the alias hits.
     *
     * @return Vendor[]
     */
    public function searchLive(string $term, int $limit, bool $includeStaff = false): array
    {
        $like  = '%' . $this->db->esc_like(trim($term)) . '%';
        $query = $this->query()
            ->excludeDrafts()
            ->excludeDeleted()
            ->where('archived_at IS NULL')
            ->wherePrepared('(name LIKE %s OR contact_name LIKE %s)', $like, $like)
            ->sortBy('name', 'ASC')
            ->limit(max(1, $limit));

        if (!$includeStaff) {
            $query->where('user_id IS NULL');
        }

        return $this->execute($query);
    }

    /**
     * How many rows name the vendor, by kind, trashed and voided ones
     * included since they are history: what deleteRefusal() counts
     * (modules/vendors.md 3).
     *
     * @return array{bills: int, payments: int, credits: int, expenses: int, lines: int}
     */
    public function countsNaming(int $vendorId): array
    {
        $tables = [
            'bills'    => BillTable::tableName(),
            'payments' => BillPaymentTable::tableName(),
            'credits'  => VendorCreditTable::tableName(),
            'expenses' => ExpenseTable::tableName(),
            'lines'    => JournalLineTable::tableName(),
        ];

        $counts = [];
        foreach ($tables as $key => $table) {
            $counts[$key] = (int) $this->db->get_var(
                $this->db->prepare('SELECT COUNT(*) FROM %i WHERE vendor_id = %d', $table, $vendorId)
            );
        }

        return $counts;
    }

    // -- Mail's reads (Mail\VendorParties)

    /**
     * The named, untrashed vendors kept at these addresses, live ones
     * first: whose an arriving email's address is. An archived vendor
     * is among them, still someone the business knows; a team
     * member's own vendor is not, since Mail answers for the team
     * itself. The match is the column's collation, which ignores
     * case, so the index on email serves it.
     *
     * @param list<string> $emails lower case
     * @return list<array{id: string, name: string, email: string}>
     */
    public function mailRowsByEmails(array $emails): array
    {
        $emails = array_values(array_unique(array_filter($emails, static fn ($email): bool => (string) $email !== '')));

        if ($emails === []) {
            return [];
        }

        return $this->db->get_results(
            $this->db->prepare(
                'SELECT id, name, email
                 FROM %i
                 WHERE deleted_at IS NULL
                   AND draft = 0
                   AND user_id IS NULL
                   AND email IN (' . implode(',', array_fill(0, count($emails), '%s')) . ')
                 ORDER BY archived_at IS NULL DESC, id ASC',
                $this->table,
                ...$emails
            ),
            ARRAY_A
        ) ?: [];
    }

    /**
     * The same rows for the vendors with an address whose name,
     * contact name or address holds what was typed, live ones first:
     * the To field of an email.
     *
     * @return list<array{id: string, name: string, email: string}>
     */
    public function mailRowsLike(string $term, int $limit): array
    {
        $term = trim($term);

        if ($term === '' || $limit <= 0) {
            return [];
        }

        $like = '%' . $this->db->esc_like($term) . '%';

        return $this->db->get_results(
            $this->db->prepare(
                "SELECT id, name, email
                 FROM %i
                 WHERE deleted_at IS NULL
                   AND draft = 0
                   AND user_id IS NULL
                   AND email IS NOT NULL AND email <> ''
                   AND (name LIKE %s OR contact_name LIKE %s OR email LIKE %s)
                 ORDER BY archived_at IS NULL DESC, name ASC, id ASC
                 LIMIT %d",
                $this->table,
                $like,
                $like,
                $like,
                $limit
            ),
            ARRAY_A
        ) ?: [];
    }

    // -- Refused writes

    /** A vendor with history archives, never trashes, whoever asks. */
    public function softDelete(int $id): bool
    {
        $vendor  = $this->find($id);
        $refusal = $vendor instanceof Vendor ? $vendor->deleteRefusal() : null;

        if ($refusal !== null) {
            Log::debug('[af] refused: trash of vendor ' . $id . ', which is named by history');
            throw new LedgerException($refusal);
        }

        return parent::softDelete($id);
    }

    /**
     * A vendor history names is never removed, by Delete forever or by
     * the nightly purge of the trash: the database's keys would take its
     * bills with it and clear the vendor from every posted line. A vendor
     * trashed while nothing named it could be named afterwards (an Add
     * New link, a bank rule, a journal line), and until pass 5 of the
     * security review the purge then removed a posted bill (R3 F4).
     */
    public function hardDelete(int $id): bool
    {
        $vendor  = $this->findAny($id);
        $refusal = $vendor instanceof Vendor ? $vendor->deleteRefusal() : null;

        if ($refusal !== null) {
            Log::debug('[af] refused: delete of vendor ' . $id . ', which is named by history');
            throw new LedgerException($refusal);
        }

        return parent::hardDelete($id);
    }
}
