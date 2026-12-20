<?php
// src/Handlers/CorrespondenceHandler.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Handlers;

defined('ABSPATH') || exit;

use TSSG\Works\Components\Correspondence;
use TSSG\Works\Mail\Correspondence as Timeline;

/**
 * Redraws the Conversation panel (x-tssg.correspondence) once an
 * email leaves from the page it is on, as an app panel redraws itself
 * (REFRESH.md, App panel pattern): the answer is the whole panel, or
 * '' where the person may not see it, which takes the panel away.
 *
 * The timeline is the record's, so it is read by whoever may open the
 * record: the posted class's tier (capabilityFromPostedModel()), its
 * app's grant (requireModelClass()), and the row's own answer
 * (Timeline::mayOpen()). A record that is not there, or not theirs to
 * open, is refused in the same words, so an id cannot be probed.
 */
final class CorrespondenceHandler extends AbstractAjaxHandler
{
    protected static function nonceAction(): string
    {
        return 'tssg_correspondence';
    }

    protected static function capability(): string
    {
        return self::capabilityFromPostedModel();
    }

    protected static function actions(): array
    {
        return ['tssg_correspondence' => 'panel'];
    }

    public static function panel(): array
    {
        $modelClass = self::requireModelClass();
        $record     = $modelClass::find(self::requireInt('model_id'));

        if (!$record || !Timeline::mayOpen($record, get_current_user_id())) {
            throw new AjaxException('You do not have permission to do that.', 403);
        }

        $panel = new Correspondence($record, self::optionalInt('limit', Timeline::SHOWN), 'Conversation', self::optionalBool('send', true));

        return ['html' => $panel->shouldRender() ? tssg_works_render_view($panel->render(), $panel->data()) : ''];
    }
}
