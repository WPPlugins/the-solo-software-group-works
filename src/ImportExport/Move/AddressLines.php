<?php
// src/ImportExport/Move/AddressLines.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\ImportExport\Move;

defined('ABSPATH') || exit;

use TSSG\Works\Data\Countries;

/**
 * An address another product wrote as lines, read into the fields an
 * address has here (MOVE.md, Readers). QuickBooks hands a customer's
 * or a vendor's address over two ways: one cell holding the whole of
 * it ("4581 Finch St., Bayshore, CA 94326"), and, in a Desktop list
 * file, up to five lines of which the first is usually the party's
 * own name. Both end on the line that names the city, the state and
 * the postal code, which is the one line that can be told apart;
 * what stands before it is the street. The CRM's Customers card and
 * Books' Vendors card both read through it.
 *
 * Nothing is guessed past that. An address with no such line keeps
 * its first line as the street and the rest as its second line, so a
 * person finds what the file said and puts it right.
 *
 * A country is kept here as its two-letter code, and QuickBooks
 * writes it as a person typed it ("USA", "United States"):
 * countryCode() reads the spellings there is no doubt about and
 * answers nothing for the rest, which leaves the address on the
 * site's own country.
 */
final class AddressLines
{
    /** What people write for the countries a QuickBooks file names most, beside each one's own name and code. */
    private const COUNTRY_SPELLINGS = [
        'usa'                      => 'US',
        'u s a'                    => 'US',
        'u s'                      => 'US',
        'united states of america' => 'US',
        'america'                  => 'US',
        'uk'                       => 'GB',
        'u k'                      => 'GB',
        'great britain'            => 'GB',
        'england'                  => 'GB',
    ];

    /** "Bayshore, CA 94326", "Bayshore CA 94326-1234", "Toronto, ON M5V 2T6". */
    private const LOCALITY = '/^(?<city>[^,]+?),?\s+(?<state>[A-Za-z]{2})\.?\s+(?<zip>\d{5}(?:-\d{4})?|[A-Za-z]\d[A-Za-z]\s?\d[A-Za-z]\d)$/';

    /**
     * @param list<string> $lines the address as the file wrote it, a cell or a line each
     * @param list<string> $names the party's own names, which a list file repeats on the first line
     * @return array{street?: string, street_2?: string, city?: string, state?: string, zip?: string, country?: string}
     */
    public static function parse(array $lines, array $names = []): array
    {
        $parts = [];
        foreach ($lines as $line) {
            foreach (preg_split('/\r\n|\r|\n/', (string) $line) ?: [] as $piece) {
                $piece = trim($piece, " \t,");
                if ($piece !== '') {
                    $parts[] = $piece;
                }
            }
        }

        // One cell with commas and no line breaks: its commas are the breaks.
        if (count($parts) === 1 && substr_count($parts[0], ',') >= 2) {
            $parts = array_values(array_filter(array_map('trim', explode(',', $parts[0])), static fn(string $p): bool => $p !== ''));
            $parts = self::rejoinLocality($parts);
        }

        $folded = array_map(static fn(string $n): string => mb_strtolower(trim($n)), array_filter($names));
        if ($parts !== [] && in_array(mb_strtolower($parts[0]), $folded, true)) {
            array_shift($parts);
        }

        if ($parts === []) {
            return [];
        }

        $out = [];

        foreach ($parts as $at => $part) {
            if (preg_match(self::LOCALITY, $part, $m)) {
                $out['city']  = trim($m['city']);
                $out['state'] = strtoupper($m['state']);
                $out['zip']   = strtoupper($m['zip']);

                $after = array_slice($parts, $at + 1);
                if ($after !== []) {
                    $out['country'] = $after[0];
                }

                $parts = array_slice($parts, 0, $at);
                break;
            }
        }

        if ($parts !== []) {
            $out['street'] = array_shift($parts);
        }
        if ($parts !== []) {
            $out['street_2'] = implode(', ', $parts);
        }

        return $out;
    }

    /**
     * A country as its two-letter code: the code itself, the
     * country's name, or one of the spellings above. '' for anything
     * else.
     */
    public static function countryCode(string $raw): string
    {
        $text = trim($raw);
        if ($text === '') {
            return '';
        }

        $all  = Countries::all();
        $code = strtoupper($text);
        if (isset($all[$code])) {
            return $code;
        }

        $folded = trim((string) preg_replace('/[^a-z]+/', ' ', strtolower($text)));

        foreach ($all as $known => $name) {
            if (trim((string) preg_replace('/[^a-z]+/', ' ', strtolower((string) $name))) === $folded) {
                return (string) $known;
            }
        }

        return self::COUNTRY_SPELLINGS[$folded] ?? '';
    }

    /**
     * A cell split on its commas has its city and its state apart
     * ("Bayshore", "CA 94326"): put the pair back as one line.
     *
     * @param list<string> $parts
     * @return list<string>
     */
    private static function rejoinLocality(array $parts): array
    {
        $zip = '(\d{5}(-\d{4})?|[A-Za-z]\d[A-Za-z]\s?\d[A-Za-z]\d)';

        foreach ($parts as $at => $part) {
            if ($at > 0 && preg_match('/^[A-Za-z]{2}\.?\s+' . $zip . '$/', $part)) {
                $parts[$at - 1] .= ', ' . $part;
                unset($parts[$at]);

                return array_values($parts);
            }

            // The state and the postal code apart as well: "Menlo Park", "CA", "94304".
            if ($at > 0
                && preg_match('/^[A-Za-z]{2}\.?$/', $part)
                && preg_match('/^' . $zip . '$/', (string) ($parts[$at + 1] ?? ''))
            ) {
                $parts[$at - 1] .= ', ' . $part . ' ' . $parts[$at + 1];
                unset($parts[$at], $parts[$at + 1]);

                return array_values($parts);
            }
        }

        return $parts;
    }
}
