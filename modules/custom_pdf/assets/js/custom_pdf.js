var pickers = $('#items_table .colorpicker-input');

// Wait for the document to be fully loaded before executing the code
$(function () {
    // When a click event occurs on an element with the class "tinymce-merge-field"
    $(".tinymce-merge-field").on("click", function (e) {
        e.preventDefault();

        // Get the text content of the clicked element
        var mergeField = $(this).text().trim();

        // Get the ID of the editor from the data attribute
        var editorID = $(this).data('to');

        // Get the TinyMCE editor instance using tinymce.get()
        var editorInstance = tinymce.get(editorID);

        if (editorInstance) {
            // Append the merge field to the current content of the editor
            editorInstance.setContent(`${editorInstance.getContent()}\n${mergeField}`);
        } else {
            console.error(`Editor with ID "${editorID}" is not initialized.`);
        }
    });

    $.each(pickers, function () {
        $(this).colorpicker({
            format: "hex"
        });
        $(this).colorpicker().on('changeColor', function (e) {
            var color = e.color.toHex();
            var _class = 'custom_style_' + $(this).find('input').data('id');
            var val = $(this).find('input').val();
            if (val == '') {
                $('.' + _class).remove();
                return false;
            }
            var append_data = '';
            var additional = $(this).data('additional');
            additional = additional.split('+');
            if (additional.length > 0 && additional[0] != '') {
                $.each(additional, function (i, add) {
                    add = add.split('|');
                    append_data += add[0] + '{' + add[1] + ':' + color + ' !important;}';
                });
            }
            append_data += $(this).data('target') + '{' + $(this).data('css') + ':' + color +
                ' !important;}';
            console.log($(this).data('target'));
            if ($('head').find('.' + _class).length > 0) {
                $('head').find('.' + _class).html(append_data);
            } else {
                $("<style />", {
                    class: _class,
                    type: 'text/css',
                    html: append_data
                }).appendTo("head");
            }
        });
    });
});

