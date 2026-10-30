// assets/js/admin/contact-picker.js
// Copyright (c) 2026 The Solo Software Group

/**
 * TSSGContactPicker - dynamic contact dropdown for commercial clients
 * on records scoped to a client.
 *
 * Listens for tssg:field-saved with field=client_id and rebuilds the
 * contact <select> from the client's contact roster. Hides the picker
 * for residential clients and for commercial clients with no contacts
 * yet (nothing to choose). Auto-selects the client's primary contact
 * and persists via TSSGSave.
 *
 * Activates by presence of #tssg-contact-picker-wrap containing
 * select[data-field="contact_id"].
 *
 * Requires: jQuery, TSSGAjax, TSSGSave
 */

(function (window, $) {
    'use strict';

    var WRAP_SEL   = '#tssg-contact-picker-wrap';
    var SELECT_SEL = 'select[data-field="contact_id"]';

    jQuery(function () {
        var $wrap = $(WRAP_SEL);
        if (!$wrap.length) return;

        var $select = $wrap.find(SELECT_SEL);

        $(document).on('tssg:field-saved', function (e, data) {
            if (!data || data.field !== 'client_id') return;

            var clientId = parseInt(data.value, 10);

            if (!clientId) {
                hidePicker($wrap, $select);
                return;
            }

            TSSGAjax.post('tssg_client_contacts', { client_id: clientId }, {
              silentFail: true,
            }).done(function (d) {
                if (!d.is_commercial) {
                    hidePicker($wrap, $select);
                    return;
                }

                var contacts = d.contacts || [];
                if (!contacts.length) {
                    hidePicker($wrap, $select);
                    return;
                }

                rebuildOptions($select, contacts);
                if (d.primary_id) {
                    $select.val(d.primary_id);
                    persistContact($select, d.primary_id);
                }
                $wrap.show();
            });
        });
    });

    function hidePicker($wrap, $select) {
        $wrap.hide();
        $select.val('').trigger('change');
    }

    function rebuildOptions($select, contacts) {
        $select.empty().append('<option value="">Select Contact</option>');
        contacts.forEach(function (c) {
            $select.append($('<option></option>').val(c.id).text(c.name));
        });
    }

    function persistContact($select, contactId) {
        if (!window.TSSGSave) return;
        TSSGSave.performSave('tssg_autosave_field', {
            model_class: $('#model-class').val(),
            model_id:    $('#model-id').val(),
            field:       'contact_id',
            value:       contactId,
        }, $select);
    }

}(window, jQuery));
