Sendex.grid.Newsletters = function(config) {
    config = config || {};
    this.sm = new Ext.grid.CheckboxSelectionModel();

    Ext.applyIf(config,{
        id: 'sendex-grid-newsletters'
        ,url: Sendex.config.connector_url
        ,baseParams: {
            action: 'mgr/newsletter/getlist'
        }
        ,fields: ['id','name','description','active','template','templatename'
            ,'image','email_subject','email_from','email_from_name','email_reply','subscribers','actions']
        ,autoHeight: true
        ,paging: true
        ,remoteSort: true
        ,sm: this.sm
        ,columns: [
            {header: _('sendex_newsletter_id'), sortable: true, dataIndex: 'id',width: 50}
            ,{header: _('sendex_newsletter_name'), sortable: true, dataIndex: 'name',width: 100,renderer: Ext.util.Format.htmlEncode}
            //,{header: _('sendex_newsletter_active'), sortable: true, dataIndex: 'active',width: 75,renderer: this._renderBoolean}
            ,{header: _('sendex_newsletter_template'), sortable: true, dataIndex: 'template',width: 75,renderer: this._renderTemplate}
            ,{header: _('sendex_subscribers'), sortable: true, dataIndex: 'subscribers',width: 75}
            ,{header: _('sendex_newsletter_email_subject'), sortable: true, dataIndex: 'email_subject',width: 100,renderer: Ext.util.Format.htmlEncode}
            ,{header: _('sendex_newsletter_email_from'), sortable: true, dataIndex: 'email_from',width: 100,renderer: Ext.util.Format.htmlEncode}
            ,{header: _('sendex_newsletter_email_from_name'), sortable: true, dataIndex: 'email_from_name',width: 100, hidden: true,renderer: Ext.util.Format.htmlEncode}
            ,{header: _('sendex_newsletter_email_reply'), sortable: true, dataIndex: 'email_reply',width: 100, hidden: true,renderer: Ext.util.Format.htmlEncode}
            ,{header: _('sendex_newsletter_image'), dataIndex: 'image',width: 75,renderer: this._renderImage, id: 'image'}
            ,{header: '', dataIndex: 'actions',width: 75,renderer: Sendex.utils.renderActions, id: 'actions'}
        ]
        ,tbar: [{
            text: '<i class="icon icon-plus"></i> ' + _('sendex_btn_create')
            ,handler: this.createNewsletter
            ,scope: this
        }]
        ,viewConfig: {
            forceFit: true
            ,enableRowBody: true
            ,autoFill: true
            ,showPreview: true
            ,scrollOffset: 0
            ,getRowClass : function(rec, ri, p) {
                if (!rec.data.active) {
                    return 'sendex-row-disabled';
                }
                return '';
            }
        }
        ,listeners: {
            rowDblClick: function(grid, rowIndex, e) {
                var row = grid.store.getAt(rowIndex);
                this.updateNewsletter(grid, e, row);
            }
        }
    });
    Sendex.grid.Newsletters.superclass.constructor.call(this,config);
};
Ext.extend(Sendex.grid.Newsletters,MODx.grid.Grid,Ext.apply({
    windows: {}

    ,getMenu: function(grid, rowIndex) {
        var row = grid.getStore().getAt(rowIndex);
        var menu = Sendex.utils.getMenu(row.data.actions, this);
        this.addContextMenuItem(menu);
    }

    ,_renderBoolean: function(val,cell,row) {
        return val == '' || val == 0
            ? '<span style="color:red">' + _('no') + '</span>'
            : '<span style="color:green">' + _('yes') + '</span>';
    }

    ,_renderImage: function(val,cell,row) {
        if (!val) {return '';}
        if (!/^(https?:)?\/\//.test(val) && val.substr(0,1) != '/') {
            var base = MODx.config.base_url || '/';
            if (base.substr(-1) != '/') { base += '/'; }
            val = base + val;
        }

        return '<img src="' + Sendex.utils.escapeHtmlAttr(val) + '" alt="" height="50" />';
    }

    ,_renderTemplate: function(val,cell,row) {
        if (!val) {return '';}
        var id = Ext.util.Format.htmlEncode(String(val));
        var name = row.data['templatename']
            ? Ext.util.Format.htmlEncode(String(row.data['templatename']))
            : '';
        return name ? '<sup>(' + id + ')</sup> ' + name : id;
    }

    ,createNewsletter: function(btn,e) {
        if (!this.windows.createNewsletter) {
            this.windows.createNewsletter = MODx.load({
                xtype: 'sendex-window-newsletter-create'
                ,listeners: {
                    'success': {fn:function() {
                        var grid = this;
                        window.setTimeout(function() { grid.refresh(); }, 50);
                    },scope:this}
                }
            });
        }
        this.windows.createNewsletter.fp.getForm().reset();
        this.windows.createNewsletter.show(e.target);
    }

    ,updateNewsletter: function(grid, e, row) {
        if (typeof(row) != 'undefined') {this.menu.record = row.data;}
        var id = this.menu.record.id;

        MODx.Ajax.request({
            url: Sendex.config.connector_url
            ,params: {
                action: 'mgr/newsletter/get'
                ,id: id
            }
            ,listeners: {
                success: {fn:function(r) {
                    if (this.windows.updateNewsletter) {
                        this.windows.updateNewsletter.close();
                        this.windows.updateNewsletter.destroy();
                    }
                    this.windows.updateNewsletter = MODx.load({
                        xtype: 'sendex-window-newsletter-update'
                        ,record: r
                        ,listeners: {
                            success: {fn:function() {
                                this.windows.updateNewsletter.syncOriginalValues();
                                this.refresh();
                            },scope:this}
                        }
                    });
                    this.windows.updateNewsletter.fp.getForm().reset();
                    this.windows.updateNewsletter.fp.getForm().trackResetOnLoad = true;
                    this.windows.updateNewsletter.fp.getForm().setValues(r.object);
                    this.windows.updateNewsletter.show(e.target);
                },scope:this}
            }
        });
    }

    ,removeNewsletter: function(grid, e) {
        this.confirmWithSelection({
            emptyLex: 'sendex_newsletters_err_ns',
            title: _('sendex_newsletters_remove'),
            text: _('sendex_newsletters_remove_confirm'),
            params: {
                action: 'mgr/newsletter/remove'
            },
            listeners: {
                success: {fn:function() { this.refresh(); },scope:this}
            }
        });
    }

    ,disableNewsletter: function(grid, e) {
        this.ajaxWithSelection({
            emptyLex: 'sendex_newsletters_err_ns',
            params: {
                action: 'mgr/newsletter/disable'
            },
            listeners: {
                success: {fn:function() { this.refresh(); },scope:this}
            }
        });
    }

    ,enableNewsletter: function(grid, e) {
        this.ajaxWithSelection({
            emptyLex: 'sendex_newsletters_err_ns',
            params: {
                action: 'mgr/newsletter/enable'
            },
            listeners: {
                success: {fn:function() { this.refresh(); },scope:this}
            }
        });
    }

    ,sendNewsletter: function(grid, e) {
        const ids = this.requireSelectedIds('sendex_newsletters_err_ns');
        if (!ids) {
            return;
        }
        Sendex.utils.confirmBatches({
            title: _('sendex_newsletter_send'),
            text: _('sendex_newsletter_send_confirm'),
            params: {
                action: 'mgr/newsletter/send',
                id: ids[0]
            },
            onComplete: function(totals) {
                Sendex.utils.showBatchResult(totals);
                this.refresh();
            }.bind(this)
        });
    }
}, Sendex.grid.SelectionMixin));
Ext.reg('sendex-grid-newsletters',Sendex.grid.Newsletters);




