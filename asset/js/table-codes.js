/**
 * Edit the codes of a table as rows or as a textarea, like the translations.
 *
 * The textarea remains the submitted field: the rows are written into it when
 * the form is submitted or when the batch mode is opened.
 */
$(function () {

    const fieldset = $('#table-codes');
    const textarea = $('#o-codes');
    if (!fieldset.length || !textarea.length) {
        return;
    }

    const form = textarea.closest('form');
    const field = $('#o-codes_field');
    const tools = fieldset.find('.table-codes-tools');
    const rows = fieldset.find('.table-codes-rows');
    const tbody = rows.find('tbody');
    const template = document.getElementById('table-codes-row');
    const toggle = fieldset.find('.table-codes-batch-toggle');

    const isTree = function () {
        return $('input[name="o:is_tree"]:checked').val() === '1';
    };

    // Same format than the element DataTextarea: the last field keeps the
    // separator "=" when it is part of the value.
    const parse = function (text) {
        const count = isTree() ? 3 : 2;
        return text.split(/\r\n|\r|\n/)
            .map((line) => line.trim())
            .filter((line) => line !== '')
            .map(function (line) {
                const parts = line.split('=');
                const values = parts.slice(0, count - 1);
                values.push(parts.slice(count - 1).join('='));
                return values.map((value) => (value || '').trim());
            });
    };

    const serialize = function () {
        const tree = isTree();
        const lines = [];
        tbody.find('tr').each(function () {
            const row = $(this);
            const code = row.find('.table-codes-code').val().trim();
            const label = row.find('.table-codes-label').val().trim();
            const parent = row.find('.table-codes-parent-code').val().trim();
            if (code === '' && label === '') {
                return;
            }
            lines.push(code + ' = ' + label + (tree && parent !== '' ? ' = ' + parent : ''));
        });
        return lines.join('\n');
    };

    const addRow = function (values) {
        const row = $(template.content.firstElementChild.cloneNode(true));
        row.find('.table-codes-code').val(values[0] || '');
        row.find('.table-codes-label').val(values[1] || '');
        row.find('.table-codes-parent-code').val(values[2] || '');
        row.find('.table-codes-parent').prop('hidden', !isTree());
        tbody.append(row);
        return row;
    };

    const fillRows = function () {
        tbody.empty();
        parse(textarea.val()).forEach(addRow);
    };

    const showParent = function () {
        fieldset.find('.table-codes-parent').prop('hidden', !isTree());
        textarea.attr('placeholder', isTree() ? textarea.data('placeholder-tree') : textarea.data('placeholder-flat'));
    };

    const setBatch = function (isBatch) {
        if (isBatch) {
            textarea.val(serialize());
        } else {
            fillRows();
        }
        field.prop('hidden', !isBatch);
        rows.prop('hidden', isBatch);
        fieldset.find('.table-codes-add').prop('hidden', isBatch);
        toggle.attr('aria-pressed', isBatch ? 'true' : 'false');
    };

    tools.prop('hidden', false);
    field.addClass('table-codes-batch');
    showParent();
    setBatch(false);

    toggle.on('click', function () {
        setBatch(toggle.attr('aria-pressed') !== 'true');
    });

    fieldset.on('click', '.table-codes-add', function () {
        addRow([]).find('.table-codes-code').trigger('focus');
    });

    fieldset.on('click', '.table-codes-remove', function () {
        $(this).closest('tr').remove();
    });

    // The parent column follows the setting of the tab "Settings".
    $('input[name="o:is_tree"]').on('change', showParent);

    form.on('submit', function () {
        if (toggle.attr('aria-pressed') !== 'true') {
            textarea.val(serialize());
        }
    });
});
