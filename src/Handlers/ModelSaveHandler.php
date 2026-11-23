<?php
// src/Handlers/ModelSaveHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\LocksWithParent;
use TSSG\Works\Crm\Components\ContactStatus;
use TSSG\Works\Crm\Model\AbstractClient;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Model\Address;
use TSSG\Works\Crm\Model\Invoice;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Crm\Model\ServiceLog;
use TSSG\Works\Crm\Model\ServiceVisit;
use TSSG\Works\Notifications\SentNotifierLog;
use TSSG\Works\Crm\Service\EmailVerificationService;
use TSSG\Works\Crm\Service\InvoiceService;
use TSSG\Works\Crm\Service\ProposalService;
use TSSG\Works\Crm\Triggers\RequestSmsOptinTrigger;
use TSSG\Works\Utils\DiscountUtils;
use TSSG\Works\Utils\FormatUtils;

/**
 * Autosaves a single field on any model. Field-level
 * dispatcher for the [data-field] blur flow in
 * model-save.js.
 *
 * POST: model_class, model_id, field, value, nonce.
 * Response includes title/status/is_draft so the frontend
 * can update the header and reveal draft-gated UI without
 * reloading, and stored where the save normalised what was
 * posted (a rate typed 19.999 is kept as 20.00), so a page can
 * show what the record holds and not what was typed.
 *
 * Client models also get recipient_state (the send-notifier
 * gating snapshot). An established client whose email is set or
 * changed gets a verification email; one whose phone number
 * changes may get an SMS opt-in request. Both are skipped while
 * the client is still a draft: the welcome at promotion already
 * carries the verification link, and re-minting here would
 * invalidate it.
 *
 * The consent move itself is not done here. It belongs to the
 * model, which is the only layer every write path goes through,
 * and it has to happen inside the same write that moves the
 * number. This handler used to revoke as well, and leaving that
 * beside the model hook produced two revocations for one change,
 * so the ledger read as if consent had moved twice. Only the
 * decision to ask again is left here, and even that is the
 * trigger's to make.
 *
 * Three writes are checked against the record as well as the
 * tier. A service log posts at the field tier, so a Servicer can
 * write the notes on their own visit's log, and
 * canActOn($log, 'log') is its real gate. A service's lead, time
 * and duration each move its upcoming visits, its client and
 * contact re-address every visit's reminders, other servicers'
 * included, and its plan link (proposal_id) decides which service
 * a plan's acceptance reschedules, so they (Service::MANAGE_FIELDS)
 * need canActOn($service, 'manage'): a manager or the current
 * lead. Without that any CRM User could make themselves lead and
 * take the lead scope over its visits and logs. ServiceVisit
 * declares no editable fields, but an Address does, and a visit's
 * jobsite override and a service's jobsite are addresses; the UI
 * saves them through AddressSaveHandler, and an Address posted
 * here gets the same manage check.
 *
 * Two checks hold for every model. A model an app owns
 * (Apps::ownerOfClass()) is behind that app's grant, the door the
 * app's own handlers stand behind through Apps::ownerOfHandler()
 * in doDispatch(); this handler takes the posted class, so it asks
 * here, and a CRM-only Works User cannot autosave a Books vendor's
 * field. Then a row-scoped record answers for its own rows with
 * the edit ability (Access::canActOn()), so a Servicer changes the
 * trips they drove and nobody else's, the way ListHandler asks
 * manage before a trash.
 */
final class ModelSaveHandler extends AbstractAjaxHandler
{
    use HandlesSaveSequence;

    protected static function nonceAction(): string
    {
        return 'tssg_model_save';
    }

    /**
     * Tier follows the posted model's module, except a service
     * log, which a Servicer may write and posts at the field tier.
     */
    protected static function capability(): string
    {
        return self::capabilityFromPostedFieldModel();
    }

    protected static function actions(): array
    {
        return ['tssg_autosave_field' => 'process'];
    }

