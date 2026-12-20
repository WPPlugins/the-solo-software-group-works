<?php
// src/Contracts/SendAudience.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Contracts;

defined('ABSPATH') || exit;

/**
 * The people a picked list is drawn from (MESSAGING.md, Sends; MAIL.md,
 * Part 25). A send to many asks its audience who there is, a page at a
 * time for the picker and every id the filters match for Select all
 * that match, and what reaches each person for this send. Core keeps
 * no list of people of its own: the CRM answers for its clients and
 * names its class in sendAudiences(), and core never names an app's
 * class.
 *
 * An audience answers what it holds and nothing about who is asking.
 * Sending\SendHandler holds the access, and fixes the list on the
 * server when the person confirms, so a send never trusts a posted
 * list.
 */
interface SendAudience
{
    /**
     * The two reasons the confirm reads, written as these words: a
     * person with no address at all on the channel picked is offered
     * the other channel in one press, where it reaches them ("Send
     * these 4 the text instead"). Any other reason, an opt-out above
     * all (decision 108), is left out and named, never offered.
     */
    public const NO_EMAIL = 'No email';
    public const NO_PHONE = 'No phone';

    /**
     * Two narrowings a picker adds beside the audience's own filters
     * (MAIL.md, Part 25, Picking who). The page never posts them:
     * Sends::filtersOf() drops a name the audience does not offer, and
     * SendHandler adds these as the kind's picker asks
     * (SendKind::picker()). ONLY_EMAILED keeps the people a send can
     * email at an address of their own; ONLY_CONSENTED keeps the people
     * who have not opted out of marketing email, by the rule the
     * marketing send applies. An audience answers both in page() and
     * idsFor(), so the list, its count and Select all agree.
     */
    public const ONLY_EMAILED   = 'only_emailed';
    public const ONLY_CONSENTED = 'only_consented';

    /** The app's slug, a dot and a word: 'crm.clients'. */
    public function key(): string;

    /** The audience's name on screen: 'Clients'. */
    public function label(): string;

    /**
     * The picker's filters, as the list's own. channel names the one a
     * filter is about, so a picker for a send that cannot go as it, or
     * that lists only people it can email, leaves the filter out.
     * placeholder is the words for any value, as the list's own
     * dropdown says them ("All Statuses").
     *
     * @return array<string, array{label: string, type: 'search'|'select'|'date_range', options?: array<string, string>, channel?: 'email'|'text', placeholder?: string}>
     */
    public function filters(): array;

    /**
     * One page for the picker, each row with what reaches the person for
     * this send. Nobody is left off a page for lacking an email or a
     * phone: the row says so instead.
     *
     * @return array{rows: list<array{id: int, name: string, email: string, phone: string, email_why: ?string, text_why: ?string}>, total: int}
     *         a *_why is null when that channel reaches them, else the reason in a few words
     */
    public function page(array $filters, int $page, int $perPage, string $kind): array;

    /**
     * Every id the filters match, at most $cap, read as page() reads
     * the same filters, narrowings included.
     *
     * @return list<int>
     */
    public function idsFor(array $filters, int $cap = 5000): array;

    /**
     * What reaches each of these people for this send. An id the
     * audience does not hold is left out.
     *
     * @return array<int, array{name: string, email_why: ?string, text_why: ?string}>
     */
    public function reach(array $ids, string $kind): array;

    /** The recipient a send is rendered for (the client), or null. */
    public function recipient(int $id): ?object;
}
