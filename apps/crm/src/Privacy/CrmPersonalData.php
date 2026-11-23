<?php
// src/Privacy/CrmPersonalData.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Privacy;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\Contact;
use TSSG\Works\Crm\Repository\AddressRepository;
use TSSG\Works\Crm\Repository\ContactRepository;
use TSSG\Works\Crm\Repository\CreditNoteRepository;
use TSSG\Works\Crm\Repository\InvoiceRepository;
use TSSG\Works\Crm\Repository\MeetingRepository;
use TSSG\Works\Crm\Repository\PaymentRepository;
use TSSG\Works\Crm\Repository\ProjectRepository;
use TSSG\Works\Crm\Repository\QuoteRepository;
use TSSG\Works\Crm\Repository\ResidentialClientRepository;
use TSSG\Works\Crm\Repository\SurveyAnswerRepository;
use TSSG\Works\Crm\Repository\SurveyQuestionRepository;
use TSSG\Works\Crm\Repository\SurveyResponseRepository;
use TSSG\Works\Crm\Repository\TestimonialRepository;
use TSSG\Works\Data\SmsConsentTier;
use TSSG\Works\Privacy\PersonalData;
use TSSG\Works\Privacy\PrivacyTools;
use TSSG\Works\Privacy\Subject;
use TSSG\Works\Repository\AbstractRepository;
use TSSG\Works\Settings\SettingKeys;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Utils\FormatUtils;

/**
 * What the CRM holds about a person, for WordPress's privacy tools
 * (core's Privacy\PrivacyTools; COMPLIANCE.md, Data subject rights).
 * The person is every client whose email address the request names
 * and every contact of a business client who has it. A client's
 * documents are theirs; a contact's are the ones addressed to them.
 * Trashed and draft records are read too, since they are still held.
 *
 * Erasure keeps what the business keeps for its accounts: a client an
 * invoice, a proposal, a credit note or a job names is kept with them,
 * and so is a contact a document is addressed to, each with a sentence
 * that says what names it. A client or contact nothing names goes to
 * the trash, which CleanupSoftDeletedRecords empties after its days,
 * and the client's testimonials and survey answers, kept for nothing
 * but their own sake, are deleted. What core logs against these
 * records (messages, texts, the client's own actions) core's
 * MessageRecords erases, from what identify() finds here.
 */
final class CrmPersonalData implements PersonalData
{
    public static function key(): string
    {
        return 'crm';
    }

    public static function label(): string
    {
        return __('Works CRM clients and contacts', 'the-solo-software-group-works');
    }

    public static function identify(string $email): array
    {
        $phones  = [];
        $records = [];
        $clients = [];

        foreach (self::clients($email) as $client) {
            $records[] = [get_class($client), (int) $client->id];
            $clients[] = (int) $client->id;
            $phones[]  = (string) ($client->phone_clean ?? '');
        }
        foreach (self::contacts($email) as $contact) {
            $records[] = [get_class($contact), (int) $contact->id];
            $phones[]  = (string) ($contact->phone_clean ?? '');
        }

        return ['phones' => $phones, 'records' => $records, 'clients' => $clients];
    }

    // -- Export

