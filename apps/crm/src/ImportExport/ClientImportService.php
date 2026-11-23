<?php
// src/ImportExport/ClientImportService.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\ImportExport;

defined('ABSPATH') || exit;

use TSSG\Works\ImportExport\Importer;
use TSSG\Works\ImportExport\Readers\CsvRowReader;
use TSSG\Works\ImportExport\Readers\RowReader;
use TSSG\Works\ImportExport\Readers\VcfRowReader;
use TSSG\Works\ImportExport\Readers\XlsxRowReader;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Notifications\NotificationSuppression;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Crm\Model\Address;
use TSSG\Works\Crm\Model\CommercialClient;
use TSSG\Works\Crm\Model\Contact;
use TSSG\Works\Crm\Model\ResidentialClient;
use TSSG\Works\Crm\Repository\ContactRepository;
use TSSG\Works\Crm\Repository\ResidentialClientRepository;
use TSSG\Works\Crm\Triggers\WelcomeClientTrigger;
use TSSG\Works\Utils\ValidationError;
use TSSG\Works\ImportExport\ImportContext;

/**
 * Turns import rows into client records through the exact
 * creation path a UI-created client travels: scratch-clean
 * sub-record values, create as draft, seed primary contact,
 * seed primary address, promote. Field values run the model's
 * own sanitize/validate pipeline; a value the model would
 * refuse is dropped with a warning instead of stranding a
 * half-created client or refusing the row.
 *
 * Duplicate detection loads non-deleted client and contact keys
 * into memory once per chunk (the contacts table carries no
 * email or phone index, so per-row queries would scan) and
 * appends newly created keys as it goes, which also catches
 * duplicates inside the file itself.
 *
 * A row matching an existing client on email or phone is skipped,
 * used to fill that client's blanks, or imported anyway, per the
 * choice made once for the whole run. Importing anyway exists
 * because a shared number is not a shared client: a household or
 * an office can be several people behind one line.
 *
 * Consent is never importable: sms_consent_tier and
 * marketing_optin are never assigned; the site default applies on
 * insert. A spreadsheet column is not evidence that anybody
 * agreed to anything, and "we had their number on file" is
 * exactly the claim a carrier rejects. An install that has made
 * the business attestation grants express to the records it
 * already holds through the Apply action in Settings, which is a
 * deliberate act with its own timestamp and actor. Every
 * chunk runs with NotificationSuppression on, so promotion
 * fires no welcome or opt-in automation; the explicit welcome
 * choice queues through WelcomeClientTrigger::queue() instead.
 *
 * The CRM's importer for core's ImportHandler (Importer): the
 * field registry answers through ClientImportFields, the welcome
 * and the duplicate warning are the two record-level questions
 * the handler used to answer itself.
 */
final class ClientImportService implements Importer
{
    private const CHUNK_BUDGET_SECONDS = 8.0;
    private const READ_BATCH           = 50;

    /** Contact fields mirrored from canonical row keys. */
    private const CONTACT_FIELDS = [
        'first_name'    => 'first_name',
        'last_name'     => 'last_name',
        'contact_title' => 'title',
        'email'         => 'email',
        'phone'         => 'phone',
    ];

    private const ADDRESS_FIELDS = [
        'street', 'street_2', 'city', 'state', 'zip', 'country',
    ];

    // -- Fields

    public function fields(): array
    {
        return ClientImportFields::labels();
    }

    public function fieldKeys(): array
    {
        return ClientImportFields::keys();
    }

    public function hasField(string $key): bool
    {
        return ClientImportFields::has($key);
    }

    public function autoMap(string $header): string
    {
        return ClientImportFields::autoMap($header);
    }

    public function normalize(string $key, string $raw): array
    {
        return ClientImportFields::normalize($key, $raw);
    }

    // -- After the run

    /**
     * Queue welcomes for the run's created clients; the number
     * queued. A client that no longer exists is skipped.
     */
    public function welcome(array $createdIds): int
    {
        $repo   = ResidentialClient::repo();
        $queued = 0;

        foreach ($createdIds as $id) {
            $client = $repo?->findAny((int) $id);

            if ($client instanceof AbstractClient
                && WelcomeClientTrigger::queue($client)
            ) {
                $queued++;
            }
        }

        return $queued;
    }

