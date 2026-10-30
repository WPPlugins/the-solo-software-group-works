<?php
// src/Utils/UploadProtection.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

use TSSG\Works\Bootstrap\Edition;

/**
 * Hardens the private uploads subtree.
 *
 * Private attachments live under wp-content/uploads/tssg-works/private
 * and are served only through the authorized streaming endpoint
 * (FileStreamController). This writes a deny-all .htaccess and a
 * silence index.php into that base so a leaked path cannot be
 * fetched directly on Apache or LiteSpeed, and directory listing is
 * blocked. On servers that ignore .htaccess, the randomized stored
 * filename carries the protection.
 *
 * Because that URL carries the randomized name, private files are
 * also kept out of core's media listings (the REST collection and
 * item, the media modal's query, the upload.php list: see
 * markPrivate() for how, without a meta query), their
 * attachment pages answer 404 in every form (the page, its feeds and
 * its embed, and the ?p= and ?page_id= forms core would otherwise
 * redirect to the page's slug), and the oEmbed endpoint treats them
 * as unknown URLs. register() hooks those at boot.
 *
 * ensure() is idempotent and cheap; the upload handler calls it
 * before writing any private file.
 */
final class UploadProtection
{
    private const PRIVATE_SUBDIR = 'tssg-works/private';

    /**
     * Post meta stamped on every attachment whose file sits under
     * the private base, so a listing excludes it with one indexed
     * NOT EXISTS rather than a meta query on _wp_attached_file.
     */
    public const MARKER_META = '_tssg_private';

    /**
     * Autoloaded, and written only by the 1.1.0 backfill: '1' when
     * it found or marked a private attachment, '0' when it found
     * none, missing until it has completed (backfillPending()).
     * Stamping a file afterwards raises '0' to '1' but never creates
     * the flag, because a pre-1.1.0 private file carries no marker
     * until the backfill reaches it. A listing skips the clause on
     * '0', and on a missing flag falls back to the meta query on
     * _wp_attached_file, so a backfill that failed, and is waiting
     * for its retry (UpgradeRunner), still leaves every private file
     * out by its path.
     */
    public const FLAG_OPTION = 'tssg_works_private_attachments';

    /** The WP_Query var the listing hooks set and posts_where reads. */
    private const QUERY_VAR = 'tssg_exclude_private';

    public static function register(): void
    {
        add_filter('rest_attachment_query', [self::class, 'excludeFromQueryArgs']);
        add_filter('ajax_query_attachments_args', [self::class, 'excludeFromQueryArgs']);
        add_action('pre_get_posts', [self::class, 'excludeFromMediaList']);
        add_filter('posts_where', [self::class, 'whereNotPrivate'], 10, 2);
        add_action('added_post_meta', [self::class, 'markOnFileMeta'], 10, 4);
        add_action('updated_post_meta', [self::class, 'markOnFileMeta'], 10, 4);
        add_action('deleted_post_meta', [self::class, 'unmarkOnFileMeta'], 10, 3);
        add_filter('rest_request_before_callbacks', [self::class, 'hideRestItem'], 10, 3);
        add_filter('oembed_request_post_id', [self::class, 'hideOembed']);

        // Ahead of redirect_canonical (10), which sends an attachment
        // page straight to its file when attachment pages are off.
        add_action('template_redirect', [self::class, 'hideAttachmentPage'], 9);
        add_filter('redirect_canonical', [self::class, 'hideCanonicalRedirect']);
    }

    /**
     * Whether an attachment's stored file sits under the private base.
     */
    public static function isPrivateAttachment(int $attachmentId): bool
    {
        return self::isPrivatePath((string) get_post_meta($attachmentId, '_wp_attached_file', true));
    }

    /**
     * Query args for the REST media collection and the media modal.
     */
    public static function excludeFromQueryArgs(array $args): array
    {
        $flag = get_option(self::FLAG_OPTION, false);

        if ($flag === false) {
            $args['meta_query'] = self::withExclusion($args['meta_query'] ?? []);
        } elseif ((string) $flag === '1') {
            $args[self::QUERY_VAR] = true;
        }

        return $args;
    }

