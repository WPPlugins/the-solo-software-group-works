<?php
// src/Repository/MileageTripRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Repository;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- a
// refusal names the trip and the invoice or lock date that holds it and
// is thrown to code, caught by the dispatch envelope or logged; none is
// written into HTML.

use TSSG\Works\Af\Billing\BooksBillables;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\MileageTrip;
use TSSG\Works\Af\Repository\Traits\NumbersByReference;
use TSSG\Works\Af\Repository\Traits\WalksByUpdatedAt;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Repository\QueryBuilder;
use TSSG\Works\Repository\SearchConfig;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\Log;
use TSSG\Works\Utils\PreparedFilter;
use TSSG\Works\Utils\Pagination\SortCriteria;

/**
 * Mileage trips (modules/expenses.md 3). A draft is hidden, so the
 * views are All and Trash and the default scope leaves drafts out.
 * softDelete() throws the deleteRefusal() sentence, so a billed trip
 * or one behind the lock date stays whoever asks; the walk reads
 * changedSince().
 */
final class MileageTripRepository extends AbstractRepository
{
    use NumbersByReference;
    use WalksByUpdatedAt;

    protected string $table = 'tssg_af_mileage_trips';
    protected ?string $modelClass = MileageTrip::class;

    protected function searchConfig(): SearchConfig
    {
        return new SearchConfig(
            columns: ['reference', 'purpose', 'from_place', 'to_place'],
            dateFields: ['trip_date', 'created_at'],
            defaultSortField: 'trip_date',
        );
    }

    // -- The list's reads

    /**
     * The Mileage tab (modules/expenses.md 4): the column filters as
     * core expands them and the year, which is a span of trip dates,
     * read off the collection before it reaches the builder.
     */
    public function findPaginated(
        FilterCollection $filters,
        SortCriteria $sort,
        int $perPage,
        int $page,
        string $viewMode = 'default'
    ): array {
        $sort  = $this->declaredSort($sort);
        $query = $this->listQuery($filters, $viewMode, $sort);

        $query->sort($sort)->paginate($perPage, $page);

        return $this->execute($query);
    }

    public function countFiltered(FilterCollection $filters, string $viewMode = 'default'): int
    {
        return $this->executeCount($this->listQuery($filters, $viewMode, null));
    }

    private function listQuery(FilterCollection $filters, string $viewMode, ?SortCriteria $sort): QueryBuilder
    {
        $expanded = $filters->expand($this->modelClass);
        $year     = (int) $expanded->getValue('year', 0);
        $billing  = (string) $expanded->getValue('billing', '');
        $expanded->remove('year');
        $expanded->remove('billing');

        $query = $this->query();
        $this->scopeForViewMode($query, $viewMode);
        BooksBillables::scopeBilling($query, $billing);

        if ($year > 1900) {
            $query->wherePrepared('trip_date >= %s AND trip_date <= %s', $year . '-01-01', $year . '-12-31');
        }

        $query->filters($expanded);

        if ($expanded->has('search')) {
            $ids = $this->getSearchOrderedIds((string) $expanded->getValue('search'), $sort);
            $query->withOrderedIds($ids === [] ? [-1] : $ids);
        }

        return $query;
    }

    // -- Billables (modules/expenses.md 5)

    /**
     * A client's billable trips no invoice line has taken, promoted and
     * untrashed, one job's when given, oldest first.
     *
     * @return MileageTrip[]
     */
    public function findUnbilled(int $clientId, ?int $jobId = null): array
    {
        $query = $this->query()
            ->excludeDrafts()
            ->excludeDeleted()
            ->filter('client_ref', $clientId)
            ->where('billable = 1')
            ->where('billed_line_ref IS NULL')
            ->sortBy('trip_date', 'ASC');

        if ($jobId !== null) {
            $query->filter('job_ref', $jobId);
        }

        return $this->execute($query);
    }

    /** @return MileageTrip[] the trips an invoice line took, trashed ones included */
    public function findBilledOn(int $lineRef): array
    {
        return $this->execute($this->query()->filter('billed_line_ref', $lineRef));
    }

