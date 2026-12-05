Sendex.utils.escapeHtmlAttr = function(value) {
    return String(value)
        .replace(/&/g, '&amp;')
        .replace(/"/g, '&quot;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;');
};

/**
 * Show processor success message in mgr status bar (#161).
 * @param {Object} r MODx Ajax / msg.confirm response
 */
Sendex.utils.showSuccessStatus = function(r) {
    let message = '';
    if (r && r.message) {
        message = r.message;
    } else if (r && r.a && r.a.result && r.a.result.message) {
        message = r.a.result.message;
    }
    if (!message) {
        return;
    }
    MODx.msg.status({
        title: _('success'),
        message: message
    });
};

Sendex.utils.renderActions = function(value, props, row) {
    var res = [];
    for (var i in row.data.actions) {
        if (!row.data.actions.hasOwnProperty(i)) {continue;}
        var a = row.data.actions[i];
        if (a['button']) {
            var btnCls = typeof(a['class']) == 'object' && a['class']['button']
                ? a['class']['button']
                : '';
            var iconCls = (MODx.modx23 ? 'icon icon-' : 'fa fa-') + a['icon'];
            var action = Sendex.utils.escapeHtmlAttr(a['type'] || '');
            res.push(
                '<li>\
                    <button class="btn btn-default '+ btnCls +'" type="button" data-action="'+action+'" title="'+_('sendex_action_'+a['type'])+'"><i class="'+iconCls+'"></i></button>\
                </li>'
            );
        }
    }

    return '<ul class="sendex-row-actions">' + res.join('') + '</ul>';
};

Sendex.utils.getMenu = function(actions, grid) {
    var menu = [];
    for (var i in actions) {
        if (!actions.hasOwnProperty(i)) {continue;}
        var a = actions[i];
        if (!a['menu']) {
            if (a == '-') {menu.push('-');}
            continue;
        }
        else if (menu.length > 0 && /^remove/i.test(a['type'])) {
            menu.push('-');
        }

        var cls = typeof(a['class']) == 'object' && a['class']['menu']
            ? a['class']['menu']
            : '';
        cls += ' ' + (MODx.modx23 ? 'icon icon-' : 'fa fa-') + a['icon'];
        menu.push({
            text: '<i class="' + cls + ' x-menu-item-icon"></i> ' + _('sendex_action_' + a['type'])
            ,handler: grid[a['type']]
        });
    }

    return menu;
};

Sendex.utils.getSearchField = function(grid, config) {
    config = config || {};
    var doSearch = function(field) {
        var store = grid.getStore();
        var value = field.getValue();
        store.baseParams.query = value || '';
        var pager = grid.getBottomToolbar();
        if (pager && pager.changePage) {
            pager.changePage(1);
        } else {
            store.reload();
        }
    };

    return Ext.apply({
        xtype: 'textfield'
        ,name: 'query'
        ,emptyText: _('sendex_search')
        ,width: 200
        ,enableKeyEvents: true
        ,listeners: {
            change: {
                fn: function(field) {
                    doSearch(field);
                }
                ,scope: grid
            }
            ,specialkey: {
                fn: function(field, e) {
                    if (e.getKey() === Ext.EventObject.ENTER) {
                        doSearch(field);
                    }
                }
                ,scope: grid
            }
        }
    }, config);
};

Sendex.utils.onAjax = function(el) {
    Ext.Ajax.el = el;
    Ext.Ajax.on('beforerequest', Sendex.utils.beforerequest);
    Ext.Ajax.on('requestcomplete', Sendex.utils.requestcomplete);
};

Sendex.utils.beforerequest = function() {Ext.Ajax.el.mask(_('loading'),'x-mask-loading');};
Sendex.utils.requestcomplete = function() {
    Ext.Ajax.el.unmask();
    Ext.Ajax.el = null;
    Ext.Ajax.un('beforerequest', Sendex.utils.beforerequest);
    Ext.Ajax.un('requestcomplete', Sendex.utils.requestcomplete);
};

/**
 * Selected row ids from checkbox selection, or menu.record for a single row action (#60 / #68).
 *
 * @param {Ext.grid.GridPanel} grid
 * @param {Object} [options]
 * @return {Array|null} null when nothing selected
 */
Sendex.utils.getSelectedIds = function(grid, options) {
    options = options || {};
    var idField = options.idField || 'id';
    var ids = [];
    var selected = grid.getSelectionModel().getSelections();
    var i;
    var record;

    for (i = 0; i < selected.length; i++) {
        record = selected[i];
        if (record && record.data && typeof record.data[idField] !== 'undefined' && record.data[idField] !== '') {
            ids.push(record.data[idField]);
        }
    }

    if (ids.length === 0 && grid.menu && grid.menu.record && typeof grid.menu.record[idField] !== 'undefined') {
        ids.push(grid.menu.record[idField]);
    }

    return ids.length > 0 ? ids : null;
};

/**
 * @param {Ext.grid.GridPanel} grid
 * @param {String} [emptyLex]
 * @return {Array|null}
 */
Sendex.utils.requireSelectedIds = function(grid, emptyLex) {
    var ids = Sendex.utils.getSelectedIds(grid);
    if (!ids) {
        MODx.msg.alert(_('warning'), _(emptyLex || 'sendex_selection_err_ns'));
        return null;
    }
    return ids;
};

Sendex.grid.SelectionMixin = {
    getSelectedIds: function() {
        return Sendex.utils.getSelectedIds(this);
    },

    requireSelectedIds: function(emptyLex) {
        return Sendex.utils.requireSelectedIds(this, emptyLex);
    },

    /**
     * Row-action buttons wrap an <i> icon; clicks often hit the icon, not BUTTON (#119).
     * Resolve the button via getTarget and the row via GridView.findRowIndex.
     * Action name lives in data-action (HTML button type is only submit/button/reset).
     */
    onClick: function(e) {
        var btn = e.getTarget('button');
        if (!btn) {
            return this.processEvent('click', e);
        }

        var type = btn.getAttribute('data-action') || btn.getAttribute('type');
        if (!type || type === 'button' || type === 'submit' || type === 'reset') {
            return this.processEvent('click', e);
        }

        var record = null;
        var view = this.getView();
        var rowIndex = view && view.findRowIndex ? view.findRowIndex(btn) : false;
        if (rowIndex !== false && rowIndex !== null && rowIndex >= 0) {
            record = this.getStore().getAt(rowIndex);
        }
        if (!record) {
            record = this.getSelectionModel().getSelected();
        }
        if (!record) {
            return this.processEvent('click', e);
        }

        if (!this.menu) {
            this.menu = {};
        }
        this.menu.record = record.data;

        if (type === 'menu') {
            var storeIndex = this.getStore().find('id', record.id);
            return this._showMenu(this, storeIndex, e);
        }
        if (typeof this[type] === 'function') {
            return this[type](this, e);
        }
        return this.processEvent('click', e);
    },

    confirmWithSelection: function(config) {
        config = config || {};
        var ids = this.requireSelectedIds(config.emptyLex);
        if (!ids) {
            return;
        }
        Sendex.utils.onAjax(this.getEl());
        config.params = Ext.apply({}, config.params || {});
        config.params.ids = ids.join(',');
        MODx.msg.confirm(Ext.apply({
            url: config.url || this.config.url || Sendex.config.connector_url
        }, config));
    },

    ajaxWithSelection: function(config) {
        config = config || {};
        var ids = this.requireSelectedIds(config.emptyLex);
        if (!ids) {
            return;
        }
        Sendex.utils.onAjax(this.getEl());
        config.params = Ext.apply({}, config.params || {});
        config.params.ids = ids.join(',');
        MODx.Ajax.request(Ext.apply({
            url: config.url || this.config.url || Sendex.config.connector_url
        }, config));
    }
};
