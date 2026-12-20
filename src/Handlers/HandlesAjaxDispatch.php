<?php
// src/Handlers/HandlesAjaxDispatch.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

use Throwable;
use TSSG\Works\Apps\Apps;
use TSSG\Works\Bootstrap\Access;
use TSSG\Works\Contracts\RowScoped;
use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\CalendarEntry;
use TSSG\Works\Model\Mailbox;
use TSSG\Works\Model\MailboxMember;
use TSSG\Works\Model\MailThread;
use TSSG\Works\Service\NotificationService;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Utils\Log;

/**
 * Dispatch envelope and request-input helpers for
 * AbstractAjaxHandler.
 *
 * Handler code reads request input only through the helpers
 * below; no action method touches $_POST, $_GET or $_FILES
 * itself. doDispatch() verifies the nonce, the capability and,
 * for a handler an app registered, that app's grant (ROLES.md)
 * before the action runs, and each helper opens with the same
 * nonce check, written as an if that throws, so the check sits
 * beside every read: after doDispatch() it is a hash comparison
 * whose outcome cannot differ. The registry is untouched: the
 * helpers verify the same nonceAction() the dispatcher used.
 *
 * The check is wp_verify_nonce() as the condition of an if, in
 * the function that reads. Not check_ajax_referer() with false as
 * its third argument, and not a wrapper handed the result: the
 * wp.org review's scan reads the first as a check that never
 * stops execution and does not credit the second, and lists
 * every function that holds either.
 */
trait HandlesAjaxDispatch
{
    /** The wp_ajax action this request was dispatched on. */
    private static string $dispatchedAction = '';

    /**
     * Map of WP action name (no wp_ajax_ prefix) to a public static
     * method on the subclass returning array or throwing AjaxException.
     *
     * @return array<string, string>
     */
    abstract protected static function actions(): array;

    abstract protected static function nonceAction(): string;

    /**
     * Capability every action on the handler needs; the dispatcher
     * checks it with current_user_can() after the nonce.
     */
    abstract protected static function capability(): string;

    /** License feature every action needs ('' for none); see requireFeature(). */
    abstract protected static function licenseFeature(): string;

    abstract protected static function requireFeature(string $feature): void;

    /**
     * Bound to every wp_ajax_* hook by the parent's register(), which
     * passes the action it bound. The method and the tier therefore
     * come from the value the hook was registered with, never from
     * the request; a GET link (the import row report) resolves the
     * same way a POST does.
     */
    public static function dispatch(string $wpAction): void
    {
        self::$dispatchedAction = $wpAction;

        $method = static::actions()[$wpAction] ?? null;

        if ($method === null || !method_exists(static::class, $method)) {
            wp_send_json_error(['message' => 'Unknown action.'], 400);
        }

        static::doDispatch($method, $wpAction);
    }

    /**
     * The wp_ajax action this request is for, as dispatch() routed
     * it. A handler whose tier depends on the action
     * (ImportHandler::capability()) reads it here.
     */
    protected static function dispatchedAction(): string
    {
        return self::$dispatchedAction;
    }

