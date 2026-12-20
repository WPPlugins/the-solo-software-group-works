<?php
// src/Repository/CorrespondentRepository.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Repository;

defined('ABSPATH') || exit;

use TSSG\Works\Model\Correspondent;

/**
 * The address book's rows. An address is given in lower case, as it
 * is kept (Correspondent::cleanAddress()), and bound as it is
 * written: a filter cleans its value as text a person typed, which
 * would change an address that holds a percent sign.
 */
final class CorrespondentRepository extends AbstractRepository
{
    /** The most words of a term closest() matches; a To field is typed a name or an address. */
    private const WORDS = 4;

    /** The most addresses one statement is asked for. */
    private const CHUNK = 200;

    protected string $table = 'tssg_works_correspondents';
    protected ?string $modelClass = Correspondent::class;

    // -- The list

    protected function searchConfig(): ?SearchConfig
    {
        return new SearchConfig(
            columns: ['name', 'email', 'company', 'phone'],
            dateFields: ['created_at', 'updated_at', 'last_written_at'],
            defaultSortField: 'name',
            defaultSortDirection: 'ASC',
            emailColumn: 'email',
            phoneColumn: 'phone',
        );
    }

    // -- By address

    /**
     * The person who holds an address, or null. A person in the
     * Trash still holds theirs, so the caller that must not make a
     * second row for it asks for them too.
     */
    public function findByAddress(string $address, bool $includeDeleted = false): ?Correspondent
    {
        if ($address === '') {
            return null;
        }

        $query = $this->query()
            ->wherePrepared('email = %s', $address)
            ->limit(1);

        if (!$includeDeleted) {
            $query->excludeDeleted();
        }

        $rows = $this->execute($query);

        return ($rows[0] ?? null) instanceof Correspondent ? $rows[0] : null;
    }

    /**
     * The people in the address book who hold one of the addresses.
     * A person in the Trash is left out: they are in no To field and
     * their mail is a stranger's until they are restored.
     *
     * @param list<string> $addresses
     * @return Correspondent[]
     */
    public function findByAddresses(array $addresses): array
    {
        $addresses = array_values(array_unique(array_filter(
            array_map('strval', $addresses),
            static fn(string $address): bool => $address !== ''
        )));

        $found = [];

        foreach (array_chunk($addresses, self::CHUNK) as $chunk) {
            $marks = implode(', ', array_fill(0, count($chunk), '%s'));

            $found = array_merge($found, $this->execute(
                $this->query()
                    ->excludeDeleted()
                    ->excludeDrafts()
                    ->wherePrepared("email IN ({$marks})", ...$chunk)
            ));
        }

        return $found;
    }

    // -- For a To field

    /**
     * The people a typed term is closest to, the nearest first: every
     * word of it is in the name, the address or the company. The
     * person whose address is the term leads, then those whose name
     * or address begins with it, then the rest; within each, the
     * person written to last. Trashed people are left out.
     *
     * @return Correspondent[]
     */
    public function closest(string $term, int $limit): array
    {
        $term  = trim($term);
        $words = array_slice(preg_split('/\s+/', $term, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, self::WORDS);

        if ($words === [] || $limit <= 0) {
            return [];
        }

        $where  = [];
        $values = [$this->table];

        foreach ($words as $word) {
            $like    = '%' . $this->db->esc_like($word) . '%';
            $where[] = '(name LIKE %s OR email LIKE %s OR company LIKE %s)';

            array_push($values, $like, $like, $like);
        }

        $begins = $this->db->esc_like($term) . '%';

        array_push($values, $term, $begins, $begins, $limit);

        $rows = $this->db->get_results(
            $this->db->prepare(
                'SELECT * FROM %i
                 WHERE deleted_at IS NULL AND draft = 0 AND ' . implode(' AND ', $where) . '
                 ORDER BY CASE WHEN email = %s THEN 0 WHEN email LIKE %s OR name LIKE %s THEN 1 ELSE 2 END,
                          last_written_at DESC, name ASC, id ASC
                 LIMIT %d',
                $values
            ),
            ARRAY_A
        );

        return array_map(fn(array $row): Correspondent => $this->hydrateRow($row), $rows ?: []);
    }
}