    public static function process(): array
    {
        $modelClass = self::requireModelClass();
        $modelId    = static::requireInt('model_id');

        $field = self::optionalKey('field');
        if ($field === '') {
            self::throwGlobal('Missing field name.');
        }

        $model = $modelClass::find($modelId);

        if (is_a($modelClass, ServiceLog::class, true) || $model instanceof ServiceLog) {
            // A log's notes are a visit write, which a lapsed license
            // refuses as ServiceLogHandler's save does.
            if (!Access::allows(Access::FEATURE_SERVICES)) {
                self::throwGlobal(self::featureLockMessage(Access::FEATURE_SERVICES), 403);
            }

            // A missing log is refused as someone else's is, in the
            // same words, so a Servicer cannot probe which ids exist.
            if (!$model || !Access::canActOn($model, 'log')) {
                self::throwGlobal('You do not have permission to do that.', 403);
            }

            // A trashed log is read-only until it is restored, as its
            // page says.
            if ($model->isDeleted()) {
                self::throwGlobal('This log is in the trash.', 409);
            }
        }

        if (!$model) {
            self::throwGlobal('Record not found.', 404);
        }

        // A record in the trash is read-only until it is restored,
        // whatever its class: its page says so, and a save aimed at
        // it by id used to land all the same (a trashed invoice's
        // title, a trashed expense's memo).
        if ($model->isDeleted()) {
            self::throwGlobal('This record is in the trash. Restore it to change it.', 409);
        }

        $app = Apps::ownerOfClass($modelClass);
        if ($app !== null && !Access::hasApp($app)) {
            self::throwGlobal('You do not have access to the app this record belongs to.', 403);
        }

        // A record its page draws read-only answers why, after the app
        // is known to be the person's (AbstractModel::fieldSaveRefusal()).
        $refusal = $model->fieldSaveRefusal();
        if ($refusal !== null) {
            self::throwGlobal($refusal, 409);
        }

        // A line is saved by its document's own line handler, which
        // settles the document (its totals, a sent proposal revised);
        // no screen posts one here, and one written here settled
        // nothing (security pass 5, R7 C4, R6 M13).
        if ($model instanceof LocksWithParent) {
            self::throwGlobal('A line is saved from its document\'s editor.', 409);
        }

        if ($model instanceof Address && !Access::canActOn($model, 'manage')) {
            self::throwGlobal(
                $model->owner_type === ServiceVisit::ADDRESS_OWNER_TYPE
                    ? 'Only a manager or the service lead can change this visit.'
                    : "Only a manager or this service's lead can change that.",
                403
            );
        }

        // validateAssignedTo() still decides whether the new lead
        // can lead; this decides whether the caller may change it.
        if (
            $model instanceof Service
            && in_array($field, Service::MANAGE_FIELDS, true)
            && !Access::canActOn($model, 'manage')
        ) {
            self::throwGlobal("Only a manager or this service's lead can change that.", 403);
        }

        // The specific refusals above name what to do; a scoped record
        // the person may not edit at all is refused in the plain words.
        if (!Access::canActOn($model, 'edit')) {
            self::throwGlobal('You do not have permission to do that.', 403);
        }

        $value = self::postedFieldValue($model, $field);

        $isClient    = $model instanceof AbstractClient;
        $wasDraft    = $isClient ? $model->isDraft() : false;
        $emailBefore = $isClient ? trim((string) ($model->email ?? '')) : '';

        // A save can move the record's status on its own (an edit to
        // a sent proposal revises it), and the page refreshes the
        // regions that status gates when it does.
        $statusBefore = $model->status ?? null;

        $result = self::runSaveSequence($model, $field, $value);

        $clientExtras = [];
        if ($isClient) {
            $clientExtras['recipient_state'] = $model->recipientState();

            if ($field === 'email') {
                self::maybeSendVerification($model, $emailBefore, $wasDraft);
            }

            if ($field === 'phone' && class_exists(RequestSmsOptinTrigger::class)) {
                RequestSmsOptinTrigger::afterPhoneChange($model, $wasDraft);
            }

            $clientExtras['status_html'] = ContactStatus::renderFor(
                $model,
                $field,
                $model->isDraft()
            );
        }

        // Welcome and the opt-in request fire from the promotion hook,
        // several frames below this handler, so they report themselves
        // rather than returning a value up through the save sequence.
        $clientExtras['sent_message'] = SentNotifierLog::message();

        $totalsExtras = self::maybeRecomputeTotals($model, $field);

        return self::mergeWarning(array_merge([
            'message'  => 'Saved.',
            'field'    => $field,
            'title'    => method_exists($model, 'displayTitle')
                            ? $model->displayTitle()
                            : ($model->title ?? null),
            'status'   => $model->status ?? null,
            'status_changed' => ($model->status ?? null) !== $statusBefore,
            'is_draft' => method_exists($model, 'isDraft')
                            ? $model->isDraft()
                            : null,
            'stored'   => self::storedWhereNormalised($modelClass, $model, $field, $value),
        ], $clientExtras, $totalsExtras), $result);
    }