    public static function export(Subject $subject): array
    {
        $clients    = self::clients($subject->email);
        $contacts   = self::contacts($subject->email);
        $clientIds  = array_map(static fn ($client): int => (int) $client->id, $clients);
        $contactIds = array_map(static fn ($contact): int => (int) $contact->id, $contacts);
        $items      = [];

        foreach ($clients as $client) {
            $items[] = PrivacyTools::item('tssg-crm-clients', __('Client records', 'the-solo-software-group-works'), 'tssg-crm-client-' . (int) $client->id, [
                __('Name', 'the-solo-software-group-works')                => $client->title,
                __('First name', 'the-solo-software-group-works')          => $client->first_name,
                __('Last name', 'the-solo-software-group-works')           => $client->last_name,
                __('Company', 'the-solo-software-group-works')             => $client->company_name,
                __('Trading as', 'the-solo-software-group-works')          => $client->dba,
                __('Email', 'the-solo-software-group-works')               => $client->email,
                __('Email verified', 'the-solo-software-group-works')      => $client->email_verified_at,
                __('Phone', 'the-solo-software-group-works')               => $client->phone,
                __('Fax', 'the-solo-software-group-works')                 => $client->fax,
                __('Notes', 'the-solo-software-group-works')               => $client->notes,
                __('Status', 'the-solo-software-group-works')              => $client->status,
                __('Text messages', 'the-solo-software-group-works')       => empty($client->sms_consent_tier) ? '' : SmsConsentTier::label($client->sms_consent_tier),
                __('Agreed to texts', 'the-solo-software-group-works')     => trim($client->sms_optin_at . ' ' . $client->sms_optin_ip),
                __('Agreed to marketing', 'the-solo-software-group-works') => (int) ($client->marketing_optin ?? 0) === 1 ? trim($client->marketing_optin_at . ' ' . $client->marketing_optin_ip) : '',
                __('Added', 'the-solo-software-group-works')               => $client->created_at,
            ]);
        }

        foreach ($contacts as $contact) {
            $items[] = PrivacyTools::item('tssg-crm-contacts', __('Contact records', 'the-solo-software-group-works'), 'tssg-crm-contact-' . (int) $contact->id, [
                __('Name', 'the-solo-software-group-works')                => $contact->fullName(),
                __('Job title', 'the-solo-software-group-works')           => $contact->title,
                __('Company', 'the-solo-software-group-works')             => self::companyOf($contact),
                __('Email', 'the-solo-software-group-works')               => $contact->email,
                __('Email verified', 'the-solo-software-group-works')      => $contact->email_verified_at,
                __('Phone', 'the-solo-software-group-works')               => $contact->phone,
                __('Fax', 'the-solo-software-group-works')                 => $contact->fax,
                __('Text messages', 'the-solo-software-group-works')       => empty($contact->sms_consent_tier) ? '' : SmsConsentTier::label($contact->sms_consent_tier),
                __('Agreed to texts', 'the-solo-software-group-works')     => trim($contact->sms_optin_at . ' ' . $contact->sms_optin_ip),
                __('Agreed to marketing', 'the-solo-software-group-works') => (int) ($contact->marketing_optin ?? 0) === 1 ? trim($contact->marketing_optin_at . ' ' . $contact->marketing_optin_ip) : '',
                __('Added', 'the-solo-software-group-works')               => $contact->created_at,
            ]);
        }

        foreach ((new AddressRepository())->forClients($clientIds) as $address) {
            $items[] = PrivacyTools::item('tssg-crm-addresses', __('Addresses', 'the-solo-software-group-works'), 'tssg-crm-address-' . (int) $address->id, [
                __('Street', 'the-solo-software-group-works')  => trim($address->street . ' ' . $address->street_2),
                __('City', 'the-solo-software-group-works')    => $address->city,
                __('State', 'the-solo-software-group-works')   => $address->state,
                __('Zip', 'the-solo-software-group-works')     => $address->zip,
                __('Country', 'the-solo-software-group-works') => $address->country,
            ]);
        }

        foreach (self::addressedTo(new QuoteRepository(), $clientIds, $contactIds) as $proposal) {
            $items[] = PrivacyTools::item('tssg-crm-proposals', __('Proposals', 'the-solo-software-group-works'), 'tssg-crm-proposal-' . (int) $proposal->id, [
                __('Reference', 'the-solo-software-group-works')    => $proposal->reference_number,
                __('Title', 'the-solo-software-group-works')        => $proposal->title,
                __('Status', 'the-solo-software-group-works')       => $proposal->status,
                __('Total', 'the-solo-software-group-works')        => FormatUtils::currency($proposal->total, $proposal->effectiveCurrency()),
                __('Sent', 'the-solo-software-group-works')         => $proposal->sent_at,
                __('Accepted', 'the-solo-software-group-works')     => $proposal->accepted_at,
                __('Declined', 'the-solo-software-group-works')     => $proposal->rejected_at,
                __('Reason given', 'the-solo-software-group-works') => $proposal->reject_reason,
                __('Signature', 'the-solo-software-group-works')    => self::signature((string) ($proposal->client_signature ?? '')),
                __('Name signed', 'the-solo-software-group-works')  => $proposal->client_printed_name,
                __('Signed', 'the-solo-software-group-works')       => $proposal->client_signed_at,
                __('Signed from', 'the-solo-software-group-works')  => $proposal->client_signed_ip,
                __('Signed with', 'the-solo-software-group-works')  => $proposal->client_signed_ua,
            ]);
        }

        $invoiceRefs     = [];
        $invoiceCurrency = [];
        foreach (self::addressedTo(new InvoiceRepository(), $clientIds, $contactIds) as $invoice) {
            $currency                            = $invoice->effectiveCurrency();
            $invoiceRefs[(int) $invoice->id]     = (string) $invoice->reference_number;
            $invoiceCurrency[(int) $invoice->id] = $currency;

            $items[] = PrivacyTools::item('tssg-crm-invoices', __('Invoices', 'the-solo-software-group-works'), 'tssg-crm-invoice-' . (int) $invoice->id, [
                __('Reference', 'the-solo-software-group-works')   => $invoice->reference_number,
                __('Title', 'the-solo-software-group-works')       => $invoice->title,
                __('Status', 'the-solo-software-group-works')      => $invoice->status,
                __('Issued', 'the-solo-software-group-works')      => $invoice->issue_date,
                __('Due', 'the-solo-software-group-works')         => $invoice->due_date,
                __('Total', 'the-solo-software-group-works')       => FormatUtils::currency($invoice->total, $currency),
                __('Paid', 'the-solo-software-group-works')        => FormatUtils::currency($invoice->amount_paid, $currency),
                __('Balance due', 'the-solo-software-group-works') => FormatUtils::currency($invoice->balance_due, $currency),
            ]);
        }

        foreach (self::rowsWhere(new PaymentRepository(), 'invoice_id', array_keys($invoiceRefs)) as $payment) {
            $items[] = PrivacyTools::item('tssg-crm-payments', __('Payments and refunds', 'the-solo-software-group-works'), 'tssg-crm-payment-' . (int) $payment->id, [
                __('Invoice', 'the-solo-software-group-works') => $invoiceRefs[(int) $payment->invoice_id] ?? '',
                __('Kind', 'the-solo-software-group-works')    => $payment->type,
                __('Amount', 'the-solo-software-group-works')  => FormatUtils::currency($payment->amount, $invoiceCurrency[(int) $payment->invoice_id] ?? null),
                __('Method', 'the-solo-software-group-works')  => $payment->method,
                __('Status', 'the-solo-software-group-works')  => $payment->status,
                __('Date', 'the-solo-software-group-works')    => $payment->paid_at ?: $payment->created_at,
                __('Reason', 'the-solo-software-group-works')  => $payment->refund_reason,
            ]);
        }

        foreach (self::rowsWhere(new CreditNoteRepository(), 'client_id', $clientIds) as $credit) {
            $items[] = PrivacyTools::item('tssg-crm-credits', __('Credit notes', 'the-solo-software-group-works'), 'tssg-crm-credit-' . (int) $credit->id, [
                __('Reference', 'the-solo-software-group-works') => $credit->reference_number,
                __('Amount', 'the-solo-software-group-works')    => FormatUtils::currency($credit->amount),
                __('Status', 'the-solo-software-group-works')    => $credit->status,
                __('Reason', 'the-solo-software-group-works')    => $credit->reason,
                __('Issued', 'the-solo-software-group-works')    => $credit->issued_on ?: $credit->created_at,
            ]);
        }

        foreach (self::addressedTo(new MeetingRepository(), $clientIds, $contactIds) as $meeting) {
            $items[] = PrivacyTools::item('tssg-crm-meetings', __('Meetings', 'the-solo-software-group-works'), 'tssg-crm-meeting-' . (int) $meeting->id, [
                __('Title', 'the-solo-software-group-works')        => $meeting->title,
                __('Date', 'the-solo-software-group-works')         => trim($meeting->proposed_date . ' ' . $meeting->proposed_time),
                __('Where', 'the-solo-software-group-works')        => $meeting->location,
                __('Status', 'the-solo-software-group-works')       => $meeting->status,
                __('Reason given', 'the-solo-software-group-works') => $meeting->reject_reason,
            ]);
        }

        foreach (self::addressedTo(new ProjectRepository(), $clientIds, $contactIds) as $job) {
            $items[] = PrivacyTools::item('tssg-crm-jobs', __('Jobs', 'the-solo-software-group-works'), 'tssg-crm-job-' . (int) $job->id, [
                __('Reference', 'the-solo-software-group-works') => $job->reference_number,
                __('Title', 'the-solo-software-group-works')     => $job->title,
                __('Status', 'the-solo-software-group-works')    => $job->status,
                __('Started', 'the-solo-software-group-works')   => $job->start_date,
            ]);
        }

        foreach (self::rowsWhere(new TestimonialRepository(), 'client_id', $clientIds) as $testimonial) {
            $items[] = PrivacyTools::item('tssg-crm-testimonials', __('Testimonials', 'the-solo-software-group-works'), 'tssg-crm-testimonial-' . (int) $testimonial->id, [
                __('Shown as', 'the-solo-software-group-works') => $testimonial->display_name,
                __('Rating', 'the-solo-software-group-works')   => $testimonial->rating,
                __('Title', 'the-solo-software-group-works')    => $testimonial->title,
                __('Words', 'the-solo-software-group-works')    => $testimonial->body,
                __('Status', 'the-solo-software-group-works')   => $testimonial->status,
                __('Given', 'the-solo-software-group-works')    => $testimonial->submitted_at,
            ]);
        }

        return array_merge($items, self::surveyItems($clientIds));
    }

