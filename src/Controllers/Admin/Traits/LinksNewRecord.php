<?php
// src/Controllers/Admin/Traits/LinksNewRecord.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Controllers\Admin\Traits;

defined('ABSPATH') || exit;

use TSSG\Works\Model\AbstractModel;

/**
 * Round trip for creating a record a picker needs and coming back
 * with it selected.
 *
 * A picker on an edit page offers "Add New", which opens the target
 * module's own edit page carrying two params: return_to (where to
 * come back to) and link_field (the column on the origin record the
 * new id belongs in). The target page shows a Done control while
 * return_to is set; Done returns to the origin with link_id
 * appended, the origin writes the field and redirects to its clean
 * URL, and the picker renders with the new record chosen.
 *
 * Three guards matter. return_to goes through wp_validate_redirect
 * against the admin base, so a crafted link cannot bounce an
 * operator off site. link_field is checked against the origin
 * controller's own linkableFields() allowlist, so the param can only
 * ever write a column that controller opted in, never an arbitrary
 * one. And the Done leg is signed: doneUrl() mints a nonce bound to
 * the field and the new id, and inboundLink() verifies it in the
 * same place it reads the pair, so a forged link an operator is
 * tricked into opening is an ordinary edit-page load that writes
 * nothing.
 *
 * A trip may also carry return_to alone, with no field to fill: the
 * calendar opens a new service that way. Done then simply goes back,
 * unsigned, since that leg writes nothing. A page on a trip keeps
 * its trip through its own redirects and in the edit URL it hands a
 * picker, so a client created from that picker on the way leaves the
 * trip intact. In that URL the page's own field rides as trip_field,
 * because the leg that comes back carries the picked record's
 * link_field beside it.
 */
trait LinksNewRecord
{
    /**
     * Columns this controller accepts a linked id for. Empty by
     * default: a controller opts in by listing them.
     *
     * @return string[]
     */
    protected function linkableFields(): array
    {
        return [];
    }

