<?php
// src/Handlers/AbstractAjaxHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use TSSG\Works\Bootstrap\Access;

/**
 * Admin AJAX base. Registers wp_ajax_<key> per actions() entry
 * and enforces capability() before each call. Every subclass
 * declares its own nonceAction(); there is no shared default, so
 * a handler without one cannot be instantiated. Public-facing
 * endpoints extend AbstractPublicAjaxHandler instead.
 */
abstract class AbstractAjaxHandler
{
    use HandlesAjaxDispatch;

    /**
     * Capability required for any action on this handler.
     * Resolves from the Access handler map; unmapped handlers
     * fail closed to the admin tier. Handlers whose tier
     * depends on the posted model context override this.
     */
    protected static function capability(): string
    {
        return Access::capabilityForHandler(static::class);
    }

    /**
     * License feature every action on this handler needs, as an
     * Access::FEATURE_* value; '' means ungated. The page that
     * fronts a paid handler locks on Free, but a page is not a
     * gate: the request can be replayed without it. Handlers whose
     * gate depends on the posted target call requireFeature()
     * from the action instead.
     */
    protected static function licenseFeature(): string
    {
        return '';
    }

    /**
     * Refuse when the license does not cover a feature. The
     * message names the feature and the tier the way the locked
     * page and the inline note do, so a refused request reads as
     * the same lock, not as a fault.
     */
    protected static function requireFeature(string $feature): void
    {
        if ($feature === '' || Access::allows($feature)) {
            return;
        }

        throw new AjaxException(self::featureLockMessage($feature), 403);
    }

    /**
     * requireFeature()'s refusal, for a handler that answers in
     * another shape (an autosave's __global error).
     */
    protected static function featureLockMessage(string $feature): string
    {
        return Access::featureTitle($feature) . ' is a '
            . ucfirst(Access::featureTier($feature)) . ' feature.';
    }

    /**
     * nopriv is intentionally not registered; logged-out users
     * can not reach this handler. Each hook is bound with the
     * action it registers, so dispatch() routes on that value
     * rather than reading the action back out of the request.
     */
    /**
     * The wp_ajax actions this handler registers. GlobalAssets mints a
     * nonce only for an action a handler the build carries registers,
     * so the free build's map names nothing it stripped.
     *
     * @return string[]
     */
    public static function registeredActions(): array
    {
        return array_keys(static::actions());
    }

    public static function register(): void
    {
        foreach (array_keys(static::actions()) as $wpAction) {
            add_action(
                'wp_ajax_' . $wpAction,
                static fn () => static::dispatch($wpAction)
            );
        }
    }
}