    /**
     * The wp-admin Media Library list, which queries attachments
     * through the main query rather than either filter above.
     */
    public static function excludeFromMediaList(\WP_Query $query): void
    {
        if (!is_admin() || ($GLOBALS['pagenow'] ?? '') !== 'upload.php' || !$query->is_main_query()) {
            return;
        }

        $flag = get_option(self::FLAG_OPTION, false);

        if ($flag === false) {
            $query->set('meta_query', self::withExclusion($query->get('meta_query')));
        } elseif ((string) $flag === '1') {
            $query->set(self::QUERY_VAR, true);
        }
    }

    /**
     * Leave marked attachments out of a listing the hooks above
     * flagged: a correlated NOT EXISTS on postmeta's
     * (post_id, meta_key) index, which adds no join and so no
     * GROUP BY to the media query.
     */
    public static function whereNotPrivate($where, $query = null)
    {
        if (!$query instanceof \WP_Query || !is_string($where) || !$query->get(self::QUERY_VAR)) {
            return $where;
        }

        global $wpdb;

        return $where . $wpdb->prepare(
            ' AND NOT EXISTS (SELECT 1 FROM %i AS tssg_pm WHERE tssg_pm.post_id = %i.ID AND tssg_pm.meta_key = %s)',
            $wpdb->postmeta,
            $wpdb->posts,
            self::MARKER_META
        );
    }

    /**
     * Keep the marker in step with the stored file on every write of
     * _wp_attached_file, whatever path made it (an upload, a file
     * moved by update_attached_file()).
     */
    public static function markOnFileMeta($metaId, $objectId, $metaKey, $metaValue): void
    {
        if ($metaKey !== '_wp_attached_file') {
            return;
        }

        self::markPrivate((int) $objectId, is_string($metaValue) && self::isPrivatePath($metaValue));
    }

    /** A file meta removed leaves nothing to leak. */
    public static function unmarkOnFileMeta($metaIds, $objectId, $metaKey): void
    {
        if ($metaKey === '_wp_attached_file') {
            self::markPrivate((int) $objectId, false);
        }
    }

    /**
     * Stamp or clear the marker on one attachment. Stamping one
     * raises a '0' FLAG_OPTION to '1', so listings start carrying
     * the clause; a missing flag stays missing (see FLAG_OPTION), so
     * listings keep the meta-query fallback until the backfill runs.
     */
    public static function markPrivate(int $attachmentId, bool $private): void
    {
        if ($attachmentId <= 0) {
            return;
        }

        if (!$private) {
            delete_post_meta($attachmentId, self::MARKER_META);
            return;
        }

        update_post_meta($attachmentId, self::MARKER_META, '1');

        if (get_option(self::FLAG_OPTION, false) === '0') {
            update_option(self::FLAG_OPTION, '1', true);
        }
    }

    /**
     * 1.1.0 backfill (UpgradeRunner): stamp the marker on every
     * attachment already stored under the private base, then set
     * FLAG_OPTION to say whether any attachment carries it. Never
     * lowers a '1'. Idempotent.
     *
     * One INSERT ... SELECT does the stamping, so the cost does not
     * grow a round trip per file: it runs inside the admin_init
     * catch-up, and a site with years of log and visit photos would
     * otherwise spend most of the request's 30 seconds on it, and
     * every retry the same again. An attachment that already carries
     * the marker is skipped by the anti-join, so a retried pass
     * writes nothing. The postmeta cache group is flushed where the
     * object cache can; the listings read the marker in SQL, not
     * through that cache. A failed statement throws before the flag
     * is touched, so the listings keep the path check; the step logs
     * it, lets the pass complete, and is retried on a later admin
     * load until it succeeds (UpgradeRunner::retryPrivateMarkers()).
     *
     * An upload that lands mid-backfill stamps its marker before it
     * reads the flag, so the '0' written here is checked once more
     * against the marker rows: either the upload saw the '0' and
     * raised it, or the recheck finds its marker.
     *
     * @return int Attachments newly marked
     */
    public static function backfillMarkers(): int
    {
        global $wpdb;

        $result = $wpdb->query($wpdb->prepare(
            'INSERT INTO %i (post_id, meta_key, meta_value)'
                . ' SELECT DISTINCT f.post_id, %s, %s FROM %i AS f'
                . ' INNER JOIN %i AS p ON p.ID = f.post_id AND p.post_type = %s'
                . ' LEFT JOIN %i AS m ON m.post_id = f.post_id AND m.meta_key = %s'
                . ' WHERE f.meta_key = %s AND f.meta_value LIKE %s AND m.meta_id IS NULL',
            $wpdb->postmeta,
            self::MARKER_META,
            '1',
            $wpdb->postmeta,
            $wpdb->posts,
            'attachment',
            $wpdb->postmeta,
            self::MARKER_META,
            '_wp_attached_file',
            $wpdb->esc_like(self::PRIVATE_SUBDIR . '/') . '%'
        ));

        // A failed stamp must not go on to write a '0' over private
        // files the listings would then show: the flag stays missing,
        // and the backfill is retried.
        if ($result === false) {
            Log::debug('[UploadProtection] marker backfill failed: ' . $wpdb->last_error);
            throw new \RuntimeException('Private attachment markers failed.');
        }

        $marked = (int) $result;

        if ($marked > 0 && function_exists('wp_cache_supports') && wp_cache_supports('flush_group')) {
            wp_cache_flush_group('post_meta');
        }

        if ($marked > 0 || self::anyMarked()) {
            update_option(self::FLAG_OPTION, '1', true);
            return $marked;
        }

        if (get_option(self::FLAG_OPTION, false) !== '1') {
            update_option(self::FLAG_OPTION, '0', true);

            if (self::anyMarked()) {
                update_option(self::FLAG_OPTION, '1', true);
            }
        }

        return $marked;
    }

