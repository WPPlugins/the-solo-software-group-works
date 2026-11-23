<?php
// src/Service/ItemPicker.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Crm\Model\AbstractLineItem;
use TSSG\Works\Crm\Model\AbstractProposal;
use TSSG\Works\Crm\Model\Item;
use TSSG\Works\Crm\Model\ProposalLineItem;
use TSSG\Works\Crm\Model\ServicePlan;
use TSSG\Works\Utils\ValidationError;

/**
 * What the Item field on a line does (CRM_V2.md, section 12).
 *
 * Picking an item fills the line from it: the title, the
 * description, the rate with the line switched to quantity and rate,
 * the rate basis and the taxable switch. The line then names the
 * item in library_item_id and stays the line's own, so every one of
 * those fields is still edited on the line and editing the item
 * later moves nothing already written. Clearing the field forgets
 * the item and leaves the text and the figures as they are. Saving a
 * line as an item makes the item from the line and names it there.
 *
 * The three writes are refused where a line's own fields are: on a
 * closed document, on a line an addendum carries or has removed, and
 * on a line nobody typed (a late fee, a billable cost, a carried
 * balance). Each answers the sentence the person reads. The line is
 * saved here; the document's totals are the caller's to settle, as
 * they are after any line save.
 */
final class ItemPicker
{
    /** Fill a line from the item it was picked from, and save it. */
    public static function apply(AbstractLineItem $line, Item $item): true|ValidationError
    {
        $refusal = self::refusal($line);
        if ($refusal !== null) {
            return ValidationError::validation('library_item_id', $refusal);
        }

        $description = trim((string) ($item->description ?? ''));

        $line->library_item_id = (int) $item->id;
        $line->title           = (string) $item->name;
        $line->description     = $description === '' ? null : $description;
        $line->rate_basis      = self::basisFor($line, (string) ($item->rate_basis ?: 'flat'));
        $line->taxable         = !$item->isTaxable() || DocumentTax::isExempt($line->documentClientId()) ? 0 : 1;

        // An item's rate is a rate, so the line shows it as one: one
        // unit unless the line already says how many. An item priced
        // on the day leaves the line's figures alone.
        if ($item->default_rate !== null && $item->default_rate !== '') {
            $line->use_quantity_rate = 1;
            $line->quantity          = (float) ($line->quantity ?? 0) > 0 ? $line->quantity : 1;
            $line->rate              = $item->default_rate;
            $line->amount            = $line->computeAmount();
        }

        return $line->save() ? true : ValidationError::system('library_item_id');
    }

    /** Forget the item a line was picked from; its text and figures stay. */
    public static function clear(AbstractLineItem $line): true|ValidationError
    {
        $refusal = self::refusal($line);
        if ($refusal !== null) {
            return ValidationError::validation('library_item_id', $refusal);
        }

        if ((int) ($line->library_item_id ?? 0) === 0) {
            return true;
        }

        $line->library_item_id = null;

        return $line->save() ? true : ValidationError::system('library_item_id');
    }

    /**
     * Make an item of a line and name it on the line. The item takes
     * the line's title as its name, its description, its rate (or
     * its amount, for a line with no quantity), its rate basis and
     * its taxable switch, read as copyTaxFrom() reads one: a switch a
     * tax-exempt client forced off says nothing about the work.
     */
    public static function saveAsItem(AbstractLineItem $line): Item|ValidationError
    {
        $refusal = self::refusal($line);
        if ($refusal !== null) {
            return ValidationError::validation('library_item_id', $refusal);
        }

        $name = trim((string) ($line->title ?? ''));
        if ($name === '') {
            return ValidationError::validation('title', 'Give the line a title first. The title becomes the item\'s name.');
        }

        $rate = $line->use_quantity_rate && (float) ($line->rate ?? 0) > 0
            ? $line->rate
            : ((float) ($line->amount ?? 0) > 0 ? $line->amount : null);

        $taxable = DocumentTax::isExempt($line->documentClientId())
            ? !$line->startsNotTaxable()
            : $line->isTaxable();

        $item = Item::createFrom([
            'name'         => $name,
            'description'  => (string) ($line->description ?? ''),
            'default_rate' => $rate,
            'rate_basis'   => (string) ($line->rate_basis ?: 'flat'),
            'taxable'      => $taxable ? 1 : 0,
        ], Item::SOURCE_LINE);

        if ($item instanceof ValidationError) {
            return $item;
        }

        $line->library_item_id = (int) $item->id;

        return $line->save() ? $item : ValidationError::system('library_item_id');
    }

    /** Why a line takes no item, as the sentence the person reads, or null when it may. */
    public static function refusal(AbstractLineItem $line): ?string
    {
        if ($line->parentIsLocked()) {
            return $line->parentLockReason();
        }

        if ($line->lineKind() !== AbstractLineItem::KIND_TEXT) {
            return 'This line was not typed here, so it takes no item.';
        }

        if ($line instanceof ProposalLineItem && ($line->isCarried() || $line->isRemoved())) {
            return 'A line carried from the original proposal is not changed on an addendum.';
        }

        return null;
    }

    /**
     * A plan line never carries the flat basis, since every plan
     * line bills each cycle (ProposalLineItem::planRateBases()), so
     * a flat item lands on a plan as the per-period charge it acts
     * as, the way a preset's flat line does. Every other line takes
     * the item's basis.
     */
    private static function basisFor(AbstractLineItem $line, string $basis): string
    {
        if ($basis !== 'flat' || !$line instanceof ProposalLineItem) {
            return $basis;
        }

        return AbstractProposal::resolveById((int) $line->proposal_id) instanceof ServicePlan ? 'per_period' : $basis;
    }
}