    /**
     * Existing client matching the parsed identity, if any. The
     * fill is parse-only, so a match warns; it never blocks.
     */
    public function identityMatch(array $fields, int $excludeId): ?array
    {
        $email = (string) ($fields['email'] ?? '');
        $phone = (string) ($fields['phone'] ?? '');

        if ($email === '' && $phone === '') {
            return null;
        }

        return (new ResidentialClientRepository())
            ->findIdentityMatch($email, $phone, $excludeId);
    }

    // -- Stage ------------------------------------------------------------

    /**
     * Parse a staged file's shape for the mapping step.
     *
     * @return array{headers: string[], row_count: int, samples: string[], automap: string[]}
     */
    public function analyze(string $path, string $ext): array
    {
        $reader = $this->makeReader($path, $ext);

        $headers = $reader->headers();
        $first   = $reader->rows(0, 1);
        $cells   = $first[0]['cells'] ?? [];

        $samples = [];
        $automap = [];
        foreach ($headers as $i => $header) {
            $samples[$i] = (string) ($cells[$i] ?? '');
            $automap[$i] = $ext === 'vcf'
                ? (ClientImportFields::keys()[$i] ?? '')
                : ClientImportFields::autoMap($header);
        }

        return [
            'headers'   => $headers,
            'row_count' => $reader->count(),
            'samples'   => $samples,
            'automap'   => $automap,
        ];
    }

    public function makeReader(string $path, string $ext): RowReader
    {
        return match (strtolower($ext)) {
            'vcf'         => new VcfRowReader($path),
            'xlsx', 'ods' => new XlsxRowReader($path, $ext),
            default       => new CsvRowReader($path),
        };
    }

    // -- Run ---------------------------------------------------------------

    /**
     * Process rows from the run's current offset until the time
     * budget or the file ends. Returns updated progress.
     */
    public function runChunk(string $token, array $state): array
    {
        NotificationSuppression::suppress(true);

        $reader = $this->makeReader($state['file'], $state['ext']);
        $maps   = $this->loadDedupeMaps();
        $start  = microtime(true);

        $offset   = (int) $state['offset'];
        $total    = (int) $state['total'];
        $counters = $state['counters'];
        $created  = $state['created_ids'];

        while ($offset < $total
            && (microtime(true) - $start) < self::CHUNK_BUDGET_SECONDS
        ) {
            $rows = $reader->rows($offset, self::READ_BATCH);
            if (empty($rows)) {
                $offset = $total;
                break;
            }

            foreach ($rows as $row) {
                $this->processRow($row, $state, $maps, $counters, $created);
                $offset++;

                if ((microtime(true) - $start) >= self::CHUNK_BUDGET_SECONDS) {
                    break;
                }
            }
        }

        NotificationSuppression::suppress(false);

        $state['offset']      = $offset;
        $state['counters']    = $counters;
        $state['created_ids'] = $created;
        $state['done']        = $offset >= $total;

        ImportContext::writeState($token, $state);

        return [
            'offset'   => $offset,
            'total'    => $total,
            'done'     => $state['done'],
            'counters' => $counters,
        ];
    }

    // -- Row pipeline ---------------------------------------------------------

