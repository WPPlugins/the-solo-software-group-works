// assets/js/admin/proposal-sign.js
// Copyright (c) 2026 The Solo Software Group

/**
 * In-person signing inside the proposal preview modal.
 *
 * Adds a sign mode to the shared preview modal (managed by
 * doc-preview.js): the document iframe stays as the thing being signed
 * while a panel with a signature pad, an editable printed name, and the
 * date appears, and the bottom action bar swaps to Accept / Cancel.
 *
 * Two capture modes inside the panel:
 *   draw  -- the client signs on the pad (default).
 *   type  -- the client types their name as the signature, for touch
 *            devices or accessibility. The printed-name field doubles
 *            as the typed signature, matching the public typed path.
 *
 * Submitting posts to the in-person handler and reloads the edit page
 * so it reflects the accepted, locked state. doc-preview.js stays
 * generic; all in-person behavior lives here.
 *
 * Requires: jQuery, TSSGAjax, TSSGSignaturePad
 */

jQuery(function ($) {
    'use strict';

    var $modal = $('#tssg-preview-modal');
    if (!$modal.length) return;

    var signAction = $modal.data('sign-action');
    var modelId    = $modal.data('model-id');
    if (!signAction || !modelId) return;

    // Commercial signatories are unknown at draft time, so the panel
    // requires an explicit name typed into a plain field. Residential
    // signers are prefilled with the client name via edit-in-place. The
    // attached client can change without a reload, so applySigner keeps
    // this in sync.
    var isCommercial = String($modal.data('signer-commercial')) === '1';

    var $panel      = $('#tssg-sign-panel');
    var $getBtn     = $('#tssg-preview-get-signature');
    var $cancelBtn  = $('#tssg-sign-cancel');
    var $submitBtn  = $('#tssg-sign-submit');
    var $error      = $('#tssg-sign-error');

    var $padWrap    = $('#tssg-sign-pad-wrap');
    var $nameInput  = $('#tssg-sign-name');
    var $nameText   = $('#tssg-sign-printed-name');
    var $editName   = $('#tssg-sign-edit-name');
    var $modeToggle = $('#tssg-sign-mode-toggle');

    var $previewGroup = $modal.find('.tssg-preview-actionbar-group[data-sign-mode="preview"]');
    var $signGroup    = $modal.find('.tssg-preview-actionbar-group[data-sign-mode="sign"]');

    // Nothing to do when the Get Signature button is gated out (no
    // linked client or a terminal proposal).
    if (!$getBtn.length || !$panel.length) return;

    var padContainer = $padWrap.find('.tssg-signature-pad').get(0);
    var pad  = null;
    var mode = 'draw';

    function setError(msg) {
        $error.text(msg || '').toggle(!!msg);
    }

    function currentName() {
        return ($nameInput.val() || '').trim();
    }

    // Switch the panel between residential (known name, edit-in-place) and
    // commercial (unknown signatory, blank required field) for the attached
    // client. setMode applies the resulting layout when sign mode opens.
    function applySigner(commercial, signerName) {
        isCommercial = !!commercial;
        $nameInput
            .val(isCommercial ? '' : (signerName || ''))
            .attr('placeholder', isCommercial ? 'Authorized Signatory' : 'Full name');
    }

    // -- Printed name edit-in-place (draw mode)

    function showNameInput() {
        $nameText.hide();
        $editName.hide();
        $nameInput.prop('hidden', false).trigger('focus');
    }

    function commitName() {
        $nameText.text(currentName());
        $nameInput.prop('hidden', true);
        $nameText.show();
        $editName.show();
    }

    // -- Draw / type mode

    function setMode(next) {
        mode = next;
        setError('');

        // The field's name says what it holds now, in the words the
        // field panel's sign form uses (field-actions.js).
        $nameInput.attr('aria-label', mode === 'type' ? 'Type the name to sign' : 'Printed name');

        if (mode === 'type') {
            // The name input is the typed signature now.
            $padWrap.hide();
            $nameText.hide();
            $editName.hide();
            $nameInput.prop('hidden', false).trigger('focus');
            $modeToggle.text('Draw signature instead');
        } else {
            $padWrap.show();
            if (isCommercial) {
                $nameText.hide();
                $editName.hide();
                $nameInput.prop('hidden', false);
            } else {
                $nameInput.prop('hidden', true);
                $nameText.text(currentName()).show();
                $editName.show();
            }
            $modeToggle.text('Type signature instead');
            if (pad) {
                pad.resize();
            }
        }
    }

    // -- Sign mode enter / leave

    function enterSignMode() {
        setError('');
        $panel.show();
        $previewGroup.hide();
        $signGroup.show();

        // Init lazily: the pad lives in a hidden panel until now, so the
        // canvas has no size to measure until it is visible.
        if (!pad && padContainer) {
            pad = TSSGSignaturePad.init(padContainer);
        }
        if (pad) {
            pad.clear();
        }
        setMode('draw');
    }

    function exitSignMode() {
        $panel.hide();
        $signGroup.hide();
        $previewGroup.show();
        setError('');
    }

    // -- Submit

    function submit() {
        var name = currentName();

        var signature;
        if (mode === 'type') {
            if (!name) {
                setError('Type a name to sign.');
                $nameInput.prop('hidden', false).trigger('focus');
                return;
            }
            signature = name;
        } else {
            if (!pad || pad.isEmpty()) {
                setError('Please capture a signature.');
                return;
            }
            // Both signer types must record a name: residential is
            // prefilled, commercial must be entered explicitly.
            if (!name) {
                setError('Enter the signer name.');
                $nameInput.prop('hidden', false).trigger('focus');
                return;
            }
            signature = pad.toDataURL();
        }

        setError('');

        TSSGAjax.withBusy($submitBtn, 'Recording...', function () {
            return TSSGAjax.post(signAction, {
                proposal_id:  modelId,
                mode:         mode,
                signature:    signature,
                printed_name: mode === 'type' ? '' : name,
            }, { silentFail: true })
                .done(function () {
                    // Reload so the edit page renders the accepted,
                    // locked state. A full reload is intentional here.
                    window.location.reload();
                })
                .fail(function (res, textStatus) {
                    setError(
                        textStatus === 'timeout' || textStatus === 'error' || !res
                            ? 'Could not reach the server. Please try again.'
                            : TSSGAjax.message(res, 'Could not record the signature.')
                    );
                });
        });
    }

    $getBtn.on('click', enterSignMode);
    $cancelBtn.on('click', exitSignMode);
    $submitBtn.on('click', submit);

    if ($editName.length) {
        $editName.on('click', showNameInput);
        $nameInput.on('blur', function () {
            if (mode === 'draw') {
                commitName();
            }
        });
        $nameInput.on('keydown', function (e) {
            if (e.key === 'Enter' && mode === 'draw') {
                e.preventDefault();
                commitName();
            }
        });
    }
    $modeToggle.on('click', function () {
        setMode(mode === 'draw' ? 'type' : 'draw');
    });

    // Reset to preview mode whenever the modal is dismissed so it does
    // not reopen mid-signing.
    $('#tssg-preview-close').on('click', exitSignMode);
    $modal.on('click', '.tssg-preview-modal-overlay', exitSignMode);

    // Reveal the Get Signature button as soon as a client is attached,
    // without a reload. Eligibility independent of the client was already
    // rendered, so only the client presence toggles here.
    $(document).on('tssg:field-saved', function (e, data) {
        if (!data || data.field !== 'client_id') {
            return;
        }
        var hasClient = !!parseInt(data.value, 10);
        $getBtn.prop('hidden', !hasClient);

        if (!hasClient) {
            return;
        }
        // Resolve the signatory for the newly attached client so the panel
        // prefills (residential) or requires a name (commercial) without a
        // reload.
        TSSGAjax.post('tssg_client_contacts', { client_id: data.value }, { silentFail: true })
          .done(function (d) {
                if (d) {
                    applySigner(d.is_commercial, d.signer_name);
                }
            });
    });
});
