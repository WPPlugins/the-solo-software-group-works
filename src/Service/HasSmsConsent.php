<?php
// src/Service/HasSmsConsent.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

/**
 * Records that carry their own SMS consent tier declare this
 * interface, and AbstractModel::save() calls through it.
 *
 * Two hooks rather than one, for the same reason
 * HasScheduledMessages has two. The tier moves inside the same
 * write that moves the number, so the decision has to be taken
 * after setAutoFields() has recomputed the clean phone and before
 * the row goes to the repository. The evidence is only written
 * once that row is on disk, because a ledger entry for a save
 * that failed asserts something that never happened.
 *
 * A hook in afterSave() cannot do this. save() assigns original
 * from attributes before afterSave() runs, so a comparison there
 * is a value against itself and every number change looks like a
 * reformat.
 *
 * Implementing classes mix in the TracksSmsConsent trait, which
 * holds the whole transition table.
 */
interface HasSmsConsent
{
    /**
     * Apply the consent transition this save implies, mutating
     * the record's own columns in place.
     *
     * Called after setAutoFields() and before the write. Returns
     * the consent events the write should produce, in order, for
     * flushSmsConsentEvents() to record afterwards. An empty
     * array means the tier did not move.
     *
     * @return array<int, array{
     *     type: string, event: string, phone: string,
     *     evidence: ConsentEvidence
     * }>
     */
    public function applySmsConsentOnSave(): array;

    /**
     * Write the evidence for a completed save.
     *
     * @param array<int, array{
     *     type: string, event: string, phone: string,
     *     evidence: ConsentEvidence
     * }> $events
     */
    public function flushSmsConsentEvents(array $events): void;

    /** This record's own tier, ignoring any recipient routing. */
    public function smsConsentTier(): string;
}
