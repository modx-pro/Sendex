Sendex.grid.Queues = function(config) {
    config = config || {};
    this.sm = new Ext.grid.CheckboxSelectionModel();

    Ext.applyIf(config,{
        id: 'sendex-grid-queues'
        ,url: Sendex.config.connector_url
        ,baseParams: {
            action: 'mgr/queue/getlist'
        }
        ,fields: ['id','newsletter_id','subscriber_id','timestamp','email_to','email_subject'
            ,'email_body','email_from','email_from_name','email_reply','newsletter','actions']
        ,autoHeight: true
        ,paging: true
        ,remoteSort: true
        ,sm: this.sm
        ,columns: [
            {header: _('sendex_queue_id'), sortable: true, dataIndex: 'id',width: 50}
            ,{header: _('sendex_newsletter'), sortable: true, dataIndex: 'newsletter',width: 100,renderer: Ext.util.Format.htmlEncode}
            ,{header: _('sendex_queue_email_to'), sortable: true, dataIndex: 'email_to',width: 75,renderer: Ext.util.Format.htmlEncode}
            ,{header: _('sendex_queue_email_subject'), sortable: true, dataIndex: 'email_subject',width: 100,renderer: Ext.util.Format.htmlEncode}
            ,{header: _('sendex_queue_email_from_name'), sortable: true, dataIndex: 'email_from_name',width: 100,renderer: Ext.util.Format.htmlEncode}
            ,{header: _('sendex_queue_email_reply'), sortable: true, dataIndex: 'email_reply',width: 100, hidden: true,renderer: Ext.util.Format.htmlEncode}
            ,{header: _('sendex_queue_email_from'), sortable: true, dataIndex: 'email_from',width: 100, hidden: true,renderer: Ext.util.Format.htmlEncode}
            ,{header: _('sendex_queue_timestamp'), sortable: true, dataIndex: 'timestamp',width: 100}
            ,{header: '', dataIndex: 'actions',width: 75,renderer: Sendex.utils.renderActions, id: 'actions'}
        ],
        tbar: [
            {
                xtype: 'sendex-combo-newsletter',
                width: 300,
                hidden: !(Sendex.config && Sendex.config.canManage),
                listeners: {
                    select: {fn: this.confirmCreateQueues, scope: this}
                }
            },
            '->',
            Sendex.utils.getSearchField(this),
            {
                xtype: 'button',
                text: '<i class="icon icon-trash-o"></i> ' + _('sendex_btn_remove_all'),
                hidden: !(Sendex.config && Sendex.config.canManage),
                handler: this.removeAll,
                scope: this
            },
            {
                xtype: 'button',
                text: '<i class="icon icon-send"></i> ' + _('sendex_btn_send_all'),
                hidden: !(Sendex.config && Sendex.config.canSend),
                handler: this.sendAll,
                scope: this
            }
        ]
    });

    Sendex.grid.Queues.superclass.constructor.call(this, config);
};
Ext.extend(Sendex.grid.Queues,MODx.grid.Grid, Ext.apply({
    windows: {}

    ,getMenu: function(grid, rowIndex) {
        var row = grid.getStore().getAt(rowIndex);
        var menu = Sendex.utils.getMenu(row.data.actions, this);
        this.addContextMenuItem(menu);
    }

    ,confirmCreateQueues: function(combo, newsletter, e) {
        const name = Ext.util.Format.htmlEncode((newsletter && newsletter.data && newsletter.data.name) || '');
        const text = _('sendex_queues_add_confirm_text').split('[[+newsletter]]').join(name);
        Sendex.utils.confirmAjax(this.getEl(), {
            title: _('sendex_queues_add_confirm_title'),
            text: text,
            url: Sendex.config.connector_url,
            params: {
                action: 'mgr/queue/add',
                newsletter_id: newsletter.id
            },
            listeners: {
                success: {fn:function(r) {
                    Sendex.utils.showSuccessStatus(r);
                    this.refresh();
                },scope:this}
            }
        });
    }

    ,updateQueue: function(btn,e,row) {
        return true;
    }

    ,sendQueue: function(btn,e,row) {
        // Bounded batches like sendAll (#278): selected rows may span grid
        // pages, so one request must not flush them all unbounded.
        const ids = this.requireSelectedIds('sendex_queue_err_ns');
        if (!ids) {
            return;
        }
        const grid = this;
        Sendex.utils.confirmBatches({
            title: _('sendex_queues_send'),
            text: _('sendex_queues_send_confirm'),
            params: {
                action: 'mgr/queue/send',
                ids: ids.join(',')
            },
            onComplete: function(totals) {
                Sendex.utils.showBatchResult(totals);
                grid.refresh();
            }
        });
    }

    ,removeQueue: function(btn,e,row) {
        this.confirmWithSelection({
            emptyLex: 'sendex_queue_err_ns',
            title: _('sendex_queues_remove'),
            text: _('sendex_queues_remove_confirm'),
            params: {
                action: 'mgr/queue/remove'
            },
            listeners: {
                success: {fn:function() {this.refresh();},scope:this}
            }
        });
    }

    ,sendAll: function() {
        const grid = this;
        Sendex.utils.confirmBatches({
            title: _('sendex_queues_send_all'),
            text: _('sendex_queues_send_all_confirm'),
            params: {
                action: 'mgr/queue/send_all'
            },
            onComplete: function(totals) {
                Sendex.utils.showBatchResult(totals);
                grid.refresh();
            }
        });
    },

    removeAll: function() {
        Sendex.utils.confirmAjax(this.getEl(), {
            title: _('sendex_queues_remove_all'),
            text: _('sendex_queues_remove_all_confirm'),
            url: Sendex.config.connector_url,
            params: {
                action: 'mgr/queue/remove_all'
            },
            listeners: {
                success: {
                    fn: function () {
                        this.refresh();
                    }, scope: this
                }
            }
        });
    }

}, Sendex.grid.SelectionMixin));
Ext.reg('sendex-grid-queues',Sendex.grid.Queues);
