<?php
// src/ImportExport/Presets/PaymentsPreset.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\ImportExport\Presets;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Repository\PaymentRepository;

/**
 * The cash record: one row per payment or refund. Refunds are
 * stored negative and export exactly as stored, so the column
 * sums to net cash received. Date basis is paid_at with a
 * created_at fallback for rows recorded without one.
 */
final class PaymentsPreset extends InvoiceExportPreset
{
    private const BATCH = 200;

    public static function id(): string
    {
        return 'payments';
    }

    public static function label(): string
    {
        return 'Payments and refunds';
    }

    public static function dateBasis(): string
    {
        return 'paid_at';
    }

    public function rootedOnInvoices(): bool
    {
        return false;
    }

    public function columns(array $options): array
    {
        return [
            'Date', 'Invoice Reference', 'Client', 'Type', 'Amount',
            'Method', 'Status', 'Reference Note',
            'Stripe Payment Intent', 'Stripe Refund ID', 'Currency',
        ];
    }

    public function streamOwn(array $scope, callable $emit): void
    {
        $repo = new PaymentRepository();
        $page = 1;

        while (true) {
            $rows = $repo->exportPage(
                $scope['date_from'] ?? '',
                $scope['date_to'] ?? '',
                $scope['invoice_ids'],
                self::BATCH,
                $page++
            );

            if (empty($rows)) {
                return;
            }

            AbstractClient::primeResolveCache(
                array_map(fn ($r) => (int) $r['client_id'], $rows)
            );

            foreach ($rows as $row) {
                $client = AbstractClient::resolveById((int) $row['client_id']);

                $emit([
                    $this->isoDate($row['paid_at'] ?: $row['created_at']),
                    (string) $row['reference_number'],
                    $client ? (string) ($client->title ?? '') : '',
                    (string) $row['type'],
                    $this->money($row['amount']),
                    (string) $row['method'],
                    (string) $row['status'],
                    (string) ($row['reference_note'] ?? ''),
                    (string) ($row['stripe_payment_intent'] ?? ''),
                    (string) ($row['stripe_refund_id'] ?? ''),
                    (string) ($row['currency'] ?? ''),
                ]);
            }
        }
    }
}
