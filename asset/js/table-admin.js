/**
 * Manage the tree of the codes of a table.
 *
 * Adapted from the structure page of the module Thesaurus.
 */

$(document).ready(function() {

    const tree = $('#jstree');
    if (!tree.length || !tree.jstree) return;

    const isEdit = $('body').hasClass('edit');
    const form = $('#table-tree-form');

    var initialTreeData;

    const treeJson = function () {
        return JSON.stringify(tree.jstree(true).get_json(null, {
            no_state: true,
            no_a_attr: true,
            no_li_attr: true,
        }));
    };

    // Disable the button "save" until the tree is fully loaded, else an empty
    // tree could override the stored one.
    const buttonSave = form.find('#page-actions button[type=submit]');
    buttonSave.prop('disabled', true);

    tree
        .jstree({
            'core': {
                'check_callback': true,
                'force_text': true,
                data: {
                    url: tree.data('jstree-url'),
                },
            },
            plugins: isEdit ? ['dnd', 'removenode'] : [],
        })
        .on('loaded.jstree', function() {
            tree.jstree(true).open_all();
            initialTreeData = treeJson();
            buttonSave.prop('disabled', false);
        })
        .on('move_node.jstree', function(e, data) {
            // Open the parent node after a move inside it.
            tree.jstree(true).open_all(tree.jstree(true).get_node(data.parent));
        });

    form
        .on('o:before-form-unload', function () {
            if (initialTreeData !== treeJson()) {
                Omeka.markDirty(this);
            }
        })
        .on('submit', function() {
            // Only the id, the parent and the data are used by the server.
            const currentTree = tree.jstree(true).get_json(null, {
                no_text: true,
                no_icon: true,
                no_state: true,
                no_li_attr: true,
                no_a_attr: true,
                flat: true,
            });
            $('<input>', {
                type: 'hidden',
                name: 'jstree',
                val: JSON.stringify(currentTree),
            }).appendTo(form);
        });

    $('#tree-toggle-all').on('click', function () {
        const button = $(this);
        if (button.attr('data-state') === 'open') {
            tree.jstree(true).close_all();
            button.attr('data-state', 'closed').text(button.attr('data-label-open'));
        } else {
            tree.jstree(true).open_all();
            button.attr('data-state', 'open').text(button.attr('data-label-close'));
        }
    });

});