    private function processRow(
        array $row,
        array $state,
        array &$maps,
        array &$counters,
        array &$created
    ): void {
        if (isset($row['error'])) {
            $counters['errors']++;
            $this->appendReport($state, $row['row'], 'error', $row['error'], []);
            return;
        }

        $cells = $row['cells'] ?? [];

        // Fully empty lines pass silently; offsets stay stable.
        if (empty(array_filter($cells, fn ($c) => trim((string) $c) !== ''))) {
            return;
        }

        [$fields, $warnings, $original] = $this->canonicalize($cells, $state['mapping']);

        $type = $this->resolveType($fields, $state['options']['type_strategy']);

        $hasIdentity = ($fields['first_name'] ?? '') !== ''
            || ($fields['last_name'] ?? '') !== ''
            || ($fields['company_name'] ?? '') !== ''
            || ($fields['dba'] ?? '') !== '';

        if (!$hasIdentity) {
            $counters['errors']++;
            $this->appendReport($state, $row['row'], 'error', 'No name or company in the row', $original);
            return;
        }

        // -- Duplicate detection: email first, then phone digits.
        $email  = strtolower(trim($fields['email'] ?? ''));
        $digits = preg_replace('/\D+/', '', $fields['phone'] ?? '');

        $contactHit = ($email !== '' ? ($maps['contact_email'][$email] ?? null) : null)
            ?? (strlen($digits) >= 10 ? ($maps['contact_phone'][$digits] ?? null) : null);

        if ($contactHit !== null) {
            $counters['skipped']++;
            $this->appendReport(
                $state,
                $row['row'],
                'skipped',
                'Matches a contact on ' . $contactHit['company'],
                $original
            );
            return;
        }

        $clientId = ($email !== '' ? ($maps['client_email'][$email] ?? null) : null)
            ?? (strlen($digits) >= 10 ? ($maps['client_phone'][$digits] ?? null) : null);

        if ($clientId !== null && $state['options']['duplicates'] === 'create') {
            // Deliberately importing anyway: the match is real but
            // not meaningful, which is the normal case for shared
            // household or office numbers.
            $clientId = null;
        }

        if ($clientId !== null) {
            $this->handleDuplicate((int) $clientId, $fields, $state, $row['row'], $original, $maps, $counters);
            return;
        }

        // -- Create through the standard path.
        $client = $this->createClient($type, $fields, $state['options'], $warnings);

        if ($client === null) {
            $counters['errors']++;
            $this->appendReport($state, $row['row'], 'error', 'Record could not be saved', $original);
            return;
        }

        $created[] = (int) $client->id;

        if ($client->isDraft()) {
            $counters['drafts']++;
        } else {
            $counters['created']++;

            if (!empty($state['options']['welcome'])) {
                WelcomeClientTrigger::queue($client);
            }
        }

        $this->registerCreatedKeys($maps, $client, $email, $digits);

        foreach ($warnings as $warning) {
            $counters['warnings']++;
            $this->appendReport($state, $row['row'], 'warning', $warning, $original);
        }
    }

    /**
     * Map raw cells to normalized canonical values.
     *
     * @return array{0: array<string, string>, 1: string[], 2: array<string, string>}
     */
    private function canonicalize(array $cells, array $mapping): array
    {
        $fields   = [];
        $warnings = [];
        $original = [];

        foreach ($mapping as $index => $key) {
            if ($key === '' || !ClientImportFields::has($key)) {
                continue;
            }

            $raw = trim((string) ($cells[$index] ?? ''));
            if ($raw === '') {
                continue;
            }

            $original[$key] = $raw;

            $result = ClientImportFields::normalize($key, $raw);

            if ($result['warning'] !== null) {
                $warnings[] = 'Row value: ' . $result['warning'];
            }
            if ($result['value'] !== null) {
                $fields[$key] = $result['value'];
            }
        }

        return [$fields, $warnings, $original];
    }

    private function resolveType(array $fields, string $strategy): string
    {
        if ($strategy === 'residential' || $strategy === 'commercial') {
            return $strategy;
        }

        if (($fields['type'] ?? '') !== '') {
            return $fields['type'];
        }

        return ($fields['company_name'] ?? '') !== '' ? 'commercial' : 'residential';
    }

    // -- Creation ----------------------------------------------------------

    /**
     * One client made from canonical fields, whole: the path every row
     * of a client import travels, and the one the move's Customers
     * card calls (ImportExport\Move\QuickBooksCustomers), so a client
     * the move makes is made exactly as an imported one is. $options
     * carries the status a row that names none is given.
     */
    public function createClient(
        string $type,
        array $fields,
        array $options,
        array &$warnings
    ): ?AbstractClient {
        $client = $type === 'commercial'
            ? new CommercialClient()
            : new ResidentialClient();

        $modelKeys = $type === 'commercial'
            ? ['company_name', 'dba', 'ein_tin', 'company_type', 'email', 'phone', 'fax', 'currency', 'tax_exempt', 'notes']
            : ['first_name', 'last_name', 'email', 'phone', 'fax', 'currency', 'tax_exempt', 'notes'];

        foreach ($modelKeys as $key) {
            if (($fields[$key] ?? '') !== '') {
                $this->assignClean($client, $key, $fields[$key], $warnings);
            }
        }

        $client->status = ($fields['status'] ?? '') !== ''
            ? $fields['status']
            : $options['status'];

        // Clean sub-record values against scratch instances before
        // the client persists, so a bad value drops instead of
        // stranding a half-created record.
        $contactClean = $type === 'commercial'
            ? $this->cleanSubRecord(new Contact(), self::CONTACT_FIELDS, $fields, $warnings)
            : [];

        $addressClean = $this->cleanSubRecord(
            new Address(),
            array_combine(self::ADDRESS_FIELDS, self::ADDRESS_FIELDS),
            $fields,
            $warnings
        );

        $client->draft = 1;

        if (!$client->save()) {
            return null;
        }

        if (!empty($contactClean)) {
            $contact = $client->addContact();
            foreach ($contactClean as $field => $value) {
                $contact->{$field} = $value;
            }
            $contact->save();
        }

        if (!empty($addressClean)) {
            $address = $client->address('primary');
            foreach ($addressClean as $field => $value) {
                $address->{$field} = $value;
            }
            $address->save();
        }

        $client->promoteIfReady();

        return $client;
    }

