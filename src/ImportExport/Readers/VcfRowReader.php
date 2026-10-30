<?php
// src/ImportExport/Readers/VcfRowReader.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport\Readers;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\ImportExport\ClientImportFields;

/**
 * Minimal vCard reader for versions 2.1, 3.0, and 4.0.
 *
 * Multiple cards per file, BEGIN/END:VCARD delimited; a malformed
 * card becomes one error row and parsing continues. Line
 * unfolding covers leading space/tab continuations (3.0/4.0) and
 * quoted-printable soft breaks with trailing = (2.1). CHARSET
 * params are honored via mb_convert_encoding, QUOTED-PRINTABLE
 * via quoted_printable_decode. Parameter styles: bare 2.1
 * (TEL;CELL) and 3.0+ (TEL;TYPE=CELL). Grouped prefixes
 * (item1.TEL) are stripped. PHOTO, X-*, and unknown properties
 * are skipped.
 *
 * Rows come out already canonical: headers() are the canonical
 * field labels in registry order and every card yields cells in
 * that order, so the mapping step is identity for vCards.
 */
final class VcfRowReader implements RowReader
{
    /** @var array<int, array> Parsed cards or error entries. */
    private array $cards = [];

    /** @var string[] canonical keys in registry order */
    private array $keys;

    public function __construct(string $path)
    {
        $this->keys = ClientImportFields::keys();
        $this->parseFile((string) file_get_contents($path));
    }

    public function headers(): array
    {
        return array_values(ClientImportFields::labels());
    }

    public function count(): int
    {
        return count($this->cards);
    }

    public function rows(int $offset, int $limit): array
    {
        $rows = [];

        foreach (array_slice($this->cards, $offset, $limit, true) as $i => $card) {
            $entry = ['row' => $i + 1];

            if (isset($card['error'])) {
                $entry['error'] = $card['error'];
            } else {
                $entry['cells'] = array_map(
                    fn ($key) => (string) ($card[$key] ?? ''),
                    $this->keys
                );
            }

            $rows[] = $entry;
        }

        return $rows;
    }

    // -- File parsing --------------------------------------------------------

