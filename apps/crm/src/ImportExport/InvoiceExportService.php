<?php
// src/ImportExport/InvoiceExportService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\ImportExport;

defined('ABSPATH') || exit;

use RuntimeException;
use TSSG\Works\Crm\ImportExport\Presets\CreditNotesPreset;
use TSSG\Works\Crm\ImportExport\Presets\GenericInvoicesPreset;
use TSSG\Works\Crm\ImportExport\Presets\InvoiceExportPreset;
use TSSG\Works\Crm\ImportExport\Presets\InvoiceLineItemsPreset;
use TSSG\Works\Crm\ImportExport\Presets\PaymentsPreset;
use TSSG\Works\Crm\ImportExport\Presets\QboCsvPreset;
use TSSG\Works\Crm\ImportExport\Presets\XeroCsvPreset;
use TSSG\Works\ImportExport\Writers\CsvExportWriter;
use TSSG\Works\ImportExport\Writers\XlsxExportWriter;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Repository\ContactRepository;
use TSSG\Works\Crm\Repository\InvoiceRepository;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\Pagination\SortCriteria;

/**
 * Accounting exports: resolves a preset, applies the scope
 * (all / current filters / selected, plus a date range on the
 * preset's basis column), and streams rows in 200-invoice
 * batches with clients and contacts side-loaded per batch.
 *
 * Drafts and trashed invoices are excluded from every dataset
 * unconditionally; preset-level exclusions (QBO's no-negatives
 * rule, consolidation) apply on top and are enumerable through
 * preflight() so nothing silently drops.
 */
final class InvoiceExportService
{
    private const BATCH = 200;

    private const FILTER_MAP = [
        'search'           => 'search',
        'status'           => 'status',
        'is_recurring'     => 'is_recurring',
        'service_id'       => 'service_id',
        'client_id'        => 'client_id',
        'due_range'        => 'due_range',
        'created_at_range' => 'created_at_range',
    ];

    /** @return array<string, class-string<InvoiceExportPreset>> */
    public static function presets(): array
    {
        $presets = [
            GenericInvoicesPreset::id()  => GenericInvoicesPreset::class,
            InvoiceLineItemsPreset::id() => InvoiceLineItemsPreset::class,
            PaymentsPreset::id()         => PaymentsPreset::class,
        ];

        // Credit notes are a paid module; the free build strips the
        // preset with it.
        if (class_exists(CreditNotesPreset::class)) {
            $presets[CreditNotesPreset::id()] = CreditNotesPreset::class;
        }

        return $presets + [
            QboCsvPreset::id()  => QboCsvPreset::class,
            XeroCsvPreset::id() => XeroCsvPreset::class,
        ];
    }

    public static function preset(string $id): InvoiceExportPreset
    {
        $class = self::presets()[$id] ?? null;

        if ($class === null) {
            throw new RuntimeException('Unknown export dataset.');
        }

        return new $class();
    }

    // -- Streaming -----------------------------------------------------------

    public function stream(string $presetId, string $format, array $params): void
    {
        $preset  = self::preset($presetId);
        $options = $this->presetOptions($preset, $params);

        if (!in_array($format, $preset::formats(), true)) {
            throw new RuntimeException('That format is not available for this dataset.');
        }

        $writer = $format === 'xlsx' ? new XlsxExportWriter() : new CsvExportWriter();
        $writer->begin($preset->filename($format), $preset->columns($options));

        $emit = fn (array $row) => $writer->row($row);

        if ($preset->rootedOnInvoices()) {
            foreach ($this->invoiceBatches($preset, $params) as $batch) {
                $ctx = $preset->batchContext(
                    $batch,
                    $this->baseContext($batch, $options)
                );

                foreach ($batch as $invoice) {
                    $reason = null;
                    if ($preset->excludes($invoice, $reason)) {
                        continue;
                    }

                    foreach ($preset->invoiceRows($invoice, $ctx) as $row) {
                        $emit($row);
                    }
                }
            }
        } else {
            $preset->streamOwn($this->ownScope($preset, $params), $emit);
        }

        $writer->finish();
    }