    /**
     * Whether the backfill has yet to complete: FLAG_OPTION is
     * missing. Free once it has, since the flag is autoloaded.
     */
    public static function backfillPending(): bool
    {
        return get_option(self::FLAG_OPTION, false) === false;
    }

    /** Whether any attachment carries the marker. */
    private static function anyMarked(): bool
    {
        global $wpdb;

        return (bool) $wpdb->get_var($wpdb->prepare(
            'SELECT 1 FROM %i WHERE meta_key = %s LIMIT 1',
            $wpdb->postmeta,
            self::MARKER_META
        ));
    }

    private static function isPrivatePath(string $file): bool
    {
        return str_starts_with($file, self::PRIVATE_SUBDIR . '/');
    }

    /**
     * /wp/v2/media/{id} exposes the same source_url as the
     * collection, so a private item answers the way a missing id
     * does. This runs before the route's callbacks because an error
     * cannot come back through rest_prepare_attachment: the media
     * controller reads that filter's result as a response object.
     */
    public static function hideRestItem($response, array $handler, \WP_REST_Request $request)
    {
        $controller = is_array($handler['callback'] ?? null) ? $handler['callback'][0] : null;
        $id         = (int) ($request->get_url_params()['id'] ?? 0);

        if ($controller instanceof \WP_REST_Attachments_Controller && $id > 0 && self::isPrivateAttachment($id)) {
            return new \WP_Error('rest_post_invalid_id', __('Invalid post ID.', 'the-solo-software-group-works'), ['status' => 404]);
        }

        return $response;
    }

    /**
     * Core's /oembed/1.0/embed answers with the title, and for an
     * image a thumbnail_url that is the private file itself. A
     * private attachment resolves to no post, so the endpoint answers
     * as it does for a URL it does not know.
     */
    public static function hideOembed($postId)
    {
        if ((int) $postId > 0 && self::isPrivateAttachment((int) $postId)) {
            return 0;
        }

        return $postId;
    }

    /**
     * A private attachment's page is a 404. redirect_canonical comes
     * off for the request, or its 404 pass would send ?attachment_id
     * on to the attachment's permalink.
     *
     * set_404() keeps is_feed on purpose and nothing resets is_embed,
     * so the template loader would still print the attachment's feed
     * (the file URL in its guid and content) or its embed card. Both
     * flags come off, and the query is emptied so no template can
     * loop the attachment or read it as the queried object.
     */
    public static function hideAttachmentPage(): void
    {
        if (!is_attachment() || !self::isPrivateAttachment((int) get_queried_object_id())) {
            return;
        }

        global $wp_query;
        $wp_query->set_404();
        $wp_query->is_feed  = false;
        $wp_query->is_embed = false;

        $wp_query->posts             = [];
        $wp_query->post_count        = 0;
        $wp_query->post              = null;
        $wp_query->queried_object    = null;
        $wp_query->queried_object_id = null;

        status_header(404);
        nocache_headers();
        remove_action('template_redirect', 'redirect_canonical');
    }

