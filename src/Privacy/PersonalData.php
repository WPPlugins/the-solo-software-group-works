<?php
// src/Privacy/PersonalData.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Privacy;

defined('ABSPATH') || exit;

/**
 * One source of what Works holds about a person, answered to
 * WordPress's Export Personal Data and Erase Personal Data tools
 * through PrivacyTools. A request names an email address; what each
 * source finds for it (identify()) rides along as a Subject, so a
 * record keyed by a phone number or by a record's id is reached too.
 * Core lists its own sources and an app lists its own in
 * AbstractApp::privacySources().
 *
 * An eraser removes what is kept for the person's sake alone and
 * keeps what the business must keep, its accounts, its contracts and
 * its proof of consent, with a sentence for each kept record that
 * says why (COMPLIANCE.md, Data subject rights).
 */
interface PersonalData
{
    /** A stable key, unique among the sources, for WordPress's list of exporters and erasers. */
    public static function key(): string;

    /** The name the tools show for the source. */
    public static function label(): string;

    /**
     * What the source holds under the address that other sources key
     * their rows by: phone numbers (digits only), records by class and
     * id, and the ids of the clients the address is.
     *
     * @return array{phones?: list<string>, records?: list<array{0: string, 1: int}>, clients?: list<int>}
     */
    public static function identify(string $email): array;

    /** @return list<array{group_id: string, group_label: string, item_id: string, data: list<array{name: string, value: string}>}> */
    public static function export(Subject $subject): array;

    /** @return array{removed: int, retained: int, messages: list<string>} */
    public static function erase(Subject $subject): array;

    /** The source's paragraphs for the site's privacy policy guide, as HTML. */
    public static function policy(): string;
}
