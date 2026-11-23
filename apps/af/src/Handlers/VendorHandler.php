<?php
// src/Handlers/VendorHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Af\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Af\Components\VendorBalancePanel;
use TSSG\Works\Af\Expenses\AccountOptions;
use TSSG\Works\Af\Ledger\LedgerException;
use TSSG\Works\Af\Model\Vendor;
use TSSG\Works\Af\Model\VendorActivityLog;
use TSSG\Works\Af\Model\VendorAlias;
use TSSG\Works\Af\Repository\VendorAliasRepository;
use TSSG\Works\Af\Vendors\VendorResolver;
use TSSG\Works\Af\Vendors\VendorService;
use TSSG\Works\Handlers\AbstractAjaxHandler;
use TSSG\Works\Handlers\AjaxException;

/**
 * The vendor's actions (modules/vendors.md 6), a Works User's: the
 * picker's search over names and aliases, the default category the
 * editors apply the moment a vendor is picked, the quick add that
 * creates a named vendor in place, Discard on an unnamed draft, Archive and
 * Restore, the tax id written and cleared through VendorService alone
 * and never echoed back beyond its last four, the Also known as
 * section's Add and Remove, and the Balance panel drawn again for
 * core's app panel refresh. The service's refusals are
 * LedgerException's literal sentences and are answered as they are.
 */