    /**
     * A query for a private attachment by id that is not an
     * attachment query (?p=, ?page_id=, with or without &embed=1)
     * finds nothing and is a 404, so hideAttachmentPage() never sees
     * it; redirect_canonical would then answer 301 to the
     * attachment's permalink, and walking ?p=N would list every
     * private upload and its filename slug. No redirect for those:
     * they stay the 404 they already are.
     *
     * @param string|false $redirectUrl
     * @return string|false
     */
    public static function hideCanonicalRedirect($redirectUrl)
    {
        if (!is_404()) {
            return $redirectUrl;
        }

        $id = max(
            (int) get_query_var('p'),
            (int) get_query_var('page_id'),
            (int) get_query_var('attachment_id')
        );

        if ($id > 0 && get_post_type($id) === 'attachment' && self::isPrivateAttachment($id)) {
            return false;
        }

        return $redirectUrl;
    }

    /**
     * Whether a URL points at a file in this site's uploads that is
     * not under the private base. A profile photo is embedded by URL
     * in client email and MMS, so it must be one: an outside URL can
     * track opens, and a private file is served only through the
     * token stream and would never load in an email anyway. The save
     * handler refuses anything else, and PhotoHtmlBuilder drops a
     * stored value that fails, which covers one saved before the
     * check existed.
     *
     * Both sides are compared as https so a site that moved schemes
     * keeps its existing photos. The path is decoded and its empty
     * and '.' segments dropped before the checks, so neither %2e%2e
     * nor tssg-works/./private slips past them.
     */
    public static function isPublicUploadsUrl(string $url): bool
    {
        $url = trim($url);

        if (!preg_match('#^https?://#i', $url)) {
            return false;
        }

        $base = untrailingslashit(set_url_scheme(wp_get_upload_dir()['baseurl'], 'https'));
        $url  = set_url_scheme($url, 'https');

        if (!str_starts_with($url, $base . '/')) {
            return false;
        }

        $rest     = substr($url, strlen($base) + 1);
        $path     = substr($rest, 0, strcspn($rest, '?#'));
        $segments = explode('/', str_replace('\\', '/', rawurldecode($path)));
        $segments = array_filter($segments, static fn(string $s): bool => $s !== '' && $s !== '.');

        if (in_array('..', $segments, true)) {
            return false;
        }

        return !str_starts_with(strtolower(implode('/', $segments) . '/'), self::PRIVATE_SUBDIR . '/');
    }

    /**
     * Add the private-path exclusion to an existing meta query. An
     * attachment with no stored file has nothing to leak, so it stays.
     * Used only until the 1.1.0 backfill has stamped the markers
     * (FLAG_OPTION missing): it joins postmeta twice and groups the
     * whole library, which is what the marker avoids.
     */
    private static function withExclusion(mixed $metaQuery): array
    {
        $clause = [
            'relation' => 'OR',
            [
                'key'     => '_wp_attached_file',
                'compare' => 'NOT EXISTS',
            ],
            [
                'key'     => '_wp_attached_file',
                'value'   => self::PRIVATE_SUBDIR . '/',
                'compare' => 'NOT LIKE',
            ],
        ];

        if (empty($metaQuery) || !is_array($metaQuery)) {
            return [$clause];
        }

        return ['relation' => 'AND', $metaQuery, $clause];
    }

    /**
     * Absolute path to the private uploads base.
     */
    public static function privateBaseDir(): string
    {
        return wp_upload_dir()['basedir'] . '/' . self::PRIVATE_SUBDIR;
    }

    /**
     * Create the private base and its protection files if missing.
     */
    public static function ensure(): void
    {
        $dir = self::privateBaseDir();

        if (!is_dir($dir)) {
            wp_mkdir_p($dir);
        }

        self::writeIfMissing($dir . '/.htaccess', self::htaccess());
        self::writeIfMissing($dir . '/index.php', "<?php\n// Silence is golden.\n");
    }

    private static function writeIfMissing(string $path, string $contents): void
    {
        if (!file_exists($path)) {
            @file_put_contents($path, $contents);
        }
    }

    private static function htaccess(): string
    {
        return '# ' . Edition::PRODUCT . " protected uploads.\n"
            . "# Files here are served only through the authorized streaming\n"
            . "# endpoint. Direct web access is denied.\n\n"
            . "<IfModule mod_authz_core.c>\n"
            . "    Require all denied\n"
            . "</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\n"
            . "    Order allow,deny\n"
            . "    Deny from all\n"
            . "</IfModule>\n\n"
            . "Options -Indexes\n";
    }
}
