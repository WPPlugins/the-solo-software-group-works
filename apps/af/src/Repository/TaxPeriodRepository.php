<?php
// src/Repository/TaxPeriodRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal is a literal sentence thrown to code, caught by the dispatch
// envelope or logged; none is written into HTML.

use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\TaxPeriod;
use TSSG\Works\Af\Repository\Traits\WalksByUpdatedAt;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\Pagination\SortCriteria;

/**
 * Filing periods (modules/taxes.md 3). The figures freeze at filing:
 * update() throws when a save moves one on a filed row that is not
 * being reopened, so a filed period keeps what it claimed whatever
 * the journal does later. No draft and no trash: the soft delete
 * throws. The one delete is the builder's, of a period not yet filed
 * that a cadence change no longer wants. The document walk reads
 * changedSince() for the payments (ReconcileDocumentPostings).
 *
 * The Sales tax tab's list (modules/taxes.md 4) reads here: the state
 * filter, To do unless told otherwise, the agency and the year, and
 * the worklist's own order, what is not paid by its due date and then
 * what is paid, the newest first.
 */
final class TaxPeriodRepository extends AbstractRepository
{
    use WalksByUpdatedAt;

    protected string $table = 'tssg_af_tax_periods';
    protected ?string $modelClass = TaxPeriod::class;

    /** No draft or deleted_at column. */
    protected function scopeForViewMode(QueryBuilder $query, string $viewMode): void
    {
    }

    // -- The list's reads

    /** The state filter's values; anything else, and nothing, is To do. */
    public const STATE_DUE  = 'due';
    public const STATE_PAID = 'paid';
    public const STATE_ALL  = 'all';

    public function findPaginated(
        FilterCollection $filters,
        SortCriteria $sort,
        int $perPage,
        int $page,
        string $viewMode = 'default'
    ): array {
        $sort = $this->declaredSort($sort);

        // The worklist's order is two keys, which the builder's one
        // ORDER BY cannot say: the periods are a few dozen rows, so the
        // filtered set is read whole and ordered here.
        if ($sort->field === 'due_on' && strtoupper($sort->direction) === 'ASC') {
            $rows = $this->execute($this->listQuery($filters)->sortBy('due_on', 'ASC'));
            usort($rows, static function (TaxPeriod $a, TaxPeriod $b): int {
                if ($a->isPaid() !== $b->isPaid()) {
                    return $a->isPaid() ? 1 : -1;
                }

                return $a->isPaid()
                    ? strcmp((string) $b->due_on, (string) $a->due_on)
                    : strcmp((string) $a->due_on, (string) $b->due_on);
            });

            return array_slice($rows, max(0, $page - 1) * $perPage, $perPage);
        }

        return $this->execute($this->listQuery($filters)->sort($sort)->paginate($perPage, $page));
    }

    public function countFiltered(FilterCollection $filters, string $viewMode = 'default'): int
    {
        return $this->executeCount($this->listQuery($filters));
    }

    /**
     * The list's query: the state (To do is everything not paid, Due
     * what is past its due date and not paid, Paid, or All), the year
     * a period ends in, the search box (an agency's name or its
     * registration number, or a filing's confirmation number), then
     * the column filters.
     */
    private function listQuery(FilterCollection $filters): QueryBuilder
    {
        $state    = (string) $filters->getValue('state', '');
        $year     = (int) $filters->getValue('year', 0);
        $term     = trim((string) $filters->getValue('search', ''));
        $expanded = $filters->expand($this->modelClass);
        foreach (['state', 'year', 'search', 'unassigned', 'view', 'fiscal_year', 'has_archived_at'] as $own) {
            $expanded->remove($own);
        }

        $query = $this->query();

        if ($term !== '') {
            $this->whereSearch($query, $term);
        }

        if ($state === self::STATE_PAID) {
            $query->filter('status', TaxPeriod::STATUS_PAID);
        } elseif ($state === self::STATE_DUE) {
            $query->filter('status', TaxPeriod::STATUS_PAID, '!=')->filter('due_on', current_time('Y-m-d'), '<');
        } elseif ($state !== self::STATE_ALL) {
            $query->filter('status', TaxPeriod::STATUS_PAID, '!=');
        }

        if ($year > 0) {
            $query->wherePrepared('period_end >= %s AND period_end <= %s', $year . '-01-01', $year . '-12-31');
        }

        return $query->filters($expanded);
    }