Sendex.window.CreateNewsletter = function(config) {
    config = config || {};
    this.ident = config.ident || 'mecnewsletter'+Ext.id();
    Ext.applyIf(config,{
        title: _('sendex_newsletter_create')
        ,id: this.ident
        ,autoHeight: true
        ,width: 650
        ,url: Sendex.config.connector_url
        ,action: 'mgr/newsletter/create'
        ,fields: [
            {xtype: 'textfield',fieldLabel: _('sendex_newsletter_name'),name: 'name',id: 'sendex-'+this.ident+'-name',anchor: '100%',maxLength: 100}
            ,{xtype: 'modx-combo-template',editable:false,fieldLabel: _('sendex_newsletter_template'),name: 'template',id: 'sendex-'+this.ident+'-template',anchor: '100%'}
            ,{
                layout:'column'
                ,border: false
                ,anchor: '100%'
                ,items: [{
                    columnWidth: .5
                    ,layout: 'form'
                    ,defaults: { msgTarget: 'under' }
                    ,border:false
                    ,style: {margin: '0 10px 0 0'}
                    ,items: [
                        {xtype: 'textfield',fieldLabel: _('sendex_newsletter_email_subject'),name: 'email_subject',id: 'sendex-'+this.ident+'-email_subject',anchor: '100%'}
                        ,{xtype: 'textfield',fieldLabel: _('sendex_newsletter_email_reply'),name: 'email_reply',id: 'sendex-'+this.ident+'-email_reply',anchor: '100%',vtype: 'email'}
                        ,{xtype: 'combo-boolean',fieldLabel: _('sendex_newsletter_active'),name: 'active',hiddenName: 'active',id: 'sendex-'+this.ident+'-active',anchor: '50%'}
                    ]
                },{
                    columnWidth: .5
                    ,layout: 'form'
                    ,defaults: { msgTarget: 'under' }
                    ,border:false
                    ,style: {margin: 0}
                    ,items: [
                        {xtype: 'textfield',fieldLabel: _('sendex_newsletter_email_from'),name: 'email_from',id: 'sendex-'+this.ident+'-email_from',anchor: '100%',vtype: 'email'}
                        ,{xtype: 'textfield',fieldLabel: _('sendex_newsletter_email_from_name'),name: 'email_from_name',id: 'sendex-'+this.ident+'-email_from_name',anchor: '100%'}
                        ,{xtype: 'modx-combo-browser',fieldLabel: _('sendex_newsletter_image'),name: 'image',id: 'sendex-'+this.ident+'-image',anchor: '100%'}
                    ]
                }]
            }
            ,{xtype: 'textarea',fieldLabel: _('sendex_newsletter_description'),name: 'description',id: 'sendex-'+this.ident+'-description',height: 75,anchor: '100%'}
        ]
        ,keys: [{key: Ext.EventObject.ENTER,shift: true,fn: function() {this.submit() },scope: this}]
    });
    Sendex.window.CreateNewsletter.superclass.constructor.call(this,config);
};
Ext.extend(Sendex.window.CreateNewsletter,MODx.Window);
Ext.reg('sendex-window-newsletter-create',Sendex.window.CreateNewsletter);