    /** Stamps the invoice line on the billable, unbilled rows named; the count stamped. */
    public function markBilled(array $ids, int $lineRef): int
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn(int $id): bool => $id > 0));
        if ($ids === []) {
            return 0;
        }

        $query = $this->query()
            ->where('billable = 1')
            ->where('billed_line_ref IS NULL')
            ->wherePrepared('id IN (' . implode(',', array_fill(0, count($ids), '%d')) . ')', ...$ids);

        return $this->executeUpdate($query, ['billed_line_ref' => $lineRef, 'updated_at' => current_time('mysql')]);
    }

    /** Clears the invoice line from every row it stamped; the count released. */
    public function releaseBilled(int $lineRef): int
    {
        return $this->executeUpdate(
            $this->query()->filter('billed_line_ref', $lineRef),
            ['billed_line_ref' => null, 'updated_at' => current_time('mysql')]
        );
    }

    /**
     * The years trips were logged in, latest first, for the Mileage
     * tab's year filter; this year is always among them.
     *
     * @return array<int, string> year => year
     */
    public function years(): array
    {
        $rows  = $this->db->get_col(
            $this->db->prepare(
                'SELECT DISTINCT SUBSTR(trip_date, 1, 4) FROM %i WHERE draft = 0 AND deleted_at IS NULL ORDER BY 1 DESC',
                $this->table
            )
        );
        $years = [(int) current_time('Y')];
        foreach ($rows ?: [] as $year) {
            $years[] = (int) $year;
        }

        $years = array_values(array_unique(array_filter($years, fn(int $year) => $year > 1900)));
        rsort($years);

        $options = [];
        foreach ($years as $year) {
            $options[$year] = (string) $year;
        }

        return $options;
    }

    /**
     * The live trips in a span of dates, oldest first: the Mileage
     * Log (modules/reports.md 10). With a limit, the first that many.
     *
     * @return MileageTrip[]
     */
    public function findBetween(string $from, string $to, ?int $limit = null): array
    {
        $query = $this->query()
            ->excludeDeleted()
            ->excludeDrafts()
            ->wherePrepared('trip_date >= %s AND trip_date <= %s', $from, $to)
            ->sortBy('trip_date', 'ASC');

        if ($limit !== null) {
            $query->limit(max(1, $limit));
        }

        return $this->execute($query);
    }

    /** How many live trips a span of dates holds. */
    public function countBetween(string $from, string $to): int
    {
        return $this->executeCount(
            $this->query()
                ->excludeDeleted()
                ->excludeDrafts()
                ->wherePrepared('trip_date >= %s AND trip_date <= %s', $from, $to)
        );
    }

    /**
     * The miles and the amount of the live trips in a span of dates
     * by vehicle, the Mileage Log's totals; '' is a trip with no
     * vehicle named.
     *
     * @return array<string, array{miles: string, amount: string, trips: int}>
     */
    public function totalsByVehicle(string $from, string $to): array
    {
        $rows = $this->db->get_results(
            $this->db->prepare(
                "SELECT COALESCE(vehicle, '') AS vehicle, COALESCE(SUM(miles), 0) AS miles, COALESCE(SUM(amount), 0) AS amount, COUNT(*) AS trips
                 FROM %i
                 WHERE draft = 0 AND deleted_at IS NULL AND trip_date >= %s AND trip_date <= %s
                 GROUP BY COALESCE(vehicle, '')
                 ORDER BY vehicle ASC",
                $this->table,
                $from,
                $to
            ),
            ARRAY_A
        );

        $out = [];
        foreach ($rows ?: [] as $row) {
            $out[trim((string) $row['vehicle'])] = ['miles' => (string) $row['miles'], 'amount' => (string) $row['amount'], 'trips' => (int) $row['trips']];
        }

        return $out;
    }

    /**
     * The miles and the amount of the live trips in a span of dates,
     * for the Mileage tab's strip (modules/expenses.md 4).
     *
     * @return array{miles: string, amount: string} decimal strings for Money
     */
    public function totals(string $from, string $to): array
    {
        $row = $this->db->get_row(
            $this->db->prepare(
                'SELECT COALESCE(SUM(miles), 0) AS miles, COALESCE(SUM(amount), 0) AS amount FROM %i
                 WHERE draft = 0 AND deleted_at IS NULL AND trip_date >= %s AND trip_date <= %s',
                $this->table,
                $from,
                $to
            ),
            ARRAY_A
        );

        return [
            'miles'  => (string) ($row['miles'] ?? '0'),
            'amount' => (string) ($row['amount'] ?? '0'),
        ];
    }

    /**
     * A driver's trips past draft and untrashed, newest first: the
     * Servicer's My trips panel (round C).
     *
     * @return MileageTrip[]
     */
    /** The viewer's own trips below the core tier, as a prepared scope every paged read carries (ListHandler::scopeFilters()). */
    public function scopeToDriver(FilterCollection $filters, int $userId): FilterCollection
    {
        if (Access::isCrmUser($userId)) {
            return $filters;
        }

        return $filters->add(new PreparedFilter(
            'driver_scope',
            $this->db->prepare('driver_user_id = %d', max(0, $userId))
        ));
    }

    public function findByDriver(int $userId, int $limit = 10): array
    {
        return $this->execute(
            $this->query()
                ->excludeDrafts()
                ->excludeDeleted()
                ->filter('driver_user_id', $userId)
                ->sortBy('trip_date', 'DESC')
                ->limit(max(1, $limit))
        );
    }

    // -- Refused writes

    /** A billed trip, or one behind the lock date, stays whoever asks. */
    public function softDelete(int $id): bool
    {
        $trip    = $this->find($id);
        $refusal = $trip instanceof MileageTrip ? $trip->deleteRefusal() : null;

        if ($refusal !== null) {
            Log::debug('[af] refused: trash of trip ' . $id);
            throw new LedgerException($refusal);
        }

        return parent::softDelete($id);
    }
}