    /**
     * The outbound half of the round trip as this page received it:
     * the validated return target and the field name it came with.
     * Read once, here, for every use (the Done link, the params a
     * redirect keeps). Both are read-only on this page: they shape a
     * link, and the write they lead to is verified by inboundLink()
     * when the trip comes back.
     *
     * A request carrying link_id or its nonce is a return leg, and
     * its link_field is the picked record's, not this page's: this
     * page's own field is the trip_field selfEditUrl() sent out. That
     * holds even when the leg fails its check (a stale nonce), so the
     * page never signs its Done for the field that brought it back.
     *
     * @return array{return_to: string, link_field: string}
     */
    private function returnTrip(): array
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only: shapes the Done link on a capability-gated page; the write is verified in inboundLink()
        $returnTo = empty($_GET['return_to'])
            ? ''
            : (string) wp_validate_redirect(sanitize_url(wp_unslash((string) $_GET['return_to'])), '');
        $returning = !empty($_GET['link_id']) || !empty($_GET['tssg_link_nonce']);
        $field     = sanitize_key($returning ? ($_GET['trip_field'] ?? '') : ($_GET['link_field'] ?? ''));
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        return [
            'return_to'  => $returnTo,
            'link_field' => $returnTo === '' ? '' : $field,
        ];
    }

    /**
     * Query params that must survive this page's own redirects, so a
     * draft-creating redirect does not drop the round trip.
     *
     * return_to arrives pre-encoded because add_query_arg does not
     * encode the values it is given: build_query passes urlencode
     * false, and only params parsed off the input URL go through
     * urlencode_deep. An unencoded URL value therefore has its own
     * query string spliced in at the top level, and a return target
     * carrying &id= hands the destination page an id belonging to
     * another record. PHP decodes once on read, so returnTrip needs
     * no matching decode.
     *
     * @return array<string, string>
     */
    protected function returnParams(): array
    {
        $trip   = $this->returnTrip();
        $params = [];

        if ($trip['return_to'] !== '') {
            $params['return_to'] = rawurlencode($trip['return_to']);

            if ($trip['link_field'] !== '') {
                $params['link_field'] = $trip['link_field'];
            }
        }

        return $params;
    }

    /**
     * The validated return target this page was opened with, or ''
     * when it has none. For a subclass that points its back link
     * there; the read itself stays in returnTrip().
     */
    protected function returnToUrl(): string
    {
        return $this->returnTrip()['return_to'];
    }

    /**
     * This page's own edit URL, which a picker hands out as its
     * return_to. Empty for an unsaved record, since there would be
     * nothing to come back to.
     *
     * A page that is itself on a trip keeps its return_to in the URL
     * (rawurlencoded, as returnParams() explains), so the record a
     * picker creates comes back to a page that can still go home.
     * Its link_field goes as trip_field: the return leg carries the
     * picked record's own link_field, and the two would collide.
     * returnTrip() reads it back on that leg, and the clean redirect
     * restores it as link_field, so Done still signs the field the
     * outer page asked for.
     */
    protected function selfEditUrl(AbstractModel $model): string
    {
        if (empty($model->id)) {
            return '';
        }

        $url  = admin_url(
            'admin.php?page=' . $this->menuSlug() . '&id=' . (int) $model->id
        );
        $trip = $this->returnTrip();

        if ($trip['return_to'] !== '') {
            $url .= '&return_to=' . rawurlencode($trip['return_to']);

            if ($trip['link_field'] !== '') {
                $url .= '&trip_field=' . $trip['link_field'];
            }
        }

        return $url;
    }

    /**
     * Done target for the header: the origin URL with the record just
     * created appended, signed so the origin can tell a genuine
     * return leg from a crafted link. Empty when there is nothing to
     * return to.
     *
     * A trip with no link_field (the calendar's new service) has no
     * record to hand back, so Done is return_to as it is: no link_id,
     * no nonce, because that leg writes nothing.
     *
     * Built with add_query_arg rather than wp_nonce_url, which
     * esc_html()s its result: the header prints this URL through
     * esc_url() into a data attribute and would double-escape it.
     */
    protected function doneUrl(AbstractModel $model): string
    {
        $trip = $this->returnTrip();

        if ($trip['return_to'] === '') {
            return '';
        }

        if ($trip['link_field'] === '') {
            return $trip['return_to'];
        }

        if (empty($model->id)) {
            return '';
        }

        $id = (int) $model->id;

        return add_query_arg(
            [
                'link_field'      => $trip['link_field'],
                'link_id'         => $id,
                'tssg_link_nonce' => wp_create_nonce('tssg_link_' . $trip['link_field'] . '_' . $id),
            ],
            $trip['return_to']
        );
    }

    /**
     * The return leg's verified pair, [field, id], or null when this
     * request is not a signed return leg: no pair, a field this
     * controller does not accept, or a nonce that is not the one
     * doneUrl() minted for the pair. Read and verified in one place,
     * so nothing acts on the pair without the check. The round trip
     * is immediate, so the nonce lifetime never comes into it.
     *
     * @return array{0: string, 1: int}|null
     */
    private function inboundLink(): ?array
    {
        $field = sanitize_key($_GET['link_field'] ?? '');
        $id    = absint($_GET['link_id'] ?? 0);

        if ($field === '' || $id <= 0 || !in_array($field, $this->linkableFields(), true)) {
            return null;
        }

        if (!wp_verify_nonce(
            sanitize_text_field(wp_unslash($_GET['tssg_link_nonce'] ?? '')),
            'tssg_link_' . $field . '_' . $id
        )) {
            return null;
        }

        return [$field, $id];
    }

    /**
     * Whether this viewer may have the round trip write $field on
     * $model. Everyone who can open the edit page may by default; a
     * controller whose record holds a field behind a narrower check
     * than the page's own (a service's client and plan links)
     * overrides this.
     */
    protected function acceptsInboundLink(AbstractModel $model, string $field): bool
    {
        return true;
    }

    /**
     * Whether this request is the return leg of an Add New round
     * trip. Checked before the model is loaded so an ordinary edit
     * page load does not pay for a query it has no use for.
     */
    protected function hasInboundLink(): bool
    {
        return $this->inboundLink() !== null;
    }

    /**
     * Apply an inbound link_id to the model and redirect to the clean
     * edit URL, so a refresh cannot replay the write and the address
     * bar stops carrying the round-trip params.
     *
     * The clean URL keeps this page's own trip when it came back with
     * one (selfEditUrl() sent it out): its return_to, and its
     * trip_field restored as link_field, so the page's Done and back
     * link still lead home and Done still links this record. The
     * inbound link_field is the picked record's, already spent, and
     * is dropped with link_id and the nonce.
     *
     * The nonce proves the pair came from doneUrl(), not that this
     * viewer may write the field on this record: any page that
     * prints Done can mint one. acceptsInboundLink() is that second
     * check, and the record's own rules are the third
     * (recordTakes()): the field is one its autosave would take, and
     * its validateField() passes, which is where a settled invoice
     * and an accepted proposal say they are closed. Until pass 5 of
     * the security review the write went past both, so a Done link
     * opened on a paid invoice moved it to another client. A refused
     * write still takes the clean redirect, so the page opens as it
     * would have and a refresh cannot replay it.
     *
     * Must run before any output. It is called from preLoad on
     * admin_init rather than from render, because render is the
     * submenu page callback and WordPress has emitted the whole admin
     * head by the time it fires -- the Location header would be
     * refused and the bare exit would truncate the page.
     */
    protected function applyInboundLink(AbstractModel $model): void
    {
        $link = $this->inboundLink();

        if ($link === null) {
            return;
        }

        [$field, $id] = $link;

        if (
            (int) ($model->{$field} ?? 0) !== $id
            && $this->acceptsInboundLink($model, $field)
            && self::recordTakes($model, $field, $id)
        ) {
            $model->{$field} = $id;
            $model->save();
        }

        $params = array_merge(
            ['page' => $this->menuSlug(), 'id' => (int) $model->id],
            $this->returnParams()
        );

        wp_safe_redirect(add_query_arg($params, admin_url('admin.php')));
        exit;
    }

    /**
     * Whether the record itself takes this value in this field, asked
     * as its autosave asks: a field it declares editable, and a value
     * its validateField() lets through.
     */
    private static function recordTakes(AbstractModel $model, string $field, int $id): bool
    {
        return $model->isFieldEditable($field) && $model->validateField($field, $id) === true;
    }
}
