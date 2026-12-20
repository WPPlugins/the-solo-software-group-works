<?php
// src/Mail/Seams.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Mail;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Contracts\MailConsumer;
use TSSG\Works\Mail\Actions\ThreadAction;

/**
 * What the apps add to Mail beside the records it files on (MAIL.md,
 * Part 11, The seams; the records are Filing::records()): the actions
 * on a conversation, the client card's panels, and the takers of a
 * mailbox's mail. Each list is read app by app as Apps::all() lists
 * them, as Parties reads its sources, so every entry keeps the app
 * that named it and a reader can ask whether a person was given that
 * app. A class the build does not carry, or one of another kind, is
 * passed over, so the free build may strip one.
 *
 * Both editions carry it. The actions are the paid edition's
 * (Mail\Actions), so in the free edition actions() is empty, and no
 * screen of the free edition draws a panel or reads a mailbox for a
 * consumer.
 */
final class Seams
{
    /**
     * Core's own actions on a conversation, offered ahead of every
     * app's (MAIL.md, Part 11, Save as; Part 12, Teaching). Named as
     * strings the free build strips the classes of.
     */
    public const CORE_ACTIONS = [
        Actions\SaveToAddressBook::class,
        Actions\NotACustomer::class,
        Actions\Block::class,
        Actions\NotSpam::class,
    ];

    /** How a consumer's key is written: the app's slug, a dot and a word, as the mailbox's column holds it. */
    private const CONSUMER_KEY = '/^[a-z0-9_]+\.[a-z0-9_]+$/';

    private const CONSUMER_KEY_LENGTH = 40;

    /** How a view is named, flat across every root. */
    private const VIEW_NAME = '/^[a-z0-9_-]+(?:\.[a-z0-9_-]+)*$/';

    /** @var ?list<array{app: string, class: class-string<ThreadAction>}> */
    private static ?array $actions = null;

    /**
     * The actions a conversation may offer, core's first, then each
     * app's in the order the apps list them. Of two that share a key
     * the first is kept.
     *
     * @return list<array{app: string, class: class-string<ThreadAction>}> app is '' for core's own
     */
    public static function actions(): array
    {
        if (self::$actions !== null) {
            return self::$actions;
        }

        self::$actions = [];

        if (!class_exists(ThreadAction::class)) {
            return self::$actions;
        }

        $named = array_map(static fn (string $class): array => ['', $class], self::CORE_ACTIONS);

        foreach (Apps::all() as $slug => $app) {
            foreach ($app::mailActions() as $class) {
                $named[] = [(string) $slug, $class];
            }
        }

        $keys = [];

        foreach ($named as [$app, $class]) {
            if (!is_string($class) || !class_exists($class) || !is_subclass_of($class, ThreadAction::class)) {
                continue;
            }

            $key = $class::key();

            if ($key === '' || isset($keys[$key])) {
                continue;
            }

            $keys[$key]      = true;
            self::$actions[] = ['app' => $app, 'class' => $class];
        }

        return self::$actions;
    }

    /**
     * The views the client card draws for a party of each kind
     * (Parties' kinds), each app's in the order the apps list them.
     * Each view is drawn through @includeIf and given $party and
     * $thread.
     *
     * @return array<string, list<array{app: string, view: string}>>
     */
    public static function panels(): array
    {
        $panels = [];

        foreach (Apps::all() as $slug => $app) {
            foreach ($app::mailPanels() as $kind => $views) {
                if (!is_string($kind) || $kind === '') {
                    continue;
                }

                foreach ((array) $views as $view) {
                    if (is_string($view) && preg_match(self::VIEW_NAME, $view) === 1) {
                        $panels[$kind][] = ['app' => (string) $slug, 'view' => $view];
                    }
                }
            }
        }

        return $panels;
    }

    /**
     * The takers of a mailbox's mail, by the key a mailbox is marked
     * with. A key not written as one is passed over, and of two apps
     * that name one key the first keeps it.
     *
     * @return array<string, array{app: string, class: class-string<MailConsumer>}>
     */
    public static function consumers(): array
    {
        $consumers = [];

        foreach (Apps::all() as $slug => $app) {
            foreach ($app::mailConsumers() as $key => $class) {
                if (!is_string($key) || strlen($key) > self::CONSUMER_KEY_LENGTH || preg_match(self::CONSUMER_KEY, $key) !== 1
                    || isset($consumers[$key])
                    || !is_string($class) || !class_exists($class) || !is_subclass_of($class, MailConsumer::class)
                ) {
                    continue;
                }

                $consumers[$key] = ['app' => (string) $slug, 'class' => $class];
            }
        }

        return $consumers;
    }
}
