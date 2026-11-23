<?php
// src/Data/SystemAccounts.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Data;

defined('ABSPATH') || exit;

/**
 * The sixteen accounts the posting rules address by system_key
 * (LEDGER.md 1.2), with the default name, type and subtype each is
 * created with. Both chart presets create every one of them; the
 * names are defaults a bookkeeper may change, the keys never move.
 */
final class SystemAccounts
{
    public const AR                = 'ar';
    public const AP                = 'ap';
    public const UNDEPOSITED       = 'undeposited';
    public const STRIPE_CLEARING   = 'stripe_clearing';
    public const STRIPE_FEES       = 'stripe_fees';
    public const SALES             = 'sales';
    public const LATE_FEES         = 'late_fees';
    public const DISCOUNTS         = 'discounts';
    public const RETURNS           = 'returns';
    public const TAX_PAYABLE       = 'tax_payable';
    public const CUSTOMER_DEPOSITS = 'customer_deposits';
    public const CUSTOMER_CREDITS  = 'customer_credits';
    public const OPENING_EQUITY    = 'opening_equity';
    public const RETAINED_EARNINGS = 'retained_earnings';
    public const OWNER_INVESTMENT  = 'owner_investment';
    public const OWNER_DRAWS       = 'owner_draws';

    /**
     * Entry shape: name, type, subtype, contra (true for an account
     * that reports inside its type with the opposite sign).
     *
     * @return array<string, array{name: string, type: string, subtype: string, contra: bool}>
     */
    public static function all(): array
    {
        return [
            self::AR                => ['name' => 'Accounts Receivable',          'type' => 'asset',     'subtype' => 'receivable',        'contra' => false],
            self::AP                => ['name' => 'Accounts Payable',             'type' => 'liability', 'subtype' => 'payable',           'contra' => false],
            self::UNDEPOSITED       => ['name' => 'Undeposited Funds',            'type' => 'asset',     'subtype' => 'undeposited',       'contra' => false],
            self::STRIPE_CLEARING   => ['name' => 'Stripe Clearing',              'type' => 'asset',     'subtype' => 'clearing',          'contra' => false],
            self::STRIPE_FEES       => ['name' => 'Merchant Fees',                'type' => 'expense',   'subtype' => 'expense',           'contra' => false],
            self::SALES             => ['name' => 'Sales',                        'type' => 'income',    'subtype' => 'sales',             'contra' => false],
            self::LATE_FEES         => ['name' => 'Late Fee Income',              'type' => 'income',    'subtype' => 'other_income',      'contra' => false],
            self::DISCOUNTS         => ['name' => 'Discounts Given',              'type' => 'income',    'subtype' => 'sales',             'contra' => true],
            self::RETURNS           => ['name' => 'Sales Returns and Allowances', 'type' => 'income',    'subtype' => 'sales',             'contra' => true],
            self::TAX_PAYABLE       => ['name' => 'Sales Tax Payable',            'type' => 'liability', 'subtype' => 'tax_payable',       'contra' => false],
            self::CUSTOMER_DEPOSITS => ['name' => 'Customer Deposits',            'type' => 'liability', 'subtype' => 'deposits',          'contra' => false],
            self::CUSTOMER_CREDITS  => ['name' => 'Customer Credits',             'type' => 'liability', 'subtype' => 'credits',           'contra' => false],
            self::OPENING_EQUITY    => ['name' => 'Opening Balance Equity',       'type' => 'equity',    'subtype' => 'opening_balance',   'contra' => false],
            self::RETAINED_EARNINGS => ['name' => 'Retained Earnings',            'type' => 'equity',    'subtype' => 'retained_earnings', 'contra' => false],
            self::OWNER_INVESTMENT  => ['name' => "Owner's Investment",           'type' => 'equity',    'subtype' => 'equity',            'contra' => false],
            self::OWNER_DRAWS       => ['name' => "Owner's Draws",                'type' => 'equity',    'subtype' => 'draws',             'contra' => true],
        ];
    }
}