    /** One item per survey the client answered, each answer a field under its question. */
    private static function surveyItems(array $clientIds): array
    {
        $responses = self::rowsWhere(new SurveyResponseRepository(), 'client_id', $clientIds);
        if ($responses === []) {
            return [];
        }

        $answers = self::rowsWhere(new SurveyAnswerRepository(), 'response_id', array_map(static fn ($row): int => (int) $row->id, $responses));

        $questions = [];
        foreach (self::rowsWhere(new SurveyQuestionRepository(), 'id', array_map(static fn ($row): int => (int) $row->question_id, $answers)) as $question) {
            $questions[(int) $question->id] = (string) $question->question_text;
        }

        $byResponse = [];
        foreach ($answers as $answer) {
            $byResponse[(int) $answer->response_id][$questions[(int) $answer->question_id] ?? ('#' . (int) $answer->question_id)] = $answer->answer_value;
        }

        $items = [];
        foreach ($responses as $response) {
            $items[] = PrivacyTools::item('tssg-crm-surveys', __('Survey answers', 'the-solo-software-group-works'), 'tssg-crm-survey-' . (int) $response->id, [
                __('Answered', 'the-solo-software-group-works') => $response->completed_at,
            ] + ($byResponse[(int) $response->id] ?? []));
        }

        return $items;
    }

