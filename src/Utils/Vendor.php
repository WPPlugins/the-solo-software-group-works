<?php
// src/Utils/Vendor.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

/**
 * The TSSG-owned addresses the plugin links to.
 *
 * The four legal documents are cited by name inside the Terms and
 * the DPA and link to each other, so they have to stay in step
 * with what is published. A legal document pointing at a dead link is worse
 * than one pointing nowhere, and hunting down every place a path
 * was hardcoded is the failure this class exists to prevent.
 *
 * Not settings. A customer does not configure where our own
 * documents live, and a filterable value here would let a site
 * substitute its own terms for ours.
 *
 * One more vendor address still sits as a private const on
 * BugReportService. It belongs here too, and is left alone for now
 * rather than duplicated, so this stays the single definition of
 * everything it does hold.
 */
final class Vendor
{
    /** The company, as it signs footers, emails, and legal copy. */
    public const COMPANY = 'The Solo Software Group';

    public const SITE_URL = 'https://thesolosoftwaregroup.com';

    /**
     * Where the About panel on Settings > System sends people: the
     * plain-language page about this product, not the company.
     * Each TSSG product carries its own, so a later accounting or
     * ERP plugin points at its own page, never at this one.
     */
    public const ABOUT_URL = self::SITE_URL . '/about-works/';

    /**
     * Where every upgrade link lands: locked module pages, the
     * locked note on a settings section, the plugin-row link on a
     * free install. Lives here rather than on LicenseService
     * because the free build ships no license code and still has
     * to point somewhere.
     */
    public const PRICING_URL = self::SITE_URL . '/pricing/';

    /**
     * Where a buyer gets the Pro zip: the Pro page's first step on
     * the free build. Public, no key; the key is pasted once, on
     * Settings > System, to activate.
     */
    public const DOWNLOAD_URL = self::SITE_URL . '/download/';

    public const TERMS_URL          = self::SITE_URL . '/terms-of-service/';
    public const PRIVACY_URL        = self::SITE_URL . '/privacy-policy/';
    public const DPA_URL            = self::SITE_URL . '/dpa/';
    public const SUB_PROCESSORS_URL = self::SITE_URL . '/sub-processors/';

    /**
     * The four documents as label => url, for the System tab.
     *
     * The legal gate is shown once and never returns, so without a
     * permanent home the documents someone agreed to would become
     * unreachable from inside the plugin the moment they accepted.
     *
     * @return array<string, string>
     */
    public static function legalLinks(): array
    {
        return [
            'Terms of Service'          => self::TERMS_URL,
            'Privacy Policy'            => self::PRIVACY_URL,
            'Data Processing Agreement' => self::DPA_URL,
            'Sub-processors'            => self::SUB_PROCESSORS_URL,
        ];
    }
}
