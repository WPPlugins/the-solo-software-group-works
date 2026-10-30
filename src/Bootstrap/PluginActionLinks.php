<?php
// src/Bootstrap/PluginActionLinks.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Bootstrap;

use TSSG\Works\Bootstrap\Enqueue\AssetConfig;
use TSSG\Works\Utils\Vendor;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Action links on the plugin's row on the Plugins screen.
 *
 * Paid: Get <product> Pro Sovereign | Settings | Deactivate.
 * Free: Settings | Get <product> Pro | Deactivate.
 * Deactivate is supplied by core; the upsell and Settings links
 * are prepended so they sit ahead of it. The Sovereign link is
 * accented (gold to teal) by plugin-row.css, loaded on the
 * Plugins screen only since the token :root is not present
 * there. The free edition's link is plain, so it loads nothing.
 */
final class PluginActionLinks
{
    private const SOVEREIGN_URL = 'https://thesolosoftwaregroup.com/#sovereign';
    private const SETTINGS_SLUG = 'tssg-settings';

    public static function register(): void
    {
        add_filter(
            'plugin_action_links_' . plugin_basename( TSSG_WORKS_PLUGIN_FILE ),
            [self::class, 'actionLinks']
        );

        add_action( 'admin_enqueue_scripts', [self::class, 'styles'] );
    }

    /**
     * @param array<string, string> $links
     * @return array<string, string>
     */
    public static function actionLinks( array $links ): array
    {
        $settings = sprintf(
            '<a href="%s">%s</a>',
            esc_url( admin_url( 'admin.php?page=' . self::SETTINGS_SLUG ) ),
            esc_html__( 'Settings', 'the-solo-software-group-works' )
        );

        // The free edition carries one plain Get Pro link after
        // Settings, pointing at the pricing page. The paid edition
        // keeps the Sovereign accent link first.
        if ( Edition::isFree() ) {
            $upgrade = sprintf(
                '<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
                esc_url( Vendor::PRICING_URL ),
                sprintf(
                    /* translators: %s: paid edition name */
                    esc_html__( 'Get %s', 'the-solo-software-group-works' ),
                    esc_html( Edition::proName() )
                )
            );

            return array_merge(
                ['settings' => $settings, 'upgrade' => $upgrade],
                $links
            );
        }

        $sovereign = sprintf(
            '<a class="tssg-plugin-sovereign" href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
            esc_url( self::SOVEREIGN_URL ),
            sprintf(
                /* translators: %s: paid edition name */
                esc_html__( 'Get %s Sovereign', 'the-solo-software-group-works' ),
                esc_html( Edition::proName() )
            )
        );

        return array_merge(
            ['sovereign' => $sovereign, 'settings' => $settings],
            $links
        );
    }

    /**
     * Loads the Sovereign link accent on the Plugins screen only.
     * The free edition's row has nothing styled, so it enqueues
     * nothing there.
     */
    public static function styles( string $hook ): void
    {
        if ( $hook !== 'plugins.php' || Edition::isFree() ) {
            return;
        }

        AssetConfig::style( 'tssg-plugin-row', 'plugin-row.css' );
    }
}
