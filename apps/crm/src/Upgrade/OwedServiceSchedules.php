<?php
// src/Upgrade/OwedServiceSchedules.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Crm\Upgrade;

defined('ABSPATH') || exit;

use Throwable;
use TSSG\Works\Crm\Model\Service;
use TSSG\Works\Crm\Service\ServiceVisitService;
use TSSG\Works\Utils\Lock;
use TSSG\Works\Utils\Log;

/**
 * Services whose visit work a request could not do, as
 * id => stamp of the latest owing, in OPTION. Service::save() and
 * restore() run no visit work while UpgradeRunner::isCurrent() is
 * false (it would read the old schema and data) and owe it here
 * instead; so does a generation that finds the booking lock busy
 * (ServiceVisitService::createMissing()), and a bulk restore past
 * its budget (ListHandler::handleRestore()). CrmApp::settleOwed()
 * calls settle(): the catch-up pass settles the list after the
 * steps and before the stamps, and anything owed after the pass
 * read the list, or past it, is settled by the next tick
 * (UpgradeRunner::drainOwed()). Each write is made under LOCK, and
 * a settle takes off only the entries still carrying the stamp it
 * read, so an entry owed again meanwhile stays. A restore's stamp
 * ends with '@' and the day the service went into the trash (the
 * earliest, when owed again), so the settle drops the visits whose
 * day passed in the trash first, as an inline restore does. Not
 * autoloaded: the pass and the tick read it, the tick at most once
 * a minute.
 *
 * The option and the lock keep the names UpgradeRunner gave them
 * when it held this list, so a site updated with services owed
 * loses none of them.
 */
final class OwedServiceSchedules
{
    public const OPTION = 'tssg_works_upgrade_services_owed';

    /** Held for every read-modify-write of OPTION. */
    private const LOCK      = 'tssg_works_services_owed';
    private const LOCK_TTL  = 10;
    private const LOCK_WAIT = 5;

    /**
     * Note a service whose visit work a request could not do: a save
     * or restore before the catch-up (Service::save()), a generation
     * that found the booking lock busy, a bulk restore past its
     * budget. Owing it again refreshes its stamp, so a settle already
     * working from the old one leaves it on the list.
     *
     * A restore passes $restoredFrom, the day the service went into
     * the trash, which the stamp carries (restoredFrom()) so the
     * settle drops the visits that passed there. Owed again, the
     * entry keeps the earliest such day: the drop is still owed.
     */
    public static function owe(int $serviceId, string $restoredFrom = ''): void
    {
        if ($serviceId <= 0) {
            return;
        }

        if (!Lock::acquire(self::LOCK, self::LOCK_TTL, self::LOCK_WAIT)) {
            Log::debug("[OwedServiceSchedules] owed-services lock busy; service {$serviceId} not owed");
            return;
        }

        try {
            $owed = self::owed();
            $day  = self::restoredFrom($owed[$serviceId] ?? '');

            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $restoredFrom) && ($day === '' || $restoredFrom < $day)) {
                $day = $restoredFrom;
            }

