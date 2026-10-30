<?php
// src/ImportExport/ClientExportService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\ImportExport;

defined('ABSPATH') || exit;

use TSSG\Works\Data\SmsConsentTier;
use TSSG\Works\ImportExport\Writers\CsvExportWriter;
use TSSG\Works\ImportExport\Writers\VcfExportWriter;
use TSSG\Works\ImportExport\Writers\XlsxExportWriter;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\CommercialClient;
use TSSG\Works\Crm\Repository\AddressRepository;
use TSSG\Works\Crm\Repository\ContactRepository;
use TSSG\Works\Crm\Repository\ResidentialClientRepository;
use TSSG\Works\Utils\FilterCollection;
use TSSG\Works\Utils\Pagination\SortCriteria;

/**
 * Streams client exports as CSV, XLSX, or vCard.
 *
 * Columns are the canonical import registry labels plus
 * read-only Created At, Email Verified, SMS Consent, and
 * Marketing Opt-In. An exported CSV re-imports with every
 * mappable column auto-mapped: the round-trip contract. Tokens,
 * verification timestamps, IPs, and internal ids never export.
 *
 * SMS Consent exports as its tier label and does not re-import.
 * Consent is not importable in any mode, because a column in a
 * spreadsheet is not evidence that anybody agreed to anything.
 * The Apply action beside the business attestation is how an
 * install grants express to records it already holds.
 *
 * Scopes: all (non-draft, non-trash), filters (the exact list
 * view the operator sees, rebuilt server-side from posted param
 * values through the list's own filter map, including drafts or
 * trash view modes), selected (explicit ids). Batches of 200
 * stream row by row; primary contacts and addresses batch-load
 * per page so memory stays flat on shared hosting.
 */
final class ClientExportService
{
    private const BATCH = 200;

    private const FILTER_MAP = [
        'search'           => 'search',
        'status'           => 'status',
        'type'             => 'type',
        'currency'         => 'currency',
        'sms_consent_tier' => 'sms_consent_tier',
        'marketing_optin'  => 'marketing_optin',
        'has_email'        => 'has_email',
        'has_phone'        => 'has_phone',
        'created_at_range' => 'created_at_range',
    ];

    private const EXTRA_COLUMNS = ['Created At', 'Email Verified', 'SMS Consent', 'Marketing Opt-In'];

    private ResidentialClientRepository $repo;
    private ContactRepository $contacts;
    private AddressRepository $addresses;

    public function __construct()
    {
        $this->repo      = new ResidentialClientRepository();
        $this->contacts  = new ContactRepository();
        $this->addresses = new AddressRepository();
    }

    // -- Streaming ------------------------------------------------------------

    /**
     * @param string $dataset the one dataset this service streams, 'clients'
     * @param array  $params  scope, ids, filters, view_mode, date_from, date_to
     */
    public function stream(string $dataset, string $format, array $params): void
    {
        if ($format === 'vcf') {
            $this->streamVcf($params);
            return;
        }

        $writer = $format === 'xlsx' ? new XlsxExportWriter() : new CsvExportWriter();

        $columns = array_merge(
            array_values(ClientImportFields::labels()),
            self::EXTRA_COLUMNS
        );

        $writer->begin($this->filename($format), $columns);

        foreach ($this->batches($params) as $batch) {
            foreach ($batch['clients'] as $client) {
                $row = $this->canonicalRow(
                    $client,
                    $batch['contacts'][$client->id] ?? null,
                    $batch['addresses'][$client->id] ?? null
                );

                $writer->row(array_merge(
                    array_values($row),
                    $this->extraCells($client)
                ));
            }
        }

        $writer->finish();
        exit;
    }

    private function streamVcf(array $params): void
    {
        $single = $params['scope'] === 'selected'
            && count($this->idList($params)) === 1;

        $writer = new VcfExportWriter();
        $begun  = false;

        foreach ($this->batches($params) as $batch) {
            foreach ($batch['clients'] as $client) {
                if (!$begun) {
                    $name = $single
                        ? sanitize_title((string) ($client->title ?? 'client')) . '.vcf'
                        : $this->filename('vcf');

                    $writer->begin($name);
                    $begun = true;
                }

                $writer->card($this->canonicalRow(
                    $client,
                    $batch['contacts'][$client->id] ?? null,
                    $batch['addresses'][$client->id] ?? null
                ));
            }
        }

        if (!$begun) {
            $writer->begin($this->filename('vcf'));
        }

        $writer->finish();
        exit;
    }

    private function filename(string $ext): string
    {
        return 'tssg-clients-' . gmdate('Ymd') . '.' . $ext;
    }

    /**
     * The ids param travels as a comma-separated string in both
     * auth modes; every consumer needs ints.
     *
     * @return int[]
     */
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

