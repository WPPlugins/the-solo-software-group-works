<?php
// src/Service/SchedulesMessages.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Service;

defined('ABSPATH') || exit;

use TSSG\Works\Model\MessageQueue;

/**
 * Default fingerprint helpers for HasScheduledMessages
 * implementers. Mixed into every subject model so the
 * AbstractModel save hook can short-circuit reconciliation
 * when desiredSchedules() output didn't change.
 *
 * Two fingerprints:
 *   scheduleFingerprint()       computed against current state
 *   scheduleFingerprintBefore() computed against $original
 *                               (the loaded, pre-mutation state)
 *
 * The before fingerprint temporarily swaps $attributes with
 * $original so desiredSchedules() reads the as-persisted
 * state. PHP is single-threaded so the swap is safe within
 * a save call.
 */
trait SchedulesMessages
{
    /**
     * Stable hash of the current desired schedules. A recipient
     * object is reduced to its class and id so the hash is the
     * same across requests and serialize() is not used.
     */
    public function scheduleFingerprint(): string
    {
        $normalised = [];

        foreach ($this->desiredSchedules() as $entry) {
            if (is_object($entry['recipient'] ?? null)) {
                $r = $entry['recipient'];
                $entry['recipient'] = [get_class($r), MessageQueue::recipientId($r)];
            }
            $normalised[] = $entry;
        }

        return md5((string) wp_json_encode($normalised));
    }

    /**
     * Fingerprint computed against the model's loaded state
     * (the $original snapshot from when it was hydrated).
     * Returns empty string when the model hasn't been loaded
     * yet (new record), which signals the save hook to always
     * reconcile.
     */
    public function scheduleFingerprintBefore(): string
    {
        if (empty($this->original)) {
            return '';
        }

        $current = $this->attributes;
        $this->attributes = $this->original;
        try {
            return $this->scheduleFingerprint();
        } finally {
            $this->attributes = $current;
        }
    }
}
