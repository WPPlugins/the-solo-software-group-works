<?php
// src/Repository/Traits/WritesLineTax.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Repository\Traits;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- the exception
// is caught by the upgrade runner and recorded; it is never written into HTML.

/**
 * The one write of a line's tax columns (CRM_V2.md, section 11), for
 * the three line item repositories. A line's rate, the amount it was
 * taxed on and its share of the tax are computed from its document,
 * not typed, so DocumentTax writes them here and not through the
 * model: a model save would run the line's own validators and hooks
 * for a change nobody made to the line.
 */
trait WritesLineTax
{
    /** The columns this write may touch, and nothing else on the row. */
    private const TAX_COLUMNS = ['taxable', 'tax_rate', 'tax_rate_ref', 'tax_base', 'tax_amount', 'line_kind'];

    /**
     * @param array<string, int|string|null> $columns any of TAX_COLUMNS; a null tax_rate_ref clears it
     */
    public function writeTax(int $id, array $columns): bool
    {
        $data = array_intersect_key($columns, array_flip(self::TAX_COLUMNS));
        if ($id <= 0 || $data === []) {
            return false;
        }

        $this->executeUpdate($this->query()->filter('id', $id), $data);

        return $this->db->last_error === '';
    }

    // -- 3.0.0 (CrmUpgradeSteps::copyInvoiceTaxToLines())

    /**
     * The documents that charged tax before per-line tax and whose
     * lines do not say so yet: a rate on the document and tax charged
     * on it, a line under it, and no line carrying a rate. A document
     * made since whose lines a person switched off charged no tax and
     * is left out (security pass 5, R6 M9). A document any line of which
     * already carries one has been through the per-line pass and is
     * left out, which is what makes the step safe to run again. In
     * id order from $afterId, so the step walks them in batches.
     *
     * @param  string $parentTable the documents' table, prefixed
     * @return list<array{id: string, tax_rate: string, tax_amount: string, discount_amount: string, discount_is_percent: string}>
     */
    public function parentsOwedLineTax(string $parentTable, int $afterId, int $limit): array
    {
        $key  = $this->parentForeignKey();
        $rows = $this->db->get_results($this->db->prepare(
            'SELECT d.id, d.tax_rate, d.tax_amount, d.discount_amount, d.discount_is_percent
               FROM %i AS d
              WHERE d.tax_rate > 0
                AND d.tax_amount > 0
                AND d.id > %d
                AND EXISTS (SELECT 1 FROM %i AS l WHERE l.%i = d.id AND l.deleted_at IS NULL)
                AND NOT EXISTS (SELECT 1 FROM %i AS t WHERE t.%i = d.id AND t.tax_rate > 0)
              ORDER BY d.id ASC
              LIMIT %d',
            $parentTable,
            $afterId,
            $this->table,
            $key,
            $this->table,
            $key,
            $limit
        ), ARRAY_A);

        return is_array($rows) ? $rows : [];
    }

    /**
     * The lines of every document that carries no rate become not
     * taxable: the document charged none of them tax. Throws on a
     * failed statement, so the step is recorded and retried.
     *
     * @param  string $parentTable the documents' table, prefixed
     * @return int    rows changed
     */
    public function untaxUnderUntaxedParents(string $parentTable): int
    {
        $result = $this->db->query($this->db->prepare(
            'UPDATE %i AS l
              INNER JOIN %i AS d ON d.id = l.%i
                SET l.taxable = 0,
                    l.updated_at = l.updated_at
              WHERE l.taxable = 1
                AND d.tax_rate = 0',
            $this->table,
            $parentTable,
            $this->parentForeignKey()
        ));

        if ($result === false) {
            throw new \RuntimeException('Line tax backfill failed: ' . $this->db->last_error);
        }

        return (int) $result;
    }
}