    // -- Preflight ----------------------------------------------------------

    /**
     * Dry run for the QBO and Xero caps and exclusions: in-scope
     * invoice count, emitted row count, every excluded reference
     * with its reason, and cap warnings.
     *
     * @return array{invoices: int, rows: int, excluded: array<int, array{reference: string, reason: string}>, warnings: string[]}
     */
    public function preflight(string $presetId, array $params): array
    {
        $preset  = self::preset($presetId);
        $options = $this->presetOptions($preset, $params);

        $invoices = 0;
        $rows     = 0;
        $excluded = [];

        foreach ($this->invoiceBatches($preset, $params) as $batch) {
            $ctx = $preset->batchContext($batch, $this->baseContext($batch, $options));

            foreach ($batch as $invoice) {
                $reason = null;
                if ($preset->excludes($invoice, $reason)) {
                    $excluded[] = [
                        'reference' => (string) $invoice->reference_number,
                        'reason'    => (string) $reason,
                    ];
                    continue;
                }

                $invoices++;
                foreach ($preset->invoiceRows($invoice, $ctx) as $row) {
                    $rows++;
                }
            }
        }

        $warnings = [];

        if ($presetId === QboCsvPreset::id()) {
            if ($invoices > QboCsvPreset::MAX_INVOICES) {
                $warnings[] = 'QuickBooks imports at most ' . QboCsvPreset::MAX_INVOICES
                    . ' invoices per file (' . $invoices . ' in scope). Split the date range.';
            }
            if ($rows > QboCsvPreset::MAX_ROWS) {
                $warnings[] = 'QuickBooks imports at most ' . number_format(QboCsvPreset::MAX_ROWS)
                    . ' rows per file (' . number_format($rows) . ' in scope). Split the date range.';
            }
        }

        if ($presetId === XeroCsvPreset::id() && $rows > XeroCsvPreset::MAX_ROWS) {
            $warnings[] = 'Xero recommends at most ' . XeroCsvPreset::MAX_ROWS
                . ' rows per file (' . number_format($rows) . ' in scope). Split the date range.';
        }

        return [
            'invoices' => $invoices,
            'rows'     => $rows,
            'excluded' => $excluded,
            'warnings' => $warnings,
        ];
    }

    // -- Invoice pager --------------------------------------------------------

    /** @return \Generator<int, Invoice[]> */
    private function invoiceBatches(InvoiceExportPreset $preset, array $params): \Generator
    {
        $scope = (string) ($params['scope'] ?? 'all');

        if ($scope === 'selected') {
            $ids = $this->idList($params);
            if (empty($ids)) {
                return;
            }

            $batch = array_values(array_filter(
                (new InvoiceRepository())->findByIds($ids),
                fn ($i) => !$i->isDeleted()
                    && !$i->isDraft()
                    && $this->inDateRange($i, $preset, $params)
            ));

            if (!empty($batch)) {
                yield $batch;
            }
            return;
        }

        $filters = $scope === 'filters'
            ? FilterCollection::fromPost($this->filterParams($params), self::FILTER_MAP)
            : new FilterCollection();

        $basis = $preset::dateBasis();
        if (($params['date_from'] ?? '') !== '') {
            $filters->addRaw($basis, $params['date_from'] . ' 00:00:00', '>=');
        }
        if (($params['date_to'] ?? '') !== '') {
            $filters->addRaw($basis, $params['date_to'] . ' 23:59:59', '<=');
        }

        yield from $this->pagedInvoices($filters);
    }

    /**
     * Page through invoices matching the filters in BATCH-size
     * chunks. Accounting exports never include drafts or trash, so
     * the view mode is pinned to default regardless of the list view
     * the export was launched from.
     *
     * @return \Generator<int, Invoice[]>
     */
    private function pagedInvoices(FilterCollection $filters): \Generator
    {
        $repo = new InvoiceRepository();
        $sort = new SortCriteria('created_at', 'DESC');
        $page = 1;

        while (true) {
            $batch = $repo->findPaginated($filters, $sort, self::BATCH, $page++, 'default');

            if (empty($batch)) {
                return;
            }

            yield $batch;
        }
    }

