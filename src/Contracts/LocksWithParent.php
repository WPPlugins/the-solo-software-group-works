<?php
// src/Contracts/LocksWithParent.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Contracts;

defined('ABSPATH') || exit;

/**
 * A child row whose parent can close: a line of an invoice once it
 * is settled, of a proposal once it is accepted, of an expense or a
 * bill once it is locked, void or paid. The child says it of its own
 * parent, read from its own foreign key, so the answer never depends
 * on a parent id a request posted beside it.
 *
 * AbstractLineItemHandler asks it before every change to a parent's
 * set of children (add, delete, undo, reorder, and a subclass's own
 * routes), where until pass 5 of the security review the lock stood
 * on a field's save alone: a paid invoice refused a new rate and
 * took a deleted line. The model asks it too, in deleteRefusal() and
 * restore(), which is what the list handler's trash and restore
 * reach.
 */
interface LocksWithParent
{
    /** Whether the parent this row hangs on takes no change to its children now. */
    public function parentIsLocked(): bool;

    /** Why, as the sentence the person refused is told. */
    public function parentLockReason(): string;
}