Sendex.window.UpdateNewsletter = function(config) {
    config = config || {};
    this.ident = config.ident || 'meunewsletter'+Ext.id();
    Ext.applyIf(config,{
        title: _('sendex_newsletter_update')
        ,id: this.ident
        ,autoHeight: true
        ,width: 650
        ,url: Sendex.config.connector_url
        ,action: 'mgr/newsletter/update'
        ,fields: {
            xtype: 'modx-tabs'
            ,stateful: true
            ,stateId: 'sendex-window-newsletter-update'
            ,stateEvents: ['tabchange']
            ,getState:function() {return {activeTab:this.items.indexOf(this.getActiveTab())};}
            ,deferredRender: false
            ,border: true
            ,items: [{
                title: _('sendex_newsletter')
                ,hideMode: 'offsets'
                ,layout: 'form'
                ,border: true
                ,items: [
                    {xtype: 'hidden',name: 'id',id: 'sendex-'+this.ident+'-id'}
                    ,{xtype: 'textfield',fieldLabel: _('sendex_newsletter_name'),name: 'name',id: 'sendex-'+this.ident+'-name',anchor: '100%',maxLength: 100}
                    ,{xtype: 'modx-combo-template',editable:false,fieldLabel: _('sendex_newsletter_template'),name: 'template',id: 'sendex-'+this.ident+'-template',anchor: '100%'}
                    ,{
                        layout:'column'
                        ,border: false
                        ,anchor: '100%'
                        ,items: [{
                            columnWidth: .5
                            ,layout: 'form'
                            ,defaults: { msgTarget: 'under' }
                            ,border:false
                            ,style: {margin: '0 10px 0 0'}
                            ,items: [
                                {xtype: 'textfield',fieldLabel: _('sendex_newsletter_email_subject'),name: 'email_subject',id: 'sendex-'+this.ident+'-email_subject',anchor: '100%'}
                                ,{xtype: 'textfield',fieldLabel: _('sendex_newsletter_email_reply'),name: 'email_reply',id: 'sendex-'+this.ident+'-email_reply',anchor: '100%',vtype: 'email'}
                                ,{xtype: 'combo-boolean',fieldLabel: _('sendex_newsletter_active'),name: 'active',hiddenName: 'active',id: 'sendex-'+this.ident+'-active',anchor: '50%'}
                            ]
                        },{
                            columnWidth: .5
                            ,layout: 'form'
                            ,defaults: { msgTarget: 'under' }
                            ,border:false
                            ,style: {margin: 0}
                            ,items: [
                                {xtype: 'textfield',fieldLabel: _('sendex_newsletter_email_from'),name: 'email_from',id: 'sendex-'+this.ident+'-email_from',anchor: '100%',vtype: 'email'}
                                ,{xtype: 'textfield',fieldLabel: _('sendex_newsletter_email_from_name'),name: 'email_from_name',id: 'sendex-'+this.ident+'-email_from_name',anchor: '100%'}
                                ,{xtype: 'modx-combo-browser',fieldLabel: _('sendex_newsletter_image'),name: 'image',id: 'sendex-'+this.ident+'-image',anchor: '100%'}
                            ]
                        }]
                    }
                    ,{xtype: 'textarea',fieldLabel: _('sendex_newsletter_description'),name: 'description',id: 'sendex-'+this.ident+'-description',height: 75,anchor: '100%'}
                ]
            },{
                title: _('sendex_subscribers')
                ,xtype: 'sendex-grid-newsletter-subscribers'
                ,layout: 'anchor'
                ,record: config.record.object
                ,pageSize: 5
            }]
        }
        ,keys: [{key: Ext.EventObject.ENTER,shift: true,fn: function() {this.submit() },scope: this}]
        ,buttons: [{
            text: '<i class="icon icon-send"></i> ' + _('sendex_btn_send_subscribers')
            ,cls: 'primary-button'
            ,hidden: !(Sendex.config && Sendex.config.canSend)
            ,handler: this.sendToSubscribers
            ,scope: this
        },{
            text: config.cancelBtnText || _('cancel')
            ,scope: this
            ,handler: function() { this.hide(); }
        },{
            text: config.saveBtnText || _('save')
            ,scope: this
            ,handler: function() { this.submit(false); }
        }]
    });
    Sendex.window.UpdateNewsletter.superclass.constructor.call(this,config);
};
Ext.extend(Sendex.window.UpdateNewsletter,MODx.Window,{
    sendToSubscribers: function() {
        if (this.fp.getForm().isDirty()) {
            Ext.Msg.alert(_('sendex_newsletter_send'), _('sendex_newsletter_save_first'));
            return;
        }
        const field = this.fp.getForm().findField('id');
        const id = field ? field.getValue() : 0;
        if (!id) {
            return;
        }
        const win = this;
        Sendex.utils.confirmBatches({
            title: _('sendex_newsletter_send'),
            text: _('sendex_newsletter_send_confirm'),
            params: {
                action: 'mgr/newsletter/send',
                id: id
            },
            onComplete: function(totals) {
                Sendex.utils.showBatchResult(totals);
                win.hide();
            }
        });
    }

    /**
     * The Save button keeps the window open (submit(false)), so Ext never
     * touches the field baselines: isDirty() stays true and "Send subscribers"
     * asks to save again right after a successful save (#253).
     */
    ,syncOriginalValues: function() {
        var form = this.fp.getForm();
        form.trackResetOnLoad = true;
        form.setValues(form.getValues());
    }
});
Ext.reg('sendex-window-newsletter-update',Sendex.window.UpdateNewsletter);



