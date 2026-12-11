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

/**
 * Report totals of a batched send (#179).
 * @param {Object} totals sent, skipped, failed, stopped
 */
Sendex.utils.showBatchResult = function(totals) {
    totals = totals || {};
    const stopped = !!totals.stopped;
    MODx.msg.status({
        title: stopped ? _('warning') : _('success'),
        message: _(
            stopped ? 'sendex_send_stopped' : 'sendex_send_complete',
            {sent: totals.sent || 0, skipped: totals.skipped || 0, failed: totals.failed || 0}
        )
    });
};

/**
 * Run a batched processor until it reports remaining = 0 (#179).
 *
 * The processor returns {sent, skipped, failed, remaining} in `object`.
 * `remaining` is a boolean "more work" flag (#249), not a row count, so the
 * progress bar is indeterminate and only the processed total is shown (#262).
 * Cancel stops the loop after the current batch.
 *
 * @param {Object} config params, title, text, onComplete, url
 */
Sendex.utils.runBatches = function(config) {
    config = config || {};
    const params = Ext.apply({}, config.params || {});
    const totals = {sent: 0, skipped: 0, failed: 0, remaining: 0};
    let stopped = false;
    let pulse = 0;
    let pulseTimer = null;

    const processed = function() {
        return totals.sent + totals.skipped + totals.failed;
    };

    const renderProgress = function() {
        Ext.Msg.updateProgress(
            pulse,
            _('sendex_send_progress_processed', {done: processed()})
        );
    };

    const startPulse = function() {
        if (pulseTimer !== null) {
            return;
        }
        pulseTimer = setInterval(function() {
            pulse = (pulse + 0.1) % 1;
            renderProgress();
        }, 500);
    };

    const stopPulse = function() {
        if (pulseTimer !== null) {
            clearInterval(pulseTimer);
            pulseTimer = null;
        }
    };

    Ext.Msg.show({
        title: config.title || '',
        msg: config.text || '',
        progress: true,
        progressText: '',
        buttons: Ext.Msg.CANCEL,
        modal: true,
        fn: function(btn) {
            if (btn === 'cancel') {
                stopped = true;
            }
        }
    });

    const finish = function() {
        stopPulse();
        Ext.Msg.hide();
        if (typeof config.onComplete === 'function') {
            totals.stopped = stopped;
            config.onComplete(totals);
        }
    };

    const mergeBatch = function(batch) {
        batch = batch || {};
        totals.sent += Number(batch.sent || 0);
        totals.skipped += Number(batch.skipped || 0);
        totals.failed += Number(batch.failed || 0);
        totals.remaining = Number(batch.remaining || 0);
    };

    const run = function() {
        if (stopped) {
            finish();
            return;
        }
        MODx.Ajax.request({
            url: config.url || Sendex.config.connector_url,
            params: params,
            listeners: {
                success: {fn: function(r) {
                    mergeBatch((r && r.object) ? r.object : {});

                    renderProgress();
                    startPulse();

                    // Queue only on the first call; later calls just deliver (#179).
                    params.skip_queue = 1;
                    if (totals.remaining > 0 && !stopped) {
                        run();
                    } else {
                        finish();
                    }
                }, scope: this},
                failure: {fn: function(r) {
                    // The failed batch may already have sent rows (and its
                    // object carries them): merge before finishing so the
                    // totals, grid refresh and onComplete still happen (#268).
                    // No extra error toast here: MODx.msg.status would
                    // overwrite the totals toast from onComplete, and core
                    // already alerts the failure message after the listener.
                    mergeBatch((r && r.object) ? r.object : {});
                    stopped = true;
                    finish();
                }, scope: this}
            }
        });
    };

    run();
};

/**
 * Confirm, then run a batched processor (#179).
 *
 * @param {Object} config title, text, params, onComplete, url
 */
Sendex.utils.confirmBatches = function(config) {
    config = config || {};
    Ext.Msg.confirm(config.title || '', config.text || '', function(btn) {
        if (btn === 'yes') {
            Sendex.utils.runBatches(config);
        }
    });
};