    /**
     * The field as the record holds it, when that is not what was
     * posted: a money field rounds and gains its cents, a figure
     * that is no figure is kept as nothing. Read from the stored
     * row, so it is the text a reload of the page would print; null
     * when the two read alike. A field the model holds as text and
     * that came back as posted costs no read, which is nearly every
     * save; a figure is read, since 1685 and 1685.00 are one amount
     * and two texts.
     */
    private static function storedWhereNormalised(string $modelClass, object $model, string $field, mixed $posted): ?string
    {
        $held = $model->$field ?? null;

        if (!is_scalar($posted) || ($held !== null && !is_scalar($held))) {
            return null;
        }

        if (!is_float($held) && (string) ($held ?? '') === (string) $posted) {
            return null;
        }

        $stored = $modelClass::find((int) $model->id)?->$field ?? null;

        if ($stored !== null && !is_scalar($stored)) {
            return null;
        }

        $text = (string) ($stored ?? '');

        return $text === (string) $posted ? null : $text;
    }

    /**
     * Auto-send a verification email when an established client's
     * address is first set or changed to a new valid one. Skipped
     * for clients that were a draft going into this save: the
     * welcome fired at promotion already carries the link, and
     * minting again would invalidate it.
     */
    private static function maybeSendVerification(
        AbstractClient $client,
        string $emailBefore,
        bool $wasDraft
    ): bool {
        if ($wasDraft) {
            return false;
        }

        $emailAfter = trim((string) ($client->email ?? ''));

        if ($emailAfter === '' || $emailAfter === $emailBefore) {
            return false;
        }

        if (!is_email($emailAfter) || !empty($client->email_verified_at)) {
            return false;
        }

        return EmailVerificationService::generateAndSend($client, $client);
    }

    
    /**
     * Recompute and return authoritative totals when a
     * totals-affecting field saves on an invoice or proposal.
     * Autosave persists the edited field but not the derived
     * subtotal/tax/total, so without this the stored totals
     * would lag behind manual discount and tax edits until the
     * next full document save -- list views and notifications
     * would read a stale total. recomputeTotals mutates the
     * model in place and saves, so the snapshot reads fresh
     * values with no reload.
     */
    private static function maybeRecomputeTotals(object $model, string $field): array
    {
        // A client that brings a rate of their own or a tax
        // exemption moved the document's tax in the model's own
        // save, which recomputed; the page redraws its tax controls.
        if ($field === 'client_id') {
            return method_exists($model, 'taxMovedWithClient') && $model->taxMovedWithClient()
                ? ['tax_changed' => true]
                : [];
        }

        $totalsFields = [
            'discount_amount',
            'discount_is_percent',
            'tax_rate',
            'tax_rate_ref',
            'include_tax',
            'currency',
        ];

        if (!in_array($field, $totalsFields, true)) {
            return [];
        }

        if ($model instanceof Invoice) {
            InvoiceService::recomputeTotals($model);
        } elseif ($model instanceof AbstractProposal) {
            ProposalService::recomputeTotals($model);
        } else {
            return [];
        }

        return ['totals' => self::totalsSnapshot($model)];
    }

    /**
     * Formatted totals payload the frontend paints over its
     * client-side estimate. Money formats through the record's
     * effective currency. balance_due is invoice-only.
     */
    private static function totalsSnapshot(object $model): array
    {
        $currency = method_exists($model, 'effectiveCurrency')
            ? $model->effectiveCurrency()
            : null;

        $discount = DiscountUtils::effective(
            (float) ($model->subtotal ?? 0),
            (float) ($model->discount_amount ?? 0),
            (bool)  ($model->discount_is_percent ?? false)
        );

        $snapshot = [
            'subtotal_label' => FormatUtils::currency($model->subtotal ?? 0, $currency),
            'discount_label' => $discount > 0
                ? '-' . FormatUtils::currency($discount, $currency)
                : '',
            'tax_label'      => FormatUtils::currency($model->tax_amount ?? 0, $currency),
            'total_label'    => FormatUtils::currency($model->total ?? 0, $currency),
        ];

        if ($model instanceof Invoice) {
            $snapshot['balance_due_label'] =
                FormatUtils::currency($model->balance_due ?? 0, $currency);
        }

        return $snapshot;
    }
}