    // -- Batching -------------------------------------------------------------

    /**
     * Yield batches shaped ['clients' => AbstractClient[],
     * 'contacts' => map, 'addresses' => map] so row building
     * never queries inside the loop.
     *
     * @return \Generator<array>
     */
    private function batches(array $params): \Generator
    {
        if ($params['scope'] === 'selected') {
            $ids = $this->idList($params);
            if (empty($ids)) {
                return;
            }

            $clients = array_values(array_filter(
                $this->repo->findByIds($ids),
                fn ($c) => !$c->isDeleted()
            ));

            foreach (array_chunk($clients, self::BATCH) as $chunk) {
                yield $this->withSideLoads($chunk);
            }
            return;
        }

        $filters  = new FilterCollection();
        $viewMode = 'default';

        if ($params['scope'] === 'filters') {
            $filters  = FilterCollection::fromPost($this->filterParams($params), self::FILTER_MAP);
            $viewMode = in_array($params['view_mode'], ['default', 'drafts', 'trash'], true)
                ? $params['view_mode']
                : 'default';
        }

        if (($params['date_from'] ?? '') !== '') {
            $filters->addRaw('created_at', $params['date_from'] . ' 00:00:00', '>=');
        }
        if (($params['date_to'] ?? '') !== '') {
            $filters->addRaw('created_at', $params['date_to'] . ' 23:59:59', '<=');
        }

        $sort = new SortCriteria('created_at', 'DESC');
        $page = 1;

        do {
            $items = $this->repo->findPaginated($filters, $sort, self::BATCH, $page, $viewMode);

            if (!empty($items)) {
                yield $this->withSideLoads($items);
            }

            $page++;
        } while (count($items) === self::BATCH);
    }

    /** @param AbstractClient[] $clients */
    private function withSideLoads(array $clients): array
    {
        $ids = array_map(fn ($c) => (int) $c->id, $clients);

        return [
            'clients'   => $clients,
            'contacts'  => $this->contacts->primaryForClients($ids),
            'addresses' => $this->primaryAddresses($ids),
        ];
    }

    /** @return array<int, object> client_id => primary (or first) address */
    private function primaryAddresses(array $ids): array
    {
        $map = [];

        foreach ($this->addresses->forClients($ids) as $address) {
            $clientId = (int) $address->client_id;

            if (!isset($map[$clientId])) {
                $map[$clientId] = $address;
                continue;
            }

            if ($address->hasRole('primary') && !$map[$clientId]->hasRole('primary')) {
                $map[$clientId] = $address;
            }
        }

        return $map;
    }

    // -- Row building ------------------------------------------------------

    /**
     * @return array<string, string> canonical key => value
     */
    private function canonicalRow(AbstractClient $client, ?object $contact, ?object $address): array
    {
        $commercial = $client instanceof CommercialClient;

        $row = array_fill_keys(ClientImportFields::keys(), '');

        $row['type']   = $commercial ? 'commercial' : 'residential';
        $row['email']  = (string) ($client->email ?? '');
        $row['phone']  = (string) ($client->phone ?? '');
        $row['fax']    = (string) ($client->fax ?? '');
        $row['status'] = (string) ($client->status ?? '');

        $row['currency']   = (string) ($client->currency ?? '');
        $row['tax_exempt'] = ((int) ($client->tax_exempt ?? 0)) === 1 ? 'Yes' : 'No';
        $row['notes']      = (string) ($client->notes ?? '');

        if ($commercial) {
            $row['company_name'] = (string) ($client->company_name ?? '');
            $row['dba']          = (string) ($client->dba ?? '');
            $row['ein_tin']      = (string) ($client->ein_tin ?? '');
            $row['company_type'] = (string) ($client->company_type ?? '');

            if ($contact !== null) {
                $row['first_name']    = (string) ($contact->first_name ?? '');
                $row['last_name']     = (string) ($contact->last_name ?? '');
                $row['contact_title'] = (string) ($contact->title ?? '');
            }
        } else {
            $row['first_name'] = (string) ($client->first_name ?? '');
            $row['last_name']  = (string) ($client->last_name ?? '');
        }

        if ($address !== null) {
            foreach (['street', 'street_2', 'city', 'state', 'zip', 'country'] as $field) {
                $row[$field] = (string) ($address->{$field} ?? '');
            }
        }

        return $row;
    }

    /** @return string[] */
    private function extraCells(AbstractClient $client): array
    {
        return [
            (string) ($client->created_at ?? ''),
            empty($client->email_verified_at) ? 'No' : 'Yes',
            SmsConsentTier::label($client->sms_consent_tier ?? null),
            ((int) ($client->marketing_optin ?? 0)) === 1 ? 'Yes' : 'No',
        ];
    }
}
