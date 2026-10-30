<?php
// src/Utils/PhotoHtmlBuilder.php
// Copyright © 2026 The Solo Software Group

namespace TSSG\Works\Utils;

defined('ABSPATH') || exit;

use TSSG\Works\Model\AbstractModel;
use TSSG\Works\Model\File;
use TSSG\Works\Settings\Settings;
use TSSG\Works\Settings\UserSettings;
use TSSG\Works\Settings\UserSettingKeys;

/**
 * Builds inline photo HTML for notification emails.
 *
 * Every image-bearing merge tag resolves through here rather than
 * to a bare URL, so a tag dropped into a notifier body renders as
 * a picture instead of printing a link as text. Covers attached
 * files ({service_log_photos}, {task_photos}), user avatars
 * ({servicer_photo}, {sender_photo}), and the company logo.
 *
 * Every method returns an empty string when there is nothing to
 * show, so the surrounding copy closes up cleanly.
 */
final class PhotoHtmlBuilder
{
    /**
     * Build inline <img> HTML from a model's attached files.
     *
     * @param string $modelClass Fully qualified model class
     * @param int    $modelId    Model record ID
     */
    public static function build(
        string $modelClass,
        int    $modelId
    ): RawHtml {
        // Upload order, so the photos read as the work went: before,
        // then after.
        $files = File::forModelInUploadOrder($modelClass, $modelId);

        if (empty($files)) {
            return RawHtml::none();
        }

        $html = '';

        foreach ($files as $file) {
            if (!$file->isImage()) {
                continue;
            }

            $url = esc_url($file->url());
            $alt = esc_attr($file->file_name ?? 'Photo');

            if ($url) {
                $html .= '<img src="' . $url . '"'
                    . ' alt="' . $alt . '"'
                    . ' style="max-width:100%;height:auto;margin:8px 0;"'
                    . '>' . "\n";
            }
        }

        return RawHtml::from($html);
    }

    /**
     * Build a centered avatar block from a CRM user's stored photo
     * URL. Reads the override only (no Gravatar fallback), so a user
     * with no photo set produces no markup and the message simply
     * omits the photo -- an identicon standing in for a person is
     * worse than showing none. Used by {servicer_photo} and
     * {sender_photo}.
     *
     * Carries the user's name as alt text for the same reason the
     * logo carries the company name: that is what the recipient sees
     * wherever images are blocked.
     */
    public static function fromUserPhoto(int $userId): RawHtml
    {
        $safe = self::userPhotoUrl($userId);
        if ($safe === '') {
            return RawHtml::none();
        }

        // Most clients block remote images until the recipient allows
        // them, and an empty alt leaves nothing at all in the gap --
        // indistinguishable from a broken send. The name is what the
        // photo was there to convey, so it stands in. Override only,
        // then the company, since the alt is client-facing text.
        $alt = esc_attr(
            UserSettings::displayNameOverride($userId)
                ?: Settings::companyName()
        );

        return RawHtml::from(
            '<div style="text-align:center;margin:16px 0;">'
            . '<img src="' . $safe . '" alt="' . $alt . '"'
            . ' width="96" height="96"'
            . ' style="width:96px;height:96px;border-radius:50%;'
            . 'object-fit:cover;display:inline-block;">'
            . '</div>'
        );
    }

    /**
     * A CRM user's stored photo URL, escaped, or '' when none is
     * set. The one place the setting is read, so the email block
     * and the MMS media (MergeTags::mmsMediaUrl) point at the same
     * image. A stored URL outside this site's public uploads reads
     * as no photo, so a value saved before the save handler checked
     * it never reaches a client.
     */
    public static function userPhotoUrl(int $userId): string
    {
        $url = UserSettings::string(UserSettingKeys::USER_PHOTO_URL, '', $userId);
        if ($url === '' || !UploadProtection::isPublicUploadsUrl($url)) {
            return '';
        }

        return (string) esc_url($url);
    }

    /**
     * Build a centered logo block from a stored URL.
     *
     * Sized by max-width rather than fixed dimensions because a
     * logo's aspect ratio is whatever the customer uploaded. The
     * alt text carries the company name, which is what recipients
     * see in the many clients that block images by default.
     */
    public static function fromLogoUrl(
        string $url,
        string $alt = ''
    ): RawHtml {
        $safe = esc_url(trim($url));
        if ($safe === '') {
            return RawHtml::none();
        }

        return RawHtml::from(
            '<div style="text-align:center;margin:0 0 20px;">'
            . '<img src="' . $safe . '" alt="' . esc_attr($alt) . '"'
            . ' style="max-width:180px;height:auto;'
            . 'display:inline-block;">'
            . '</div>'
        );
    }
}