    private function parseFile(string $raw): void
    {
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3);
        }

        $lines   = preg_split('/\r\n|\n|\r/', $raw) ?: [];
        $current = null;

        foreach ($lines as $line) {
            $upper = strtoupper(trim($line));

            if ($upper === 'BEGIN:VCARD') {
                $current = [];
                continue;
            }

            if ($upper === 'END:VCARD') {
                if ($current !== null) {
                    $this->cards[] = $this->mapCard($current);
                }
                $current = null;
                continue;
            }

            if ($current === null || trim($line) === '') {
                continue;
            }

            // Unfold: continuation lines join the previous property.
            if (($line[0] === ' ' || $line[0] === "\t") && !empty($current)) {
                $current[count($current) - 1]['raw'] .= substr($line, 1);
                continue;
            }

            // 2.1 quoted-printable soft break: value ends with =.
            $last = empty($current) ? null : $current[count($current) - 1];
            if ($last !== null && $last['qp'] && str_ends_with($last['raw'], '=')) {
                $current[count($current) - 1]['raw'] =
                    substr($last['raw'], 0, -1) . $line;
                continue;
            }

            $current[] = [
                'raw' => $line,
                'qp'  => stripos($line, 'ENCODING=QUOTED-PRINTABLE') !== false
                      || preg_match('/;QUOTED-PRINTABLE[;:]/i', $line) === 1,
            ];
        }
    }

    /** @param array<int, array{raw: string, qp: bool}> $propLines */
    private function mapCard(array $propLines): array
    {
        $props = [];

        foreach ($propLines as $entry) {
            $prop = $this->parseProperty($entry['raw']);
            if ($prop !== null) {
                $props[] = $prop;
            }
        }

        if (empty($props)) {
            return ['error' => 'Card contained no readable properties'];
        }

        $card = [];

        $this->mapName($props, $card);
        $this->mapSingle($props, 'ORG', $card, 'company_name', firstComponent: true);
        $this->mapSingle($props, 'TITLE', $card, 'contact_title');
        $this->mapPhones($props, $card);
        $this->mapEmail($props, $card);
        $this->mapAddress($props, $card);
        $this->mapSingle($props, 'NOTE', $card, 'notes');

        if (!empty($card['company_name'])) {
            $card['type'] = 'commercial';
        }

        $hasIdentity = !empty($card['first_name'])
            || !empty($card['last_name'])
            || !empty($card['company_name']);

        return $hasIdentity ? $card : ['error' => 'Card has no name or organization'];
    }

    /**
     * @return array{name: string, params: array<int, string>, value: string}|null
     */
    private function parseProperty(string $line): ?array
    {
        $colon = strpos($line, ':');
        if ($colon === false) {
            return null;
        }

        $left  = substr($line, 0, $colon);
        $value = substr($line, $colon + 1);

        // Strip group prefixes (item1.TEL).
        if (($dot = strpos($left, '.')) !== false) {
            $left = substr($left, $dot + 1);
        }

        $parts  = explode(';', $left);
        $name   = strtoupper(trim(array_shift($parts)));
        $params = array_map('strtoupper', array_map('trim', $parts));

        if ($name === '' || $name === 'PHOTO' || str_starts_with($name, 'X-')) {
            return null;
        }

        $charset = 'UTF-8';
        $qp      = false;
        foreach ($params as $param) {
            if (str_starts_with($param, 'CHARSET=')) {
                $charset = substr($param, 8);
            }
            if ($param === 'ENCODING=QUOTED-PRINTABLE' || $param === 'QUOTED-PRINTABLE') {
                $qp = true;
            }
        }

        if ($qp) {
            $value = quoted_printable_decode($value);
        }
        if ($charset !== 'UTF-8') {
            $converted = @mb_convert_encoding($value, 'UTF-8', $charset);
            if (is_string($converted)) {
                $value = $converted;
            }
        }

        return ['name' => $name, 'params' => $params, 'value' => $value];
    }

    private function unescape(string $value): string
    {
        return str_replace(
            ['\\n', '\\N', '\\,', '\\;', '\\\\'],
            ["\n", "\n", ',', ';', '\\'],
            $value
        );
    }

    /** Split on unescaped semicolons. */
    private function components(string $value): array
    {
        $parts = preg_split('/(?<!\\\\);/', $value) ?: [];

        return array_map(fn ($p) => trim($this->unescape($p)), $parts);
    }

    // -- Property mapping ------------------------------------------------------

    private function find(array $props, string $name): array
    {
        return array_values(array_filter($props, fn ($p) => $p['name'] === $name));
    }

    private function mapName(array $props, array &$card): void
    {
        $n = $this->find($props, 'N');
        if (!empty($n)) {
            $parts = $this->components($n[0]['value']);
            if (($parts[0] ?? '') !== '') {
                $card['last_name'] = $parts[0];
            }
            if (($parts[1] ?? '') !== '') {
                $card['first_name'] = $parts[1];
            }
            if (!empty($card['first_name']) || !empty($card['last_name'])) {
                return;
            }
        }

        $fn = $this->find($props, 'FN');
        if (empty($fn)) {
            return;
        }

        $full  = trim($this->unescape($fn[0]['value']));
        $space = strrpos($full, ' ');

        if ($space === false) {
            $card['first_name'] = $full;
            return;
        }

        $card['first_name'] = trim(substr($full, 0, $space));
        $card['last_name']  = trim(substr($full, $space + 1));
    }

    private function mapSingle(
        array $props,
        string $name,
        array &$card,
        string $key,
        bool $firstComponent = false
    ): void {
        $found = $this->find($props, $name);
        if (empty($found)) {
            return;
        }

        $value = $firstComponent
            ? ($this->components($found[0]['value'])[0] ?? '')
            : trim($this->unescape($found[0]['value']));

        if ($value !== '') {
            $card[$key] = $value;
        }
    }

    private function mapPhones(array $props, array &$card): void
    {
        $tels = $this->find($props, 'TEL');

        $phone = null;
        foreach ($tels as $tel) {
            $params = implode(' ', $tel['params']);

            if (str_contains($params, 'FAX')) {
                $card['fax'] ??= trim($this->unescape($tel['value']));
                continue;
            }

            if (str_contains($params, 'CELL') || str_contains($params, 'PREF')) {
                $phone = trim($this->unescape($tel['value']));
                break;
            }

            $phone ??= trim($this->unescape($tel['value']));
        }

        if ($phone !== null && $phone !== '') {
            $card['phone'] = $phone;
        }
    }

    private function mapEmail(array $props, array &$card): void
    {
        $emails = $this->find($props, 'EMAIL');
        if (empty($emails)) {
            return;
        }

        $chosen = $emails[0];
        foreach ($emails as $email) {
            if (str_contains(implode(' ', $email['params']), 'PREF')) {
                $chosen = $email;
                break;
            }
        }

        $value = trim($this->unescape($chosen['value']));
        if ($value !== '') {
            $card['email'] = $value;
        }
    }

    private function mapAddress(array $props, array &$card): void
    {
        $adrs = $this->find($props, 'ADR');
        if (empty($adrs)) {
            return;
        }

        $preferType = !empty($card['company_name']) ? 'WORK' : 'HOME';

        $chosen = $adrs[0];
        foreach ($adrs as $adr) {
            if (str_contains(implode(' ', $adr['params']), $preferType)) {
                $chosen = $adr;
                break;
            }
        }

        // Components: pobox, extended, street, locality, region, postal, country.
        $parts = $this->components($chosen['value']);

        $street2 = trim(($parts[0] ?? '') . ' ' . ($parts[1] ?? ''));

        $map = [
            'street'   => $parts[2] ?? '',
            'street_2' => $street2,
            'city'     => $parts[3] ?? '',
            'state'    => $parts[4] ?? '',
            'zip'      => $parts[5] ?? '',
            'country'  => $parts[6] ?? '',
        ];

        foreach ($map as $key => $value) {
            if ($value !== '') {
                $card[$key] = $value;
            }
        }
    }
}