    private static function signature(string $signature): string
    {
        if ($signature === '') {
            return '';
        }

        return str_starts_with($signature, 'data:image')
            ? __('Drawn signature on file', 'the-solo-software-group-works')
            : $signature;
    }

    // -- Erasure

    public static function erase(Subject $subject): array
    {
        $removed  = 0;
        $retained = 0;
        $messages = [];
        $clients  = self::clients($subject->email);

        foreach ($clients as $client) {
            $name  = (string) ($client->title ?: $client->email);
            $named = self::namedBy('client_id', (int) $client->id);

            if ($named !== '') {
                $retained++;
                $messages[] = sprintf(
                    /* translators: 1: client name, 2: the documents that name it, such as "2 invoices and 1 proposal" */
                    __('%1$s was kept with %2$s, which the business keeps for its accounts. Delete the client by hand once they no longer need to be kept.', 'the-solo-software-group-works'),
                    $name,
                    $named
                );
                continue;
            }

            if ($client->isDeleted() || $client->delete()) {
                $removed++;
                $messages[] = self::trashedSentence($name);

                // An address's key to its client is set to null when the
                // client is purged, so the street would outlive it; the
                // client's contacts, meetings, testimonials and survey
                // answers go with it by their own keys.
                foreach ((new AddressRepository())->forClients([(int) $client->id]) as $address) {
                    $address->delete();
                }
            }
        }

        foreach (self::contacts($subject->email) as $contact) {
            $name  = $contact->fullName() ?: (string) $contact->email;
            $named = self::namedBy('contact_id', (int) $contact->id);

            if ($named !== '') {
                $retained++;
                $messages[] = sprintf(
                    /* translators: 1: contact name, 2: the documents addressed to them, such as "2 invoices" */
                    __('%1$s was kept with %2$s addressed to them, which the business keeps for its accounts.', 'the-solo-software-group-works'),
                    $name,
                    $named
                );
                continue;
            }

            if ($contact->isDeleted() || self::removeContact($contact)) {
                $removed++;
                $messages[] = self::trashedSentence($name);
            }
        }

        $clientIds = array_map(static fn ($client): int => (int) $client->id, $clients);
        $words     = 0;
        foreach ([new TestimonialRepository(), new SurveyResponseRepository()] as $repo) {
            foreach (self::rowsWhere($repo, 'client_id', $clientIds) as $record) {
                if ($record->isDeleted() || $record->delete()) {
                    $words++;
                }
            }
        }

        if ($words > 0) {
            $removed += $words;
            $messages[] = sprintf(
                /* translators: %d: number of testimonials and survey answers */
                _n('%d testimonial or survey answer was deleted.', '%d testimonials and survey answers were deleted.', $words, 'the-solo-software-group-works'),
                $words
            );
        }

        return ['removed' => $removed, 'retained' => $retained, 'messages' => $messages];
    }