    /** Shared per-batch side loads: clients and contacts. */
    private function baseContext(array $invoices, array $options): array
    {
        $clientIds = array_map(fn ($i) => (int) $i->client_id, $invoices);
        AbstractClient::primeResolveCache($clientIds);

        $clients = [];
        foreach (array_unique($clientIds) as $id) {
            $client = AbstractClient::resolveById($id);
            if ($client !== null) {
                $clients[$id] = $client;
            }
        }

        $contactIds = array_filter(array_map(
            fn ($i) => (int) ($i->contact_id ?? 0),
            $invoices
        ));

        $contacts = [];
        if (!empty($contactIds)) {
            foreach ((new ContactRepository())->findByIds(array_unique($contactIds)) as $contact) {
                $contacts[(int) $contact->id] = $contact;
            }
        }

        return [
            'clients'  => $clients,
            'contacts' => $contacts,
            'options'  => $options,
        ];
    }

    // -- Self-rooted scope -----------------------------------------------------

    /**
     * Scope for payments and credit notes: date bounds plus the
     * invoice-id set when the scope narrows below All (their rows
     * tie to invoices, so Current filters and Selected resolve to
     * the matching invoice ids first).
     */
    private function ownScope(InvoiceExportPreset $preset, array $params): array
    {
        $scope      = (string) ($params['scope'] ?? 'all');
        $invoiceIds = null;

        if ($scope === 'selected') {
            $invoiceIds = $this->idList($params);
        } elseif ($scope === 'filters') {
            $invoiceIds = [];

            $filters = FilterCollection::fromPost($this->filterParams($params), self::FILTER_MAP);

            foreach ($this->pagedInvoices($filters) as $batch) {
                foreach ($batch as $invoice) {
                    $invoiceIds[] = (int) $invoice->id;
                }
            }
        }

        return [
            'date_from'   => ($params['date_from'] ?? '') !== '' ? $params['date_from'] . ' 00:00:00' : '',
            'date_to'     => ($params['date_to'] ?? '') !== '' ? $params['date_to'] . ' 23:59:59' : '',
            'invoice_ids' => $invoiceIds,
        ];
    }

    // -- Param helpers ---------------------------------------------------------

    /** @return array<string, mixed> Preset options, defaults applied. */
    private function presetOptions(InvoiceExportPreset $preset, array $params): array
    {
        $options = [];

        foreach ($preset::options() as $option) {
            $value = trim((string) ($params[$option['key']] ?? ''));

            if (isset($option['choices']) && !isset($option['choices'][$value])) {
                $value = '';
            }

            $options[$option['key']] = $value !== '' ? $value : $option['default'];
        }

        return $options;
    }

    /** @return int[] */
    private function idList(array $params): array
    {
        return array_values(array_filter(array_map(
            'intval',
            explode(',', (string) ($params['ids'] ?? ''))
        )));
    }

    /** @return array<string, string> Decoded list-filter params. */
    private function filterParams(array $params): array
    {
        $raw = $params['filters'] ?? '';

        if (is_array($raw)) {
            return array_map('sanitize_text_field', $raw);
        }

        $decoded = json_decode((string) $raw, true);

        return is_array($decoded)
            ? array_map(fn ($v) => sanitize_text_field((string) $v), $decoded)
            : [];
    }

    private function inDateRange(Invoice $invoice, InvoiceExportPreset $preset, array $params): bool
    {
        $basis = $preset::dateBasis();
        $value = substr(trim((string) ($invoice->{$basis} ?? '')), 0, 10);

        if ($value === '') {
            return ($params['date_from'] ?? '') === '' && ($params['date_to'] ?? '') === '';
        }

        if (($params['date_from'] ?? '') !== '' && $value < $params['date_from']) {
            return false;
        }
        if (($params['date_to'] ?? '') !== '' && $value > $params['date_to']) {
            return false;
        }

        return true;
    }
}