            $owed[$serviceId] = uniqid('', true) . ($day !== '' ? '@' . $day : '');
            update_option(self::OPTION, $owed, false);
        } finally {
            Lock::release(self::LOCK);
        }
    }

    /**
     * The trash day an owed entry's stamp carries (Y-m-d), or '' for
     * an entry that is not a restore's.
     */
    private static function restoredFrom(string $stamp): string
    {
        $at = strrpos($stamp, '@');

        return $at === false ? '' : substr($stamp, $at + 1);
    }

    /**
     * Do the visit work the owed services missed, in the order
     * Service::save() does it, for CrmApp::settleOwed(): a complete service stops its future
     * and re-declares its visits' calendar rows; any other has its
     * orphaned moves cleared (a restore made in the gap,
     * ServiceVisitService::clearOrphanedMoves()), is reconciled,
     * its visits' calendar rows re-declared
     * (reconcileVisitCalendar(), so a time, lead or client change
     * made in the gap reaches them) and its visit reminders
     * re-converged. Each is idempotent. A build without the services
     * engine leaves the list for one that carries it. A service
     * gone since, or back in the trash, is passed over. A restore's
     * entry first drops the visits whose day passed while the service
     * sat in the trash (ServiceVisitService::dropPassedInTrash()).
     *
     * The settle works from a copy of the list and takes off only
     * the entries still carrying the stamp it read, so a service
     * owed again while it ran stays owed. Within the pass ($deadline
     * null) a throw fails the pass, which retries; the tick's drain
     * (UpgradeRunner::drainOwed()) stops at its deadline and leaves a
     * service that throws on the list for the next tick. Both hold
     * the pass's lock.
     *
     * @return int Services settled
     */
    public static function settle(?float $deadline = null): int
    {
        $owed = self::owed();

        if ($owed === [] || !class_exists(ServiceVisitService::class)) {
            return 0;
        }

        $done = [];

        try {
            foreach ($owed as $serviceId => $stamp) {
                if ($deadline !== null && microtime(true) >= $deadline) {
                    break;
                }

                try {
                    $service = Service::find($serviceId);

                    if ($service && !$service->isDeleted()) {
                        $trashedOn = self::restoredFrom($stamp);

                        if ($trashedOn !== '') {
                            ServiceVisitService::dropPassedInTrash($service, $trashedOn);
                        }

                        self::settleService($service);
                    }
                } catch (Throwable $e) {
                    if ($deadline === null) {
                        throw $e;
                    }

                    Log::debug("[OwedServiceSchedules] owed service {$serviceId} failed: " . $e->getMessage());
                    continue;
                }

                $done[$serviceId] = $stamp;
            }
        } finally {
            self::remove($done);
        }

        if ($done) {
            Log::debug('[OwedServiceSchedules] settled the visit work of ' . count($done) . ' owed service(s)');
        }

        return count($done);
    }

    private static function settleService(Service $service): void
    {
        if ($service->status === Service::STATUS_COMPLETE) {
            ServiceVisitService::stopFuture($service);
            ServiceVisitService::reconcileVisitCalendar($service);
            return;
        }

        // A service restored from the trash in the gap is owed here,
        // so its orphaned moves go before the grid is filled again.
        ServiceVisitService::clearOrphanedMoves($service);
        ServiceVisitService::reconcile($service);
        ServiceVisitService::reconcileVisitCalendar($service);
        ServiceVisitService::reconcileVisitReminders($service);
    }

    /**
     * Take settled services off the list, each only while it still
     * carries the stamp the settle read. A busy lock leaves them on
     * it, and the next tick settles them again, which is harmless.
     *
     * @param array<int, string> $done service id => stamp
     */
    private static function remove(array $done): void
    {
        if ($done === []) {
            return;
        }

        if (!Lock::acquire(self::LOCK, self::LOCK_TTL, self::LOCK_WAIT)) {
            Log::debug('[OwedServiceSchedules] owed-services lock busy; settled services stay owed for the next tick');
            return;
        }

        try {
            $owed = self::owed();

            foreach ($done as $serviceId => $stamp) {
                if (isset($owed[$serviceId]) && $owed[$serviceId] === $stamp) {
                    unset($owed[$serviceId]);
                }
            }

            if ($owed) {
                update_option(self::OPTION, $owed, false);
            } else {
                delete_option(self::OPTION);
            }
        } finally {
            Lock::release(self::LOCK);
        }
    }

    /**
     * The owed list as stored now, id => stamp, not as this request
     * first read it: a pass or a tick runs for seconds, and a
     * read-modify-write from a copy another request has replaced
     * since would drop what it owed. A list stored by an earlier
     * build (a plain list of ids) reads with empty stamps.
     *
     * @return array<int, string>
     */
    private static function owed(): array
    {
        wp_cache_delete(self::OPTION, 'options');

        $missing = wp_cache_get('notoptions', 'options');
        if (is_array($missing) && isset($missing[self::OPTION])) {
            unset($missing[self::OPTION]);
            wp_cache_set('notoptions', $missing, 'options');
        }

        $stored = get_option(self::OPTION, []);
        $owed   = [];

        foreach (is_array($stored) ? $stored : [] as $key => $value) {
            $isList    = is_int($key) && !is_string($value);
            $serviceId = (int) ($isList ? $value : $key);

            if ($serviceId > 0) {
                $owed[$serviceId] = $isList ? '' : (string) $value;
            }
        }

        return $owed;
    }
}
