<?php
// src/Handlers/AppSetupHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\AppSwitch;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\SettingKeys;

/**
 * Not now, on the card that offers an app's setup and on the
 * first step of the app's own wizard (APPS.md, Wizards).
 *
 * The answer is the site's: it sets app_setup_declined_<slug>,
 * which stops the offer and the app's checklist row for
 * everyone. It closes nothing: the app stays in the grid, its
 * pages still lead to the wizard, and the wizard's Finish
 * deletes the key. The person is moved to an app they may enter
 * that is set up, so the page they land on is one that works.
 */
final class AppSetupHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_app_setup';
    }

    protected static function actions(): array
    {
        return ['tssg_app_setup_decline' => 'decline'];
    }

    public static function decline(): array
    {
        $slug = self::optionalKey('app');

        if (Apps::setupOf($slug) === null) {
            throw new AjaxException('That app has no setup to decline.');
        }

        Settings::set(SettingKeys::APP_SETUP_DECLINED_PREFIX . $slug, 1);

        foreach (Apps::forUser() as $other) {
            if ($other !== $slug && !Apps::needsSetup($other)) {
                Apps::switchTo($other);
                break;
            }
        }

        return ['redirect' => AppSwitch::homeUrl()];
    }
}
