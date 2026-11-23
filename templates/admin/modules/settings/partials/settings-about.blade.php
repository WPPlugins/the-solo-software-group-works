<?php defined('ABSPATH') || exit; ?>
{{-- templates/admin/modules/settings/partials/settings-about.blade.php --}}
{{-- Copyright (c) 2026 The Solo Software Group --}}

{{--
    About panel body on Settings > System. Wrapped by the
    tssg-about x-tssg.section in settings-system.blade.php.

    Two rows. Version carries the number, the status pill, the
    update controls, and the checked line. Made by carries the
    vendor link on its own, so it reads as a fact about the
    software rather than a footnote under the buttons.

    Variables via SettingsController (UpdateStatus::current()):
      $about['installed']    running version
      $about['available']    newest version core knows of ('' when none)
      $about['hasUpdate']    (bool)
      $about['canUpdate']    (bool) current user may run plugin updates
      $about['updateUrl']    core's upgrade-plugin URL ('' without the cap)
      $about['detailsUrl']   core's version-details page ('' until an update exists)
      $about['checkedAt']    "3 hours ago" ('' before the first check)
      $about['statusState']  shared pill state (idle/ok/warning)
      $about['statusLabel']  short status
      $aboutUrl              the product's About page on the vendor site

    about-actions.js drives Check for updates through UpdateHandler
    and repaints the ids below in place. The Update button is a
    plain link to core's upgrade screen, never an AJAX action.
    Elements toggle with style="display:none" so jQuery show/hide
    works.
--}}

<table class="form-table" role="presentation">
    <tbody>
        <tr>
            <th scope="row">Version</th>
            <td class="setting-field">
                <div id="tssg-about-panel" class="tssg-about-panel">

                    <p class="tssg-about-version">
                        <strong id="tssg-about-installed">{{ $about['installed'] }}</strong>
                        <span id="tssg-about-status-pill"
                              class="tssg-status-pill"
                              data-state="{{ $about['statusState'] }}">
                            <span class="tssg-status-pill-dot"></span>
                            <strong id="tssg-about-status-label">{{ $about['statusLabel'] }}</strong>
                        </span>
                    </p>

                    @if($about['canUpdate'])
                        <div class="tssg-btn-row">
                            <a id="tssg-about-update"
                               class="tssg-btn tssg-btn-primary"
                               href="{!! esc_url($about['updateUrl']) !!}"
                               @if(!$about['hasUpdate']) style="display:none" @endif>
                                Update to <span id="tssg-about-available">{{ $about['available'] }}</span>
                            </a>
                            <button type="button"
                                    id="tssg-about-check"
                                    class="tssg-btn tssg-btn-secondary">
                                Check for updates
                            </button>
                        </div>

                        <p class="tssg-btn-row-hint">
                            <a id="tssg-about-details"
                               class="tssg-link"
                               href="{!! esc_url($about['detailsUrl']) !!}"
                               target="_blank"
                               rel="noopener"
                               @if($about['detailsUrl'] === '') style="display:none" @endif>
                                What's new
                            </a>
                            <span id="tssg-about-action-status"
                                  class="tssg-action-flash"></span>
                        </p>

                        <p class="tssg-btn-row-hint"
                           id="tssg-about-checked"
                           @if($about['checkedAt'] === '') style="display:none" @endif>
                            Last checked <span id="tssg-about-checked-at">{{ $about['checkedAt'] }}</span>.
                        </p>
                    @endif

                </div>
            </td>
        </tr>

        <tr>
            <th scope="row">Made by</th>
            <td class="setting-field">
                <p class="tssg-about-vendor">
                    <a class="tssg-link"
                       href="{!! esc_url($aboutUrl) !!}"
                       target="_blank"
                       rel="noopener">The Solo Software Group</a>
                </p>
                <p class="description">
                    What the software does, where your data lives, and
                    how updates work, in plain language.
                </p>
            </td>
        </tr>
    </tbody>
</table>
