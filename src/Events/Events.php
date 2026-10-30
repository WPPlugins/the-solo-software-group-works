<?php
// src/Events/Events.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Events;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;

/**
 * The transport. dispatch() fires two WordPress actions, tssg_event
 * and tssg_event_<name>, each with the event object; both names
 * open with the tssg_ literal review-gate rule 7 reads. register()
 * binds every installed app's listeners() at boot, so nothing
 * calls add_action() for a domain event by hand; a listener is a
 * 'Class::method' string, never a closure, because the free build
 * may strip the class and class_exists() on the string is the
 * guard. The six legacy hooks (tssg_draft_promoted and the queue
 * and notifier signals) are bound through the same map, keyed by
 * their hook name (EVENTS.md, The six existing hooks).
 */
final class Events
{
    public const HOOK = 'tssg_event';

    public static function dispatch(DomainEvent $event): void
    {
        do_action('tssg_event', $event);
        do_action('tssg_event_' . $event::NAME, $event);
    }

    public static function register(): void
    {
        foreach (Apps::all() as $app) {
            foreach ($app::listeners() as $eventClass => $callables) {
                foreach ((array) $callables as $callable) {
                    self::listen((string) $eventClass, (string) $callable);
                }
            }
        }
    }

    /**
     * Bind one listener. $eventClass is a DomainEvent class or a
     * legacy hook name; the callable's class must exist in this
     * build, or the binding is skipped.
     */
    public static function listen(string $eventClass, string $callable, int $priority = 10): void
    {
        $class = strstr($callable, '::', true);
        if ($class === false || !class_exists($class)) {
            return;
        }

        $hook = is_subclass_of($eventClass, DomainEvent::class)
            ? 'tssg_event_' . $eventClass::NAME
            : $eventClass;

        add_action($hook, $callable, $priority, 10);
    }
}