    /** The periods of the agencies a term finds, and the ones filed under a confirmation number holding it. */
    private function whereSearch(QueryBuilder $query, string $term): void
    {
        $like = '%' . $this->db->esc_like($term) . '%';
        $ids  = [];
        foreach ((new TaxAgencyRepository())->search($term) as $agency) {
            $ids[] = (int) $agency->id;
        }

        if ($ids === []) {
            $query->wherePrepared('confirmation LIKE %s', $like);

            return;
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '%d'));
        $query->wherePrepared("(agency_id IN ($placeholders) OR confirmation LIKE %s)", ...[...$ids, $like]);
    }

    /**
     * The years a period ends in, the newest first: the year filter's
     * choices.
     *
     * @return list<int>
     */
    public function years(): array
    {
        $years = $this->db->get_col($this->db->prepare('SELECT DISTINCT YEAR(period_end) FROM %i ORDER BY 1 DESC', $this->table));

        return array_values(array_filter(array_map('intval', (array) $years)));
    }

    /**
     * Every period not paid whose last day has passed, the earliest due
     * first: what Due now adds up.
     *
     * @return TaxPeriod[]
     */
    public function findEndedUnpaid(string $today): array
    {
        return $this->execute(
            $this->query()
                ->filter('status', TaxPeriod::STATUS_PAID, '!=')
                ->filter('period_end', $today, '<')
                ->sortBy('due_on', 'ASC')
        );
    }

    /**
     * The periods a day falls in, one per agency: what This period so
     * far adds up.
     *
     * @return TaxPeriod[]
     */
    public function findCurrent(string $today): array
    {
        return $this->execute(
            $this->query()
                ->filter('period_start', $today, '<=')
                ->filter('period_end', $today, '>=')
                ->sortBy('due_on', 'ASC')
        );
    }

    /**
     * The periods not paid that are past due or due by a day, the
     * earliest due first: the dashboard's Taxes due.
     *
     * @return TaxPeriod[]
     */
    public function findUnpaidDueBy(string $day): array
    {
        return $this->execute(
            $this->query()
                ->filter('status', TaxPeriod::STATUS_PAID, '!=')
                ->filter('due_on', $day, '<=')
                ->sortBy('due_on', 'ASC')
        );
    }

    // -- Lookups

    /**
     * An agency's periods, the earliest first.
     *
     * @return TaxPeriod[]
     */
    public function findByAgency(int $agencyId): array
    {
        return $this->execute(
            $this->query()
                ->filter('agency_id', $agencyId)
                ->sortBy('period_start', 'ASC')
        );
    }

    /**
     * An agency's periods not yet filed, the earliest first.
     *
     * @return TaxPeriod[]
     */
    public function findOpenByAgency(int $agencyId): array
    {
        return $this->execute(
            $this->query()
                ->filter('agency_id', $agencyId)
                ->filter('status', TaxPeriod::STATUS_OPEN)
                ->sortBy('period_start', 'ASC')
        );
    }

    /** The period an agency files next: periods are filed in order. */
    public function earliestOpen(int $agencyId): ?TaxPeriod
    {
        $rows = $this->execute(
            $this->query()
                ->filter('agency_id', $agencyId)
                ->filter('status', TaxPeriod::STATUS_OPEN)
                ->sortBy('period_start', 'ASC')
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /** The period an agency owes next: its earliest one not yet paid, by due date. */
    public function nextDue(int $agencyId): ?TaxPeriod
    {
        $rows = $this->execute(
            $this->query()
                ->filter('agency_id', $agencyId)
                ->filter('status', TaxPeriod::STATUS_PAID, '!=')
                ->sortBy('due_on', 'ASC')
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /**
     * An agency's periods not yet paid, the earliest due first: its
     * page's next periods.
     *
     * @return TaxPeriod[]
     */
    public function findUnpaidByAgency(int $agencyId, int $limit): array
    {
        return $this->execute(
            $this->query()
                ->filter('agency_id', $agencyId)
                ->filter('status', TaxPeriod::STATUS_PAID, '!=')
                ->sortBy('due_on', 'ASC')
                ->limit(max(1, $limit))
        );
    }

    /**
     * The periods the daily run converges (Tasks\RefreshTaxes): paid
     * or not, the latest due first, so a limit keeps the days people
     * look at.
     *
     * @return TaxPeriod[]
     */
    public function findLatestDue(int $limit): array
    {
        return $this->execute(
            $this->query()
                ->sortBy('due_on', 'DESC')
                ->limit(max(1, $limit))
        );
    }

    /** The last period an agency filed, paid or not: the only one a reopen takes. */
    public function latestFiled(int $agencyId): ?TaxPeriod
    {
        $rows = $this->execute(
            $this->query()
                ->filter('agency_id', $agencyId)
                ->filter('status', TaxPeriod::STATUS_OPEN, '!=')
                ->sortBy('period_start', 'DESC')
                ->limit(1)
        );

        return $rows[0] ?? null;
    }

    /**
     * What an agency's filings claimed in all, as a decimal string for
     * Money: each filed period's frozen net due, counted at zero when
     * it was negative (modules/taxes.md 5, Carried forward).
     */
    public function claimedByFiled(int $agencyId): string
    {
        return (string) $this->db->get_var(
            $this->db->prepare(
                "SELECT COALESCE(SUM(GREATEST(COALESCE(collected, 0) - COALESCE(adjustments, 0) + COALESCE(carried, 0), 0)), 0)
                 FROM %i
                 WHERE agency_id = %d AND status <> %s",
                $this->table,
                $agencyId,
                TaxPeriod::STATUS_OPEN
            )
        );
    }

    /**
     * An agency's periods filed and not yet paid, the earliest first.
     *
     * @return TaxPeriod[]
     */
    public function findFiledUnpaid(int $agencyId): array
    {
        return $this->execute(
            $this->query()
                ->filter('agency_id', $agencyId)
                ->filter('status', TaxPeriod::STATUS_FILED)
                ->sortBy('period_start', 'ASC')
        );
    }

    /** Periods past their due date and not paid: the Due pill's count. */
    public function countOverdue(string $today): int
    {
        return $this->executeCount(
            $this->query()
                ->filter('due_on', $today, '<')
                ->filter('status', TaxPeriod::STATUS_PAID, '!=')
        );
    }

    /**
     * The periods whose last day falls inside a window, the earliest
     * first: a year's periods, as the Sales Tax Liability report
     * lists them under their agencies.
     *
     * @return TaxPeriod[]
     */
    public function findEndingBetween(string $from, string $to): array
    {
        return $this->execute(
            $this->query()
                ->wherePrepared('period_end >= %s AND period_end <= %s', $from, $to)
                ->sortBy('period_start', 'ASC')
        );
    }

    /** Periods not yet filed whose last day falls inside a window: what the year-end checklist still wants filed. */
    public function countOpenEndingBetween(string $from, string $to): int
    {
        return $this->executeCount(
            $this->query()
                ->filter('status', TaxPeriod::STATUS_OPEN)
                ->wherePrepared('period_end >= %s AND period_end <= %s', $from, $to)
        );
    }

    // -- Refused writes

    public function update(AbstractModel $model): bool
    {
        $original = $this->findRaw((int) $model->id);
        $wasFiled = $original !== null && (string) $original['status'] !== TaxPeriod::STATUS_OPEN;
        $reopens  = (string) $model->status === TaxPeriod::STATUS_OPEN;

        if ($wasFiled && !$reopens) {
            foreach (TaxPeriod::FIGURE_COLUMNS as $field) {
                if ($model->isDirtyField($field)) {
                    throw new LedgerException("A filed period's figures are frozen; reopen it to file it again.");
                }
            }
        }

        return parent::update($model);
    }

    /** A period not yet filed alone, when a cadence change rebuilds the open ones. */
    public function hardDelete(int $id): bool
    {
        $row = $this->findRaw($id);
        if ($row !== null && (string) $row['status'] !== TaxPeriod::STATUS_OPEN) {
            throw new LedgerException('A filed period is never deleted; reopen it instead.');
        }

        return parent::hardDelete($id);
    }

    public function softDelete(int $id): bool
    {
        throw new LedgerException('A filing period is reopened, never trashed.');
    }

    public function restore(int $id): bool
    {
        throw new LedgerException('A filing period is reopened, never trashed.');
    }
}