Sendex.utils.renderActions = function(value, props, row) {
    var res = [];
    for (var i in row.data.actions) {
        if (!Object.prototype.hasOwnProperty.call(row.data.actions, i)) {continue;}
        var a = row.data.actions[i];
        if (a['button']) {
            var btnCls = typeof(a['class']) == 'object' && a['class']['button']
                ? a['class']['button']
                : '';
            var iconCls = 'icon icon-' + a['icon'];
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
        if (!Object.prototype.hasOwnProperty.call(actions, i)) {continue;}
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
        cls += ' icon icon-' + a['icon'];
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

/** @type {Function|null} active onAjax detach (#162) */
Sendex.utils._ajaxDetach = null;

/**
 * Arm one-shot loading mask for the next Ext.Ajax request (#162).
 * Detaches on requestcomplete and requestexception; re-entry clears prior handlers.
 *
 * @param {Ext.Element} el
 * @return {Function} detach
 */
Sendex.utils.onAjax = function(el) {
    if (typeof Sendex.utils._ajaxDetach === 'function') {
        Sendex.utils._ajaxDetach();
    }

    const maskEl = el;
    const before = function() {
        if (maskEl && maskEl.mask) {
            maskEl.mask(_('loading'), 'x-mask-loading');
        }
    };
    const detach = function() {
        if (maskEl && maskEl.unmask) {
            maskEl.unmask();
        }
        Ext.Ajax.un('beforerequest', before);
        Ext.Ajax.un('requestcomplete', detach);
        Ext.Ajax.un('requestexception', detach);
        if (Ext.Ajax.el === maskEl) {
            Ext.Ajax.el = null;
        }
        if (Sendex.utils._ajaxDetach === detach) {
            Sendex.utils._ajaxDetach = null;
        }
    };

    Ext.Ajax.el = maskEl;
    Ext.Ajax.on('beforerequest', before);
    Ext.Ajax.on('requestcomplete', detach);
    Ext.Ajax.on('requestexception', detach);
    Sendex.utils._ajaxDetach = detach;

    return detach;
};

/**
 * Confirm, then arm onAjax only after Yes so Cancel leaves no global listeners (#162).
 *
 * @param {Ext.Element} el
 * @param {Object} config title, text, url, params, listeners (MODx.Ajax.request shape)
 */
Sendex.utils.confirmAjax = function(el, config) {
    config = config || {};
    const title = config.title || '';
    const text = config.text || '';
    const requestConfig = Ext.apply({}, config);
    delete requestConfig.title;
    delete requestConfig.text;
    delete requestConfig.emptyLex;

    Ext.Msg.confirm(title, text, function(btn) {
        if (btn !== 'yes') {
            return;
        }
        Sendex.utils.onAjax(el);
        try {
            MODx.Ajax.request(Ext.apply({
                url: requestConfig.url || Sendex.config.connector_url
            }, requestConfig));
        } catch (err) {
            if (typeof Sendex.utils._ajaxDetach === 'function') {
                Sendex.utils._ajaxDetach();
            }
            throw err;
        }
    });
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
        const ids = this.requireSelectedIds(config.emptyLex);
        if (!ids) {
            return;
        }
        const params = Ext.apply({}, config.params || {});
        params.ids = ids.join(',');
        Sendex.utils.confirmAjax(this.getEl(), Ext.apply({}, config, {
            url: config.url || this.config.url || Sendex.config.connector_url,
            params: params
        }));
    },

    ajaxWithSelection: function(config) {
        config = config || {};
        const ids = this.requireSelectedIds(config.emptyLex);
        if (!ids) {
            return;
        }
        const params = Ext.apply({}, config.params || {});
        params.ids = ids.join(',');
        const requestConfig = Ext.apply({}, config, {
            url: config.url || this.config.url || Sendex.config.connector_url,
            params: params
        });
        delete requestConfig.emptyLex;
        Sendex.utils.onAjax(this.getEl());
        try {
            MODx.Ajax.request(requestConfig);
        } catch (err) {
            if (typeof Sendex.utils._ajaxDetach === 'function') {
                Sendex.utils._ajaxDetach();
            }
            throw err;
        }
    }
};