    protected static function doDispatch(string $method, string $wpAction): void
    {
        $tag    = '[' . self::shortClassName() . ']';
        $userId = get_current_user_id();

        Log::trace("{$tag} dispatch action={$wpAction} user={$userId}");

        try {
            $nonceAction = static::nonceAction();
            if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), $nonceAction)) {
                Log::debug("{$tag} nonce fail: expected action={$nonceAction}");
                throw new AjaxException('Invalid or expired nonce.', 403);
            }

            if (!current_user_can(static::capability())) {
                throw new AjaxException('You do not have permission to do that.', 403);
            }

            $app = Apps::ownerOfHandler(static::class);
            if ($app !== null && !Access::hasApp($app)) {
                throw new AjaxException('You do not have access to the app this action belongs to.', 403);
            }

            static::requireFeature(static::licenseFeature());

            $payload = static::$method();

            Log::trace("{$tag} dispatch action={$wpAction} ok");
            wp_send_json_success(self::withHeldEmails($payload));
        } catch (AjaxException $e) {
            Log::debug("{$tag} dispatch action={$wpAction} failed: " . $e->getMessage());
            wp_send_json_error(
                array_merge(['message' => $e->getMessage()], $e->data()),
                $e->statusCode()
            );
        } catch (Throwable $e) {
            Log::debug(
                "{$tag} dispatch action={$wpAction} error: "
                . get_class($e) . ': ' . $e->getMessage()
            );
            Log::debug("{$tag} trace: " . $e->getTraceAsString());
            wp_send_json_error(['message' => 'Server error.'], 500);
        }
    }

    // Request input
    //
    // Every helper opens with the nonce check and then makes one
    // sanitized read. Nothing is assigned raw first.

    /** Whether the request posted $key at all, whatever its value. */
    protected static function hasPosted(string $key): bool
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), static::nonceAction())) {
            throw new AjaxException('Invalid or expired nonce.', 403);
        }

        return isset($_POST[$key]);
    }

    protected static function requireInt(string $key): int
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), static::nonceAction())) {
            throw new AjaxException('Invalid or expired nonce.', 403);
        }

        $val = isset($_POST[$key]) ? sanitize_text_field(wp_unslash((string) $_POST[$key])) : null;
        if ($val === null || $val === '') {
            throw new AjaxException("Missing required parameter: {$key}");
        }
        return (int) $val;
    }

    protected static function optionalInt(string $key, int $default = 0): int
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), static::nonceAction())) {
            throw new AjaxException('Invalid or expired nonce.', 403);
        }

        $val = isset($_POST[$key]) ? sanitize_text_field(wp_unslash((string) $_POST[$key])) : null;
        return ($val === null || $val === '') ? $default : (int) $val;
    }

    protected static function optionalFloat(string $key, float $default = 0.0): float
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), static::nonceAction())) {
            throw new AjaxException('Invalid or expired nonce.', 403);
        }

        $val = isset($_POST[$key]) ? sanitize_text_field(wp_unslash((string) $_POST[$key])) : null;
        return ($val === null || $val === '') ? $default : (float) $val;
    }

    protected static function requireString(string $key): string
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), static::nonceAction())) {
            throw new AjaxException('Invalid or expired nonce.', 403);
        }

        $val = isset($_POST[$key]) ? sanitize_text_field(wp_unslash((string) $_POST[$key])) : null;
        if ($val === null) {
            throw new AjaxException("Missing required parameter: {$key}");
        }
        return $val;
    }

    protected static function optionalString(string $key, string $default = ''): string
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), static::nonceAction())) {
            throw new AjaxException('Invalid or expired nonce.', 403);
        }

        return isset($_POST[$key]) ? sanitize_text_field(wp_unslash((string) $_POST[$key])) : $default;
    }

    protected static function optionalTextarea(string $key, string $default = ''): string
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), static::nonceAction())) {
            throw new AjaxException('Invalid or expired nonce.', 403);
        }

        return isset($_POST[$key]) ? sanitize_textarea_field(wp_unslash((string) $_POST[$key])) : $default;
    }

    /** Rich text: what wp_kses_post() keeps. */
    protected static function optionalHtml(string $key, string $default = ''): string
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), static::nonceAction())) {
            throw new AjaxException('Invalid or expired nonce.', 403);
        }

        return isset($_POST[$key]) ? wp_kses_post(wp_unslash((string) $_POST[$key])) : $default;
    }

    /**
     * Plain text with every tag stripped and nothing else touched:
     * a bare "<" and percent signs survive, which
     * sanitize_textarea_field() would not keep.
     */
    protected static function optionalPlain(string $key, string $default = ''): string
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), static::nonceAction())) {
            throw new AjaxException('Invalid or expired nonce.', 403);
        }

        return isset($_POST[$key]) ? wp_strip_all_tags(wp_unslash((string) $_POST[$key])) : $default;
    }

    protected static function optionalUrl(string $key, string $default = ''): string
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), static::nonceAction())) {
            throw new AjaxException('Invalid or expired nonce.', 403);
        }

        return isset($_POST[$key]) ? esc_url_raw(wp_unslash((string) $_POST[$key])) : $default;
    }

    /** A slug-shaped value: lowercase letters, digits, underscore and hyphen. */
    protected static function optionalKey(string $key, string $default = ''): string
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), static::nonceAction())) {
            throw new AjaxException('Invalid or expired nonce.', 403);
        }

        return isset($_POST[$key]) ? sanitize_key($_POST[$key]) : $default;
    }

    /**
     * A list of slug-shaped values, blanks dropped.
     *
     * @return string[]
     */
    protected static function optionalKeyList(string $key): array
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), static::nonceAction())) {
            throw new AjaxException('Invalid or expired nonce.', 403);
        }

        $raw = isset($_POST[$key]) ? map_deep(wp_unslash($_POST[$key]), 'sanitize_key') : [];

        if (!is_array($raw)) {
            return [];
        }

        return array_values(array_filter($raw, static fn ($k) => is_string($k) && $k !== ''));
    }

    /**
     * A checkbox or flag. Absent means $default; a posted value is
     * read the way filter_var() reads booleans ('1', 'true', 'on'
     * and 'yes' are true).
     */
    protected static function optionalBool(string $key, bool $default = false): bool
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), static::nonceAction())) {
            throw new AjaxException('Invalid or expired nonce.', 403);
        }

        return isset($_POST[$key])
            ? (bool) filter_var(wp_unslash($_POST[$key]), FILTER_VALIDATE_BOOLEAN)
            : $default;
    }

    /**
     * A list of record ids from POST, as an array or a CSV string,
     * so both bulk JS shapes work. Positive, unique, in posted order.
     *
     * @return int[]
     */
    protected static function optionalIds(string $key = 'ids'): array
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), static::nonceAction())) {
            throw new AjaxException('Invalid or expired nonce.', 403);
        }

        $raw = isset($_POST[$key]) ? map_deep(wp_unslash($_POST[$key]), 'sanitize_text_field') : [];

        if (is_string($raw)) {
            $raw = explode(',', $raw);
        }

        if (!is_array($raw)) {
            return [];
        }

        $ids = [];
        foreach ($raw as $v) {
            $i = (int) $v;
            if ($i > 0) {
                $ids[] = $i;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * A structured value posted as an array or as a JSON string.
     * Every leaf is sanitized as text. An empty array when nothing
     * was posted; null when what was posted did not decode to an
     * array, so the caller can tell a bad value from an absent one.
     */
    protected static function optionalJson(string $key): ?array
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), static::nonceAction())) {
            throw new AjaxException('Invalid or expired nonce.', 403);
        }

        if (!isset($_POST[$key])) {
            return [];
        }

        $raw = is_array($_POST[$key])
            ? map_deep(wp_unslash($_POST[$key]), 'sanitize_text_field')
            : json_decode(sanitize_text_field(wp_unslash((string) $_POST[$key])), true);

        return is_array($raw) ? map_deep($raw, 'sanitize_text_field') : null;
    }

    /**
     * A query-string argument, for the one action reached by a link
     * rather than a post (the import row report); the nonce rides
     * the same query string, and $_REQUEST holds it either way.
     */
    protected static function optionalQueryArg(string $key, string $default = ''): string
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), static::nonceAction())) {
            throw new AjaxException('Invalid or expired nonce.', 403);
        }

        return isset($_GET[$key]) ? sanitize_text_field(wp_unslash((string) $_GET[$key])) : $default;
    }

    /**
     * The upload posted under $key, read member by member: the name
     * sanitized, the browser's type reduced to a mime string, the
     * numbers cast. tmp_name is the path PHP wrote the upload to,
     * and is_uploaded_file() confirms that is what it is. 400 when
     * no complete upload was posted.
     *
     * @return array{name: string, type: string, tmp_name: string, error: int, size: int}
     */
    protected static function requireUpload(string $key): array
    {
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['nonce'] ?? '')), static::nonceAction())) {
            throw new AjaxException('Invalid or expired nonce.', 403);
        }

        if (!isset(
            $_FILES[$key]['name'],
            $_FILES[$key]['type'],
            $_FILES[$key]['tmp_name'],
            $_FILES[$key]['error'],
            $_FILES[$key]['size']
        )) {
            throw new AjaxException('No file provided.');
        }

        $file = [
            'name'     => sanitize_file_name(wp_unslash($_FILES[$key]['name'])),
            'type'     => sanitize_mime_type(wp_unslash($_FILES[$key]['type'])),
            'tmp_name' => (string) $_FILES[$key]['tmp_name'], // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a server-written path, confirmed by is_uploaded_file() below
            'error'    => (int) $_FILES[$key]['error'],
            'size'     => (int) $_FILES[$key]['size'],
        ];

        if ($file['error'] === UPLOAD_ERR_OK && !is_uploaded_file($file['tmp_name'])) {
            throw new AjaxException('No file provided.');
        }

        return $file;
    }

    /**
     * Resolve a model from a POST id key. 400 on missing id, 404 on miss.
     *
     * @template T of object
     * @param class-string<T> $modelClass
     * @return T
     */
    protected static function requireModel(string $modelClass, string $idKey): object
    {
        $id    = static::requireInt($idKey);
        $model = $modelClass::find($id);

        if (!$model) {
            $name = self::classBasename($modelClass);
            throw new AjaxException("{$name} not found.", 404);
        }

        return $model;
    }

    /**
     * A record a handler is about to write to on a class the request
     * named, loaded and asked for the edit ability
     * (Access::canActOn()), as the autosave asks of every record it
     * writes. A model that keeps a person to their own rows
     * (RowScoped: a Servicer's receipt or trip, a visit) refuses a
     * missing record in the words someone else's gets, so its ids
     * cannot be probed; any other model answers 404 for a miss.
     *
     * @param class-string<AbstractModel> $modelClass from requireModelClass()
     */
    protected static function requireEditable(string $modelClass, int $id): object
    {
        $model  = $id > 0 ? $modelClass::find($id) : null;
        $scoped = is_a($modelClass, RowScoped::class, true) || $model instanceof RowScoped;

        if ($scoped && (!$model || !Access::canActOn($model, 'edit'))) {
            throw new AjaxException('You do not have permission to do that.', 403);
        }

        if (!$model) {
            throw new AjaxException(self::classBasename($modelClass) . ' not found.', 404);
        }

        return $model;
    }

    /**
     * Validate a fully-qualified model class name from POST input.
     * Guards against arbitrary class instantiation by checking format
     * and existence before returning the resolved class string.
     */
    protected static function resolveModelClass(string $input): string
    {
        $class = trim(str_replace('\\\\', '\\', $input));

        if ($class === '') {
            throw new AjaxException('Missing model class.');
        }

        if (!preg_match(
            '/^[a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*(?:\\\\[a-zA-Z_\x7f-\xff][a-zA-Z0-9_\x7f-\xff]*)*$/',
            $class
        )) {
            throw new AjaxException('Invalid model class.');
        }

        if (!class_exists($class)) {
            throw new AjaxException('Invalid model class.');
        }

        // Must actually be a model. class_exists() alone let any
        // autoloadable class through, so the differing failures
        // answered "does this class exist" for anything installed,
        // and a non-model only stopped later at ::find().
        if (!is_subclass_of($class, AbstractModel::class)) {
            throw new AjaxException('Invalid model class.');
        }

        // Only CalendarReconciler writes calendar rows; no
        // model-dispatched handler reaches one
        if (is_a($class, CalendarEntry::class, true)) {
            throw new AjaxException('Invalid model class.');
        }

        // A mailbox's row holds a password and is written by
        // Mail\Mailboxes alone, which empties it on a disconnect.
        // Who is on it and where a conversation stands are written
        // by Mail's own services too, each asking the mailbox first.
        foreach ([Mailbox::class, MailboxMember::class, MailThread::class] as $closed) {
            if (is_a($class, $closed, true)) {
                throw new AjaxException('Invalid model class.');
            }
        }

        // The name as the class declares it. PHP takes a class name
        // in any letter case and the tier maps are keyed by the exact
        // one, so a name left as posted could read a different tier
        // than its class has.
        $class = (new \ReflectionClass($class))->getName();

        // doDispatch() asks the grant of the app that registered the
        // handler. A core handler has no owner, so one that takes its
        // class from the request would otherwise reach any app's
        // records on the tier alone: asked here, of the class's own
        // app, it cannot be forgotten by the next such handler
        // (SECURITY.md, rule 30).
        if (!Apps::holds($class)) {
            throw new AjaxException('You do not have access to the app this record belongs to.', 403);
        }

        return $class;
    }

    /**
     * The model class posted under $key, sanitized at the read
     * and then put through resolveModelClass().
     */
    protected static function requireModelClass(string $key = 'model_class'): string
    {
        return static::resolveModelClass(static::optionalString($key));
    }

    /**
     * Access tier for the model class posted with this request.
     * Used by capability() overrides on model-dispatched
     * handlers. Fails closed to the admin tier when the class
     * is missing or invalid; the action's own
     * requireModelClass() then reports the real error.
     */
    protected static function capabilityFromPostedModel(string $key = 'model_class'): string
    {
        $class = trim(static::optionalString($key));

        if ($class === '' || !class_exists($class)) {
            return Access::CAP_ADMIN;
        }

        return Access::capabilityForModel((new \ReflectionClass($class))->getName());
    }

    /**
     * capabilityFromPostedModel() for a handler a Servicer may
     * write through: a service log resolves to the field tier,
     * every other model to its own. The action still checks
     * Access::canActOn() on the record it loads.
     */
    protected static function capabilityFromPostedFieldModel(string $key = 'model_class'): string
    {
        $class = trim(static::optionalString($key));

        if ($class === '' || !class_exists($class)) {
            return Access::CAP_ADMIN;
        }

        return Access::capabilityForFieldPath((new \ReflectionClass($class))->getName());
    }

    // Internal

    /**
     * The action's answer, with the sentence of each email its work
     * would have sent to a bounced address under held_emails
     * (MESSAGING.md, A bounced address). Such an email is held back
     * and logged as skipped wherever the send began, so a save that
     * welcomes a client or a payment that sends a receipt answers as
     * it always does, and ajax-core.js says the sentence beside it.
     * An answer that is a list is left as it is: a key would turn it
     * into an object under the script that reads it.
     */
    private static function withHeldEmails(mixed $payload): mixed
    {
        $held = NotificationService::takeHeld();

        if ($held === [] || !is_array($payload) || ($payload !== [] && $payload === array_values($payload))) {
            return $payload;
        }

        return $payload + ['held_emails' => $held];
    }

    private static function shortClassName(): string
    {
        return self::classBasename(static::class);
    }

    private static function classBasename(string $fqcn): string
    {
        $pos = strrpos($fqcn, '\\');
        return $pos === false ? $fqcn : substr($fqcn, $pos + 1);
    }

    /**
     * Admin display name for activity logs and
     * notification context. Cascades: CRM user
     * setting -> WP display_name -> 'Admin'.
     */
    protected static function resolveAdminName(): string
    {
        $name = UserSettings::displayName();
        return $name !== '' ? $name : 'Admin';
    }
}
