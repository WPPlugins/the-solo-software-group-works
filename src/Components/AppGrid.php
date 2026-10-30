<?php
// src/Components/AppGrid.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Components;

defined('ABSPATH') || exit;

use TSSG\Works\Vendor\Illuminate\View\Component;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Bootstrap\AppSwitch;

/**
 * The app grid behind the brand tile (APPS.md, The app grid): the
 * Dashboard first, then one tile per app the person may enter
 * (Apps::forUser(), in app order) with its icon, label, pitch and
 * state. The active app wears the gold ring; an available one
 * switches through AppSwitch::url(), a nonced GET like Add New; a
 * locked one, which the build carries and the license does not
 * cover, wears the padlock the dashboard tiles use and opens the
 * app's locked page. An app the person holds no grant for is not
 * drawn.
 *
 * Rendered twice like x-tssg.account-menu: as the panel of the
 * brand tile's disclosure and as the panel of the first row of the
 * mobile nav menu. $placement is 'brand' or 'menu' and only tags
 * the markup for header.css; header.js closes both the same way.
 */
class AppGrid extends Component
{
    public string $placement;
    /** The active app's label, for the row that opens the grid; '' with no app. */
    public string $activeLabel;
    public string $dashboardUrl;
    /** @var list<array{slug: string, label: string, icon: string, pitch: string, state: string, url: string, tier: string}> */
    public array $tiles;

    public function __construct(string $placement = 'brand')
    {
        $this->placement    = $placement === 'menu' ? 'menu' : 'brand';
        $this->dashboardUrl = AppSwitch::homeUrl();

        $active = Apps::active();
        $app    = Apps::get($active);

        $this->activeLabel = $app !== null ? $app::LABEL : '';
        $this->tiles       = [];

        foreach (Apps::forUser() as $slug) {
            $this->tiles[] = self::tile($slug, $slug === $active);
        }
    }

    /** One tile: active, available or locked, with the link each state opens. */
    private static function tile(string $slug, bool $active): array
    {
        $app     = Apps::get($slug);
        $feature = $app::FEATURE;
        $locked  = !$active && $feature !== '' && Access::carries($feature) && !Access::allows($feature);

        if ($active) {
            $url = AppSwitch::homeUrl();
        } elseif ($locked) {
            $url = self::lockedUrl($app);
        } else {
            $url = AppSwitch::url($slug);
        }

        return [
            'slug'  => $slug,
            'label' => $app::LABEL,
            'icon'  => $app::ICON,
            'pitch' => $app::PITCH,
            'state' => $active ? 'active' : ($locked ? 'locked' : 'available'),
            'url'   => $url,
            'tier'  => $feature !== '' ? ucfirst(Access::featureTier($feature)) : '',
        ];
    }

    /** The app's locked page: the first it lists, else its home after a switch. */
    private static function lockedUrl(string $app): string
    {
        $slug = array_key_first($app::lockedPages());

        return $slug !== null ? admin_url('admin.php?page=' . $slug) : AppSwitch::url($app::SLUG);
    }

    public function render()
    {
        return 'admin.components.app-grid';
    }
}
