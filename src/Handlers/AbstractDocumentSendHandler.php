<?php
// src/Handlers/AbstractDocumentSendHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception
// messages here are caught by the AJAX dispatch envelope and returned as JSON,
// or logged; none is written into HTML.

/**
 * Shared preview/send pattern for document handlers.
 * Subclass provides the model loader, service calls for
 * recompute/render/send, and the WP action + nonce.
 *
 * Flow for both actions:
 *   load -> recompute totals -> reload (fresh state)
 *   preview: render document HTML
 *   send: dispatch via service, return status
 */
abstract class AbstractDocumentSendHandler extends AbstractAjaxHandler
{
    /** Load the document model from POST params. */
    abstract protected static function loadDocument(): object;

    /** Recompute totals on the document via its service. */
    abstract protected static function recomputeTotals(object $doc): void;

    /** Render the document to HTML for preview. */
    abstract protected static function renderDocument(object $doc): string;

    /** Send the document via its service. Returns ['success' => bool, 'message' => string, ...]. */
    abstract protected static function sendDocument(object $doc): array;

    public static function route(): array
    {
        return match (self::optionalKey('action_type')) {
            'preview' => static::preview(),
            'send'    => static::send(),
            default   => throw new AjaxException('Invalid action type.'),
        };
    }

    private static function preview(): array
    {
        $doc = static::loadDocument();
        static::recomputeTotals($doc);
        $doc = static::loadDocument();

        return ['html' => static::renderDocument($doc)];
    }

    /**
     * Pre-send interrupt. A non-null return is sent back to the
     * client instead of dispatching, so a subclass can demand a
     * confirmation and let the client re-post with its answer.
     */
    protected static function beforeSend(object $doc): ?array
    {
        return null;
    }

    private static function send(): array
    {
        $doc = static::loadDocument();
        static::recomputeTotals($doc);
        $doc = static::loadDocument();

        $interrupt = static::beforeSend($doc);
        if ($interrupt !== null) {
            return $interrupt;
        }

        $result = static::sendDocument($doc);

        if (!$result['success']) {
            throw new AjaxException($result['message']);
        }

        return [
            'message' => $result['message'],
            'url'     => $result['url'] ?? '',
            'status'  => $doc->status,
            'sent_at' => $doc->sent_at,
        ];
    }
}