    /**
     * The documents that name a client or are addressed to a contact,
     * as a phrase ("2 invoices and 1 proposal"), or '' for none. Every
     * row counts, a trashed or draft one too, since it is still kept.
     */
    private static function namedBy(string $column, int $id): string
    {
        $counts = [
            'invoices'  => self::countWhere(new InvoiceRepository(), $column, $id),
            'proposals' => self::countWhere(new QuoteRepository(), $column, $id),
            'jobs'      => self::countWhere(new ProjectRepository(), $column, $id),
            'credits'   => $column === 'client_id' ? self::countWhere(new CreditNoteRepository(), $column, $id) : 0,
        ];

        $parts = [];
        foreach ($counts as $kind => $count) {
            if ($count < 1) {
                continue;
            }

            $parts[] = match ($kind) {
                /* translators: %d: number of invoices */
                'invoices'  => sprintf(_n('%d invoice', '%d invoices', $count, 'the-solo-software-group-works'), $count),
                /* translators: %d: number of proposals */
                'proposals' => sprintf(_n('%d proposal', '%d proposals', $count, 'the-solo-software-group-works'), $count),
                /* translators: %d: number of jobs */
                'jobs'      => sprintf(_n('%d job', '%d jobs', $count, 'the-solo-software-group-works'), $count),
                /* translators: %d: number of credit notes */
                'credits'   => sprintf(_n('%d credit note', '%d credit notes', $count, 'the-solo-software-group-works'), $count),
            };
        }

        if ($parts === []) {
            return '';
        }

        $last = array_pop($parts);

        return $parts === [] ? $last : implode(', ', $parts) . ' ' . __('and', 'the-solo-software-group-works') . ' ' . $last;
    }

    private static function trashedSentence(string $name): string
    {
        $days = Settings::int(SettingKeys::SOFT_DELETE_RETENTION_DAYS, 30);

        return $days > 0
            ? sprintf(
                /* translators: 1: client or contact name, 2: number of days */
                __('%1$s was moved to the trash, which deletes it for good after %2$d days.', 'the-solo-software-group-works'),
                $name,
                $days
            )
            : sprintf(
                /* translators: %s: client or contact name */
                __('%s was moved to the trash. Empty the trash to delete it for good.', 'the-solo-software-group-works'),
                $name
            );
    }

