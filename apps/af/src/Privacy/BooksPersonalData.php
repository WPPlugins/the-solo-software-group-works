<?php
// src/Privacy/BooksPersonalData.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Privacy;

defined('ABSPATH') || exit;

use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Af\Repository\VendorRepository;
use TSSG\Works\Privacy\PersonalData;
use TSSG\Works\Privacy\PrivacyTools;
use TSSG\Works\Privacy\Subject;

/**
 * What Books holds about a person: the vendors with the address a
 * request names, a contractor or a sole supplier among them, for
 * WordPress's privacy tools (core's Privacy\PrivacyTools; core
 * COMPLIANCE.md, Data subject rights).
 *
 * The tax ID is exported by its last four digits alone, as every
 * screen shows it: the export travels by email, and the whole number
 * is decrypted in Form1099Export and nowhere else. Erasure asks the
 * vendor's own deleteRefusal(): a vendor a bill, a payment, a credit,
 * an expense or a journal line names is a tax record and is kept with
 * that sentence, and one nothing names goes to the trash.
 */
final class BooksPersonalData implements PersonalData
{
    public static function key(): string
    {
        return 'books';
    }

    public static function label(): string
    {
        return __('Works Books suppliers', 'the-solo-software-group-works');
    }

    public static function identify(string $email): array
    {
        $phones  = [];
        $records = [];

        foreach (self::vendors($email) as $vendor) {
            $records[] = [get_class($vendor), (int) $vendor->id];
            $phones[]  = (string) ($vendor->phone ?? '');
        }

        return ['phones' => $phones, 'records' => $records];
    }

    public static function export(Subject $subject): array
    {
        $items = [];

        foreach (self::vendors($subject->email) as $vendor) {
            $items[] = PrivacyTools::item('tssg-books-vendors', __('Supplier records', 'the-solo-software-group-works'), 'tssg-books-vendor-' . (int) $vendor->id, [
                __('Name', 'the-solo-software-group-works')            => $vendor->name,
                __('Contact', 'the-solo-software-group-works')         => $vendor->contact_name,
                __('Email', 'the-solo-software-group-works')           => $vendor->email,
                __('Phone', 'the-solo-software-group-works')           => $vendor->phone,
                __('Website', 'the-solo-software-group-works')         => $vendor->website,
                __('Street', 'the-solo-software-group-works')          => trim($vendor->street . ' ' . $vendor->street_2),
                __('City', 'the-solo-software-group-works')            => $vendor->city,
                __('State', 'the-solo-software-group-works')           => $vendor->state,
                __('Zip', 'the-solo-software-group-works')             => $vendor->zip,
                __('Country', 'the-solo-software-group-works')         => $vendor->country,
                __('1099 contractor', 'the-solo-software-group-works') => (int) ($vendor->is_1099 ?? 0) === 1 ? __('Yes', 'the-solo-software-group-works') : '',
                __('Tax ID', 'the-solo-software-group-works')          => empty($vendor->tax_id_last4) ? '' : sprintf(
                    /* translators: %s: last four digits of a tax ID */
                    __('ending in %s', 'the-solo-software-group-works'),
                    $vendor->tax_id_last4
                ),
                __('Account number', 'the-solo-software-group-works')  => $vendor->account_number,
                __('Notes', 'the-solo-software-group-works')           => $vendor->notes,
                __('Added', 'the-solo-software-group-works')           => $vendor->created_at,
            ]);
        }

        return $items;
    }

    public static function erase(Subject $subject): array
    {
        $removed  = 0;
        $retained = 0;
        $messages = [];

        foreach (self::vendors($subject->email) as $vendor) {
            $refusal = $vendor->deleteRefusal();

            if ($refusal !== null) {
                $retained++;
                $messages[] = sprintf(
                    /* translators: %s: why the supplier cannot be deleted, such as "Acme has 3 bills. Archive it instead." */
                    __('A supplier record was kept for the business\'s tax records: %s', 'the-solo-software-group-works'),
                    $refusal
                );
                continue;
            }

            if ($vendor->isDeleted() || $vendor->delete()) {
                $removed++;
                $messages[] = sprintf(
                    /* translators: %s: supplier name */
                    __('Supplier %s was moved to the trash.', 'the-solo-software-group-works'),
                    $vendor->displayTitle()
                );
            }
        }

        return ['removed' => $removed, 'retained' => $retained, 'messages' => $messages];
    }

    public static function policy(): string
    {
        return '<h3>' . esc_html__('Suppliers and contractors', 'the-solo-software-group-works') . '</h3><p>'
            . esc_html__('If you supply this business, it keeps your name, contact details and address, and the bills, payments and credits between you. For a contractor it pays, it keeps what a year-end 1099 needs, your tax ID among it, stored encrypted. These are the business\'s tax records and are kept when you ask for your data to be erased; a supplier record that nothing names is moved to the trash.', 'the-solo-software-group-works')
            . '</p>';
    }

    /** @return Vendor[] every vendor with the address, archived, draft and trashed ones too */
    private static function vendors(string $email): array
    {
        if ($email === '') {
            return [];
        }

        $repo = new VendorRepository();

        return $repo->execute($repo->query()->filter('email', $email)->sortBy('created_at', 'ASC'));
    }
}