    /**
     * Sanitize and validate one field against the model's own
     * pipeline; a blocking value is dropped with a warning.
     */
    private function assignClean(
        AbstractModel $model,
        string $field,
        string $value,
        array &$warnings
    ): void {
        $clean  = $model->sanitizeField($field, $value);
        $result = $model->validateField($field, $clean);

        if ($result instanceof ValidationError && $result->blocksSave()) {
            $warnings[] = ClientImportFields::label($field) . ' dropped: ' . $result->message;
            return;
        }

        $model->{$field} = $clean;
    }

    /**
     * @param array<string, string> $fieldMap canonical key => model field
     * @return array<string, mixed> cleaned model values
     */
    private function cleanSubRecord(
        AbstractModel $scratch,
        array $fieldMap,
        array $fields,
        array &$warnings
    ): array {
        $clean = [];

        foreach ($fieldMap as $canonical => $modelField) {
            $value = $fields[$canonical] ?? '';
            if ($value === '') {
                continue;
            }

            $before = count($warnings);
            $this->assignClean($scratch, $modelField, $value, $warnings);

            if (count($warnings) === $before) {
                $clean[$modelField] = $scratch->{$modelField};
            }
        }

        return $clean;
    }

    // -- Duplicates -----------------------------------------------------------

    private function handleDuplicate(
        int $clientId,
        array $fields,
        array $state,
        int $rowNum,
        array $original,
        array &$maps,
        array &$counters
    ): void {
        $meta  = $maps['client_meta'][$clientId] ?? ['title' => 'existing client'];
        $title = $meta['title'] ?: 'existing client';

        if ($state['options']['duplicates'] === 'skip') {
            $counters['skipped']++;
            $this->appendReport($state, $rowNum, 'skipped', 'Duplicate of ' . $title, $original);
            return;
        }

        $client = ResidentialClient::repo()?->findAny($clientId);

        if (!$client instanceof AbstractClient || $client->isDeleted()) {
            $counters['skipped']++;
            $this->appendReport($state, $rowNum, 'skipped', 'Duplicate of ' . $title, $original);
            return;
        }

        $warnings = [];
        $wrote    = $this->fillBlanks($client, $fields, $warnings);

        if ($wrote) {
            $counters['updated']++;
            $this->registerCreatedKeys(
                $maps,
                $client,
                strtolower(trim($fields['email'] ?? '')),
                preg_replace('/\D+/', '', $fields['phone'] ?? '')
            );
        } else {
            $counters['skipped']++;
            $this->appendReport($state, $rowNum, 'skipped', 'Duplicate of ' . $title . ', nothing to fill', $original);
        }

        foreach ($warnings as $warning) {
            $counters['warnings']++;
            $this->appendReport($state, $rowNum, 'warning', $warning, $original);
        }
    }