Sendex.grid.NewsletterSubscribers = function(config) {
    config = config || {};
    this.sm = new Ext.grid.CheckboxSelectionModel();

    Ext.applyIf(config,{
        id: 'sendex-grid-newsletter-subscribers'
        ,url: Sendex.config.connector_url
        ,baseParams: {
            action: 'mgr/newsletter/subscriber/getlist'
            ,newsletter_id: config.record.id
        }
        ,fields: ['id','username','fullname','email','actions']
        ,autoHeight: true
        ,paging: true
        ,remoteSort: true
        ,sm: this.sm
        ,columns: [
            {header: _('sendex_subscriber_id'), sortable: true, dataIndex: 'id',width: 50}
            ,{header: _('sendex_subscriber_username'), sortable: true, dataIndex: 'username',width: 100,renderer: Ext.util.Format.htmlEncode}
            ,{header: _('sendex_subscriber_fullname'), sortable: true, dataIndex: 'fullname',width: 100,renderer: Ext.util.Format.htmlEncode}
            ,{header: _('sendex_subscriber_email'), sortable: true, dataIndex: 'email',width: 100,renderer: Ext.util.Format.htmlEncode}
            ,{header: '', dataIndex: 'actions',width: 50,renderer: Sendex.utils.renderActions, id: 'actions'}
        ]
        ,tbar: [{
            xtype: 'sendex-combo-user'
            ,name: 'user_id'
            ,hiddenName: 'user_id'
            ,width: 200
            ,listeners: {
                select: {fn: this.addSubscriber, scope: this}
            }
        },{
            xtype: 'button',
            hidden: Sendex.config.hideExportButton,
            text: '<i class="icon icon-arrow-circle-up"></i> ' + _('sendex_btn_subscrubers_export'),
            id: 'sendex-export-form',
            cls: 'x-btn-restore-all',
            listeners: {
                'click': {fn: this.exportSubscribers, scope: this}
            }
        },{
            xtype: 'button',
            text: '<i class="icon icon-download"></i> ' + _('sendex_btn_subscribers_import'),
            id: 'sendex-import-form',
            cls: 'x-btn-restore-all',
            listeners: {
                'click': {fn: this.importSubscribers, scope: this}
            }
        }
        ,'->'
        ,Sendex.utils.getSearchField(this)
        ,{
            xtype: 'sendex-combo-group'
            ,name: 'group_id'
            ,hiddenName: 'group_id'
            ,width: 200
            ,listeners: {
                select: {fn: this.addSubscribers, scope: this}
            }
        }]
    });
    Sendex.grid.NewsletterSubscribers.superclass.constructor.call(this,config);
};
Ext.extend(Sendex.grid.NewsletterSubscribers,MODx.grid.Grid, Ext.apply({

    getMenu: function(grid, rowIndex) {
        var row = grid.getStore().getAt(rowIndex);
        var menu = Sendex.utils.getMenu(row.data.actions, this);
        this.addContextMenuItem(menu);
    }

    ,addSubscriber: function(combo, user, e) {
        combo.reset();
        Sendex.utils.onAjax(this.getEl());
        try {
            MODx.Ajax.request({
                url: Sendex.config.connector_url
                ,params: {
                    action: 'mgr/newsletter/subscriber/create'
                    ,user_id: user.id
                    ,newsletter_id: this.config.record.id
                }
                ,listeners: {
                    success: {fn:function(r) {this.refresh();},scope:this}
                }
            });
        } catch (err) {
            if (typeof Sendex.utils._ajaxDetach === 'function') {
                Sendex.utils._ajaxDetach();
            }
            throw err;
        }
    }

    ,addSubscribers: function(combo, group, e) {
        combo.reset();
        Sendex.utils.onAjax(this.getEl());
        try {
            MODx.Ajax.request({
                url: Sendex.config.connector_url
                ,params: {
                    action: 'mgr/newsletter/subscriber/add_group'
                    ,group_id: group.id
                    ,newsletter_id: this.config.record.id
                }
                ,listeners: {
                    success: {fn:function(r) {this.refresh();},scope:this}
                }
            });
        } catch (err) {
            if (typeof Sendex.utils._ajaxDetach === 'function') {
                Sendex.utils._ajaxDetach();
            }
            throw err;
        }
    }

    ,importSubscribers: function() {
        var win = MODx.load({
            xtype: 'sendex-window-subscribers-import'
            ,newsletter_id: this.config.record.id
            ,listeners: {
                'success': {fn: function() { this.refresh(); }, scope: this}
            }
        });
        win.show();
    }

    ,removeSubscriber:function(btn,e) {
        this.confirmWithSelection({
            emptyLex: 'sendex_subscribers_err_ns',
            title: _('sendex_subscribers_remove'),
            text: _('sendex_subscribers_remove_confirm'),
            params: {
                action: 'mgr/newsletter/subscriber/remove'
            },
            listeners: {
                success: {fn:function() {this.refresh();},scope:this}
            }
        });
    }

    ,exportSubscribers: function() {
        Ext.Msg.confirm(
            _('sendex_subscribers_export_confirm_title')
            ,_('sendex_subscribers_export_confirm_text')
            ,function(btn) {
                if (btn !== 'yes') {
                    return;
                }
                this.startSubscriberExport();
            }
            ,this
        );
    }

    // Ask for the destination up front (the picker needs the click gesture) so
    // chunks can be written as they arrive instead of being kept in memory (#241).
    ,startSubscriberExport: function() {
        var me = this;
        if (typeof window.showSaveFilePicker !== 'function' || !window.isSecureContext) {
            this.exportSubscriberChunk(0, [], '', null);
            return;
        }
        window.showSaveFilePicker({
            suggestedName: this.subscriberExportFilename()
            ,types: [{
                description: 'CSV'
                ,accept: {'text/csv': ['.csv']}
            }]
        }).then(function(handle) {
            return handle.createWritable();
        }).then(function(writable) {
            me.exportSubscriberChunk(0, [], '', writable);
        }).catch(function(err) {
            // AbortError: the user closed the picker, nothing to export.
            if (err && err.name === 'AbortError') {
                return;
            }
            // Streaming not permitted: fall back to the Blob download.
            me.exportSubscriberChunk(0, [], '', null);
        });
    }

    ,subscriberExportFilename: function() {
        return 'subscribers_' + new Date().format('Ymd-His') + '.csv';
    }

    ,exportSubscriberChunk: function(lastId, chunks, filename, writable) {
        MODx.Ajax.request({
            url: Sendex.config.connector_url
            ,params: {
                action: 'mgr/newsletter/subscriber/export'
                ,newsletter_id: this.config.record.id
                ,last_id: lastId
            }
            ,listeners: {
                success: {
                    fn: function(r) {
                        var payload = r.object || r;
                        if (typeof payload.csv === 'undefined' || payload.csv === null) {
                            this.abortSubscriberExport(writable);
                            this.exportSubscribersFailed();
                            return;
                        }
                        filename = filename || payload.filename || '';
                        if (writable) {
                            this.writeSubscriberChunk(writable, payload, chunks, filename);
                            return;
                        }
                        chunks.push(payload.csv);
                        if (payload.done) {
                            this.saveCsvFile(filename || this.subscriberExportFilename(), chunks);
                            return;
                        }
                        this.exportSubscriberChunk(payload.last_id, chunks, filename, null);
                    }
                    ,scope: this
                }
                ,failure: {
                    fn: function() {
                        this.abortSubscriberExport(writable);
                        this.exportSubscribersFailed();
                    }
                    ,scope: this
                }
            }
        });
    }

    ,writeSubscriberChunk: function(writable, payload, chunks, filename) {
        var me = this;
        writable.write(payload.csv).then(function() {
            if (payload.done) {
                return writable.close();
            }
            me.exportSubscriberChunk(payload.last_id, chunks, filename, writable);
        }).catch(function() {
            // Abort the swap stream so the chosen file is not left locked
            // by an unclosed partial clone (#282).
            me.abortSubscriberExport(writable);
            me.exportSubscribersFailed();
        });
    }

    ,abortSubscriberExport: function(writable) {
        if (!writable) {
            return;
        }
        writable.abort().then(function() {
            return;
        }, function() {
            return;
        });
    }

    ,exportSubscribersFailed: function() {
        MODx.msg.status({
            title: _('error')
            ,message: _('sendex_subscribers_export_error')
        });
    }

    ,saveCsvFile: function(filename, csv) {
        var parts = csv instanceof Array ? csv : [csv];
        var first = parts.length ? String(parts[0]) : '';
        // Excel needs the UTF-8 BOM to show Cyrillic correctly (#184).
        if (first.charCodeAt(0) !== 0xFEFF) {
            parts = ['\uFEFF'].concat(parts);
        }
        var blob = new Blob(parts, {type: 'text/csv;charset=utf-8;'});
        var url = window.URL.createObjectURL(blob);
        var link = document.createElement('a');
        link.setAttribute('href', url);
        link.setAttribute('download', filename);
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        window.URL.revokeObjectURL(url);
    }

}, Sendex.grid.SelectionMixin));

Sendex.window.ImportSubscribers = function(config) {
    config = config || {};
    Ext.applyIf(config, {
        title: _('sendex_subscribers_import')
        ,id: 'sendex-window-subscribers-import'
        ,width: 500
        ,url: Sendex.config.connector_url
        ,action: 'mgr/newsletter/subscriber/import'
        ,fields: [
            {xtype: 'hidden', name: 'newsletter_id', value: config.newsletter_id}
            ,{xtype: 'textarea', fieldLabel: _('sendex_subscribers_import_emails'), name: 'emails', anchor: '100%', height: 200}
        ]
        ,buttons: [{
            text: config.saveBtnText || _('save')
            ,scope: this
            ,handler: function() { this.submit(); }
        },{
            text: config.cancelBtnText || _('cancel')
            ,scope: this
            ,handler: function() { this.hide(); }
        }]
    });
    Sendex.window.ImportSubscribers.superclass.constructor.call(this, config);
};
Ext.extend(Sendex.window.ImportSubscribers, MODx.Window);
Ext.reg('sendex-window-subscribers-import', Sendex.window.ImportSubscribers);

Ext.reg('sendex-grid-newsletter-subscribers',Sendex.grid.NewsletterSubscribers);