    /**
     * A contact to the trash, as the client page's delete does
     * (ContactHandler::delete()): when it was the primary contact, the
     * next one takes its place.
     */
    private static function removeContact(Contact $contact): bool
    {
        if (!$contact->delete()) {
            return false;
        }

        if ($contact->isPrimary()) {
            $repo      = new ContactRepository();
            $remaining = $repo->findByClientId((int) $contact->client_id);

            if ($remaining !== []) {
                $repo->setPrimary((int) $contact->client_id, (int) $remaining[0]->id);
            }
        }

        return true;
    }

    // -- Policy

    public static function policy(): string
    {
        $days = Settings::int(SettingKeys::SOFT_DELETE_RETENTION_DAYS, 30);

        return '<h3>' . esc_html__('Clients', 'the-solo-software-group-works') . '</h3><p>'
            . esc_html__('If you are a client of this business, it keeps your name, email address, phone number, postal addresses and any notes about you; the proposals, invoices, receipts and credit notes it sends you and the payments you make; the meetings and jobs it arranges with you; and any survey answers or testimonial you give. If you pay by card, the payment is taken by Stripe, and only its amount, date and Stripe\'s reference are kept here. When you sign a proposal, your signature, the name you typed, the time, and your IP address and browser are kept as the record of the agreement.', 'the-solo-software-group-works')
            . '</p><p>'
            . esc_html(sprintf(
                /* translators: %d: number of days */
                __('Invoices, payments, credit notes, proposals and jobs are the business\'s accounting records and are kept when you ask for your data to be erased, with your client record while they name it. A client record nothing names is moved to the trash and deleted after %d days, and your survey answers and testimonials are deleted.', 'the-solo-software-group-works'),
                max(0, $days)
            ))
            . '</p>';
    }

    // -- Reads

    /** @return AbstractClient[] every client with the address, of either type */
    private static function clients(string $email): array
    {
        if ($email === '') {
            return [];
        }

        $repo = new ResidentialClientRepository();

        return $repo->execute($repo->query()->filter('email', $email)->sortBy('created_at', 'ASC'));
    }

    /** @return Contact[] */
    private static function contacts(string $email): array
    {
        if ($email === '') {
            return [];
        }

        $repo = new ContactRepository();

        return $repo->execute($repo->query()->filter('email', $email)->sortBy('created_at', 'ASC'));
    }

    private static function companyOf(Contact $contact): string
    {
        return (string) (AbstractClient::resolveById((int) $contact->client_id)?->title ?? '');
    }

    /** The rows whose column is one of the ids, oldest first. */
    private static function rowsWhere(AbstractRepository $repo, string $column, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }

        return $repo->execute(
            $repo->query()
                ->wherePrepared($column . ' IN (' . implode(',', array_fill(0, count($ids), '%d')) . ')', ...$ids)
                ->sortBy('created_at', 'ASC')
        );
    }

    /** The documents of the clients or addressed to the contacts, oldest first. */
    private static function addressedTo(AbstractRepository $repo, array $clientIds, array $contactIds): array
    {
        $parts = [];
        $args  = [];

        foreach (['client_id' => $clientIds, 'contact_id' => $contactIds] as $column => $ids) {
            $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
            if ($ids !== []) {
                $parts[] = $column . ' IN (' . implode(',', array_fill(0, count($ids), '%d')) . ')';
                $args    = array_merge($args, $ids);
            }
        }

        if ($parts === []) {
            return [];
        }

        return $repo->execute(
            $repo->query()
                ->wherePrepared('(' . implode(' OR ', $parts) . ')', ...$args)
                ->sortBy('created_at', 'ASC')
        );
    }

    private static function countWhere(AbstractRepository $repo, string $column, int $id): int
    {
        return $repo->executeCount($repo->query()->filter($column, $id));
    }
}