    /**
     * Update mode: incoming non-empty values fill only empty
     * fields on the existing client, its primary contact, and
     * its primary address. Consent, verification, type, and
     * status are never touched. The move's Customers card fills a
     * client it matched through here too.
     */
    public function fillBlanks(AbstractClient $client, array $fields, array &$warnings): bool
    {
        $wrote = false;

        $modelKeys = $client instanceof CommercialClient
            ? ['company_name', 'dba', 'ein_tin', 'company_type', 'email', 'phone', 'fax', 'currency', 'notes']
            : ['first_name', 'last_name', 'email', 'phone', 'fax', 'currency', 'notes'];

        $dirty = false;
        foreach ($modelKeys as $key) {
            $incoming = $fields[$key] ?? '';
            if ($incoming === '' || trim((string) ($client->{$key} ?? '')) !== '') {
                continue;
            }

            $before = count($warnings);
            $this->assignClean($client, $key, $incoming, $warnings);
            if (count($warnings) === $before) {
                $dirty = true;
            }
        }

        if ($dirty && $client->save()) {
            $wrote = true;
        }

        if ($client instanceof CommercialClient
            && method_exists($client, 'primaryContact')
            && ($contact = $client->primaryContact())
        ) {
            $dirty = false;
            foreach (self::CONTACT_FIELDS as $canonical => $field) {
                $incoming = $fields[$canonical] ?? '';
                if ($incoming === '' || trim((string) ($contact->{$field} ?? '')) !== '') {
                    continue;
                }

                $before = count($warnings);
                $this->assignClean($contact, $field, $incoming, $warnings);
                if (count($warnings) === $before) {
                    $dirty = true;
                }
            }
            if ($dirty && $contact->save()) {
                $wrote = true;
            }
        }

        $address = $client->address('primary');
        $dirty   = false;
        foreach (self::ADDRESS_FIELDS as $field) {
            $incoming = $fields[$field] ?? '';
            if ($incoming === '' || trim((string) ($address->{$field} ?? '')) !== '') {
                continue;
            }

            $before = count($warnings);
            $this->assignClean($address, $field, $incoming, $warnings);
            if (count($warnings) === $before) {
                $dirty = true;
            }
        }
        if ($dirty && $address->save()) {
            $wrote = true;
        }

        $client->promoteIfReady();

        return $wrote;
    }

    // -- Dedupe maps ---------------------------------------------------------

    /**
     * @return array{client_email: array, client_phone: array, client_meta: array, contact_email: array, contact_phone: array}
     */
    private function loadDedupeMaps(): array
    {
        $maps = [
            'client_email'  => [],
            'client_phone'  => [],
            'client_meta'   => [],
            'contact_email' => [],
            'contact_phone' => [],
        ];

        $clientRepo = new ResidentialClientRepository();
        foreach ($clientRepo->dedupeRows() as $row) {
            $id = (int) $row['id'];

            $maps['client_meta'][$id] = [
                'type'  => (string) $row['type'],
                'title' => (string) ($row['title'] ?? ''),
            ];

            $email = strtolower(trim((string) ($row['email'] ?? '')));
            if ($email !== '') {
                $maps['client_email'][$email] ??= $id;
            }

            $digits = preg_replace('/\D+/', '', (string) ($row['phone_clean'] ?? ''));
            if (strlen($digits) >= 10) {
                $maps['client_phone'][$digits] ??= $id;
            }
        }

        foreach ((new ContactRepository())->dedupeRows() as $row) {
            $hit = [
                'client_id' => (int) $row['client_id'],
                'company'   => (string) ($row['company'] ?? 'a company'),
            ];

            $email = strtolower(trim((string) ($row['email'] ?? '')));
            if ($email !== '' && !isset($maps['client_email'][$email])) {
                $maps['contact_email'][$email] ??= $hit;
            }

            $digits = preg_replace('/\D+/', '', (string) ($row['phone'] ?? ''));
            if (strlen($digits) >= 10 && !isset($maps['client_phone'][$digits])) {
                $maps['contact_phone'][$digits] ??= $hit;
            }
        }

        return $maps;
    }

    private function registerCreatedKeys(
        array &$maps,
        AbstractClient $client,
        string $email,
        string $digits
    ): void {
        $id = (int) $client->id;

        $maps['client_meta'][$id] = [
            'type'  => (string) $client->type,
            'title' => (string) ($client->title ?? ''),
        ];

        if ($email !== '') {
            $maps['client_email'][$email] ??= $id;
        }
        if (strlen($digits) >= 10) {
            $maps['client_phone'][$digits] ??= $id;
        }
    }

    // -- Error report ------------------------------------------------------

    /** Append one ndjson line to the run's private sidecar. */
    private function appendReport(
        array $state,
        int $rowNum,
        string $level,
        string $reason,
        array $original
    ): void {
        $line = wp_json_encode([
            'row'    => $rowNum,
            'level'  => $level,
            'reason' => $reason,
            'values' => $original,
        ]);

        file_put_contents($state['errors_path'], $line . "\n", FILE_APPEND);
    }
}
