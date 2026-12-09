<?php

/**
 * Class SendexMainController
 */

abstract class SendexMainController extends modExtraManagerController
{
    /** @var Sendex $Sendex */
    public $Sendex;


    /**
     * @return void
     */
    public function initialize()
    {
        $this->addCss(MODX_ASSETS_URL . 'components/sendex/css/mgr/bootstrap.buttons.min.css');

        $corePath = $this->modx->getOption(
            'sendex_core_path',
            null,
            $this->modx->getOption('core_path') . 'components/sendex/'
        );
        require_once $corePath . 'bootstrap.php';

        $this->Sendex = sendexBootstrap($this->modx);
        $this->addCss($this->Sendex->config['cssUrl'] . 'mgr/main.css');
        $this->addJavascript($this->Sendex->config['jsUrl'] . 'mgr/sendex.js');
        $this->addJavascript($this->Sendex->config['jsUrl'] . 'mgr/misc/utils.js');
        $this->addHtml('<script type="text/javascript">
        Ext.onReady(function() {
            Sendex.config = ' . $this->modx->toJSON($this->Sendex->config) . ';
            Sendex.config.connector_url = "' . $this->Sendex->config['connectorUrl'] . '";
        });
        </script>');

        parent::initialize();
    }


    /**
     * @return array
     */
    public function getLanguageTopics()
    {
        return array('sendex:default');
    }


    /**
     * @return bool
     */
    public function checkPermissions()
    {
        $corePath = $this->modx->getOption(
            'sendex_core_path',
            null,
            $this->modx->getOption('core_path') . 'components/sendex/'
        );
        require_once $corePath . 'model/sendex/sxsendexacl.class.php';

        return sxSendexAcl::allows(
            $this->modx,
            sxSendexAcl::VIEW,
            array('view_sendex', 'view_document')
        );
    }
}