final class VendorHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_af_vendor';
    }

    protected static function actions(): array
    {
        return [
            'tssg_af_vendor_search'           => 'search',
            'tssg_af_vendor_default_category' => 'defaultCategory',
            'tssg_af_vendor_create'           => 'create',
            'tssg_af_vendor_discard'          => 'discard',
            'tssg_af_vendor_archive'          => 'archive',
            'tssg_af_vendor_restore'          => 'restore',
            'tssg_af_vendor_tax_id_save'      => 'saveTaxId',
            'tssg_af_vendor_tax_id_clear'     => 'clearTaxId',
            'tssg_af_vendor_alias_add'        => 'aliasAdd',
            'tssg_af_vendor_alias_remove'     => 'aliasRemove',
            'tssg_af_vendor_balance_panel'    => 'balancePanel',
        ];
    }

    // -- The picker

    /**
     * POST: term, include_staff. Live vendors whose name or alias
     * carries the term, an alias hit labelled "Home Depot (also HOME
     * DEPOT #4411)", staff vendors only when the payment modal asks.
     *
     * @return array{options: list<array{value: int, label: string}>}
     */
    public static function search(): array
    {
        $term = trim(self::requireString('term'));

        if (mb_strlen($term) < 2) {
            throw new AjaxException('Type two or more letters.');
        }

        $options = [];
        foreach ((new VendorResolver())->search($term, 20, self::optionalBool('include_staff')) as $hit) {
            $options[] = [
                'value' => (int) $hit['vendor']->id,
                'label' => $hit['vendor']->displayTitle() . ($hit['alias'] === null ? '' : ' (also ' . $hit['alias'] . ')'),
            ];
        }

        return ['options' => $options];
    }

    /**
     * POST: vendor_id. The vendor's default category as the expense
     * and bill editors apply it the moment a vendor is saved on the
     * document (modules/vendors.md 4): the live account's id with the
     * picker's label for it, or 0 and '' while the vendor names none
     * the Category picker lists.
     */
    public static function defaultCategory(): array
    {
        $vendor    = self::requireModel(Vendor::class, 'vendor_id');
        $accountId = $vendor->defaultCategoryId();

        return [
            'account_id' => $accountId,
            'label'      => $accountId > 0 ? (string) (AccountOptions::categories()[$accountId] ?? '') : '',
        ];
    }

    /**
     * POST: name, default_account_id, terms_days. The quick add: a
     * named, promoted vendor, answered as the option the picker
     * selects through TSSGSearchable.addOption().
     */
    public static function create(): array
    {
        $name    = trim(self::requireString('name'));
        $account = self::optionalInt('default_account_id');
        $terms   = self::hasPosted('terms_days') ? self::optionalInt('terms_days') : 30;

        try {
            $vendor = (new VendorService())->create($name, $account > 0 ? $account : null, $terms, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return [
            'message' => 'Vendor added.',
            'id'      => (int) $vendor->id,
            'name'    => $vendor->displayTitle(),
            'option'  => ['value' => (int) $vendor->id, 'label' => $vendor->displayTitle()],
            'url'     => admin_url('admin.php?page=tssg-vendor-edit&id=' . (int) $vendor->id),
        ];
    }

    // -- The vendor page

    /** POST: vendor_id. An unnamed draft goes for good; a named vendor archives or trashes instead. */
    public static function discard(): array
    {
        $vendor = self::requireModel(Vendor::class, 'vendor_id');

        if (!$vendor->isDraft()) {
            throw new AjaxException('This vendor is on the list. Archive or trash it instead.', 400);
        }

        if (!$vendor->forceDelete()) {
            throw new AjaxException('The vendor could not be discarded.', 400);
        }

        return ['message' => 'Vendor discarded.', 'url' => admin_url('admin.php?page=tssg-vendors-list')];
    }

    /** POST: vendor_id. Refused with the open bills, payments or credits sentence. */
    public static function archive(): array
    {
        $vendor = self::requireModel(Vendor::class, 'vendor_id');

        try {
            (new VendorService())->archive($vendor, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => 'Archived ' . $vendor->displayTitle() . '.', 'archived' => true];
    }

    /** POST: vendor_id. */
    public static function restore(): array
    {
        $vendor = self::requireModel(Vendor::class, 'vendor_id');

        try {
            (new VendorService())->restore($vendor, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => 'Restored ' . $vendor->displayTitle() . '.', 'archived' => false];
    }

    // -- The tax id

    /**
     * POST: vendor_id, tax_id, kind. The number is read once, kept as
     * digits, required to be nine of them and never echoed back: the
     * answer is the last four and the kind.
     */
    public static function saveTaxId(): array
    {
        $vendor = self::requireModel(Vendor::class, 'vendor_id');
        $taxId  = self::requireString('tax_id');
        $kind   = self::optionalKey('kind', Vendor::TAX_ID_EIN);

        try {
            (new VendorService())->saveTaxId($vendor, $taxId, $kind, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return [
            'message' => 'Tax ID saved.',
            'last4'   => (string) $vendor->tax_id_last4,
            'kind'    => (string) $vendor->tax_id_kind,
            'label'   => $vendor->taxIdKindLabel() . ' •••• ' . $vendor->tax_id_last4,
        ];
    }

    /** POST: vendor_id. */
    public static function clearTaxId(): array
    {
        $vendor = self::requireModel(Vendor::class, 'vendor_id');

        try {
            (new VendorService())->clearTaxId($vendor, get_current_user_id());
        } catch (LedgerException $e) {
            throw new AjaxException($e->getMessage(), 400);
        }

        return ['message' => 'Tax ID cleared.'];
    }

    // -- Also known as

    /**
     * POST: vendor_id, pattern, match_kind. One string points at one
     * vendor: an alias another vendor holds is refused naming the
     * holder, and the person removes it there to move it.
     */
    public static function aliasAdd(): array
    {
        $vendor  = self::requireModel(Vendor::class, 'vendor_id');
        $pattern = trim(self::requireString('pattern'));
        $kind    = self::optionalKey('match_kind', VendorAlias::MATCH_EXACT);

        if ($pattern === '') {
            throw new AjaxException('Enter the name as the receipt, card or statement writes it.', 400);
        }
        if (mb_strlen($pattern) > 255) {
            throw new AjaxException('An alias is at most 255 characters.', 400);
        }
        if (!isset(VendorAlias::MATCH_LABELS[$kind])) {
            throw new AjaxException('An alias matches exactly, by its start or by what it contains.', 400);
        }
        if ($vendor->isDraft()) {
            throw new AjaxException('Name the vendor before adding an alias.', 400);
        }

        $holder = (new VendorAliasRepository())->findByPattern($pattern, $kind);
        if ($holder instanceof VendorAlias) {
            $other = Vendor::find((int) $holder->vendor_id);
            if ((int) $holder->vendor_id === (int) $vendor->id) {
                throw new AjaxException("'" . $pattern . "' is already listed for " . $vendor->displayTitle() . '.', 400);
            }

            throw new AjaxException("'" . $pattern . "' already points at " . ($other instanceof Vendor ? $other->displayTitle() : 'another vendor') . '.', 400);
        }

        $alias             = new VendorAlias();
        $alias->pattern    = $pattern;
        $alias->match_kind = $kind;
        $alias->vendor_id  = (int) $vendor->id;
        $alias->source     = VendorAlias::SOURCE_USER;

        if (!$alias->save()) {
            throw new AjaxException('The alias could not be saved.', 400);
        }

        VendorActivityLog::recordFor(
            $vendor,
            VendorActivityLog::ACTION_ALIAS_ADDED,
            'Alias added to ' . $vendor->displayTitle() . ": '" . $pattern . "' (" . $alias->matchKindLabel() . ')',
            ['pattern' => $pattern, 'match_kind' => $kind],
            get_current_user_id()
        );

        return [
            'message'      => 'Alias added.',
            'id'           => (int) $alias->id,
            'pattern'      => $pattern,
            'match_kind'   => $kind,
            'match_label'  => $alias->matchKindLabel(),
            'source_label' => $alias->sourceLabel(),
        ];
    }

    /** POST: alias_id. The row goes; the vendor's log says so. */
    public static function aliasRemove(): array
    {
        $alias  = self::requireModel(VendorAlias::class, 'alias_id');
        $vendor = Vendor::find((int) $alias->vendor_id);

        if (!$alias->forceDelete()) {
            throw new AjaxException('The alias could not be removed.', 400);
        }

        if ($vendor instanceof Vendor) {
            VendorActivityLog::recordFor(
                $vendor,
                VendorActivityLog::ACTION_ALIAS_REMOVED,
                'Alias removed from ' . $vendor->displayTitle() . ": '" . $alias->pattern . "'",
                ['pattern' => (string) $alias->pattern, 'match_kind' => (string) $alias->match_kind],
                get_current_user_id()
            );
        }

        return ['message' => 'Alias removed.', 'id' => (int) $alias->id];
    }

    // -- The Balance panel

    /**
     * POST: model_id, the vendor (core's app panel refresh posts the
     * panel's model id). The panel rendered again as html, through
     * the component's render() and data() (REFRESH.md, App panel
     * pattern), so it redraws after a payment is recorded from the
     * vendor page.
     */
    public static function balancePanel(): array
    {
        $vendor = self::requireModel(Vendor::class, 'model_id');
        $panel  = new VendorBalancePanel($vendor);

        return ['html' => tssg_works_render_view($panel->render(), $panel->data())];
    }
}
