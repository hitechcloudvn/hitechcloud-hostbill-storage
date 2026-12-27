<?php

/**
 * Client area of hitechcloud_storage: replaces the service details block with the HiTechCloud view
 * (upstream record + the actions the API lists for this service).
 */

if (!defined('MAINDIR')) {
    die('Access denied');
}

class hitechcloud_storage_controller extends HBController
{
    /** @var mixed */
    public $module = null;

    /** @var mixed */
    public $authorization = null;

    /** @var string */
    public $clientareatpl = '';

    /**
     * @param array<string, mixed> $params
     * @return void
     */
    public function accountdetails($params)
    {
        $dir = APPDIR_MODULES . 'Hosting' . DS . 'hitechcloud_storage' . DS . 'templates' . DS . 'clientarea' . DS;
        $typetemplates = [];
        $typetemplates['clientaccounts']['details']['replace'] = $dir . 'details.tpl';
        $this->clientareatpl = $dir . 'details.tpl';
        $this->template->assign('typetemplates', $typetemplates);
        $this->template->showtpl = substr($this->clientareatpl, 0, -4);

        $accountId = (int) ($params['service'] ?? ($params['id'] ?? 0));
        $clientId = $this->clientId();
        $db = HBRegistry::db();
        $st = $db->prepare('SELECT id FROM hb_accounts WHERE id = ? AND client_id = ? LIMIT 1');
        $st->execute([$accountId, $clientId]);
        if (!$accountId || !$clientId || $st->fetchColumn() === false) {
            $this->template->assign('hc', ['hc_error' => 'Not found', 'hc_actions' => [], 'hc_sections' => [], 'hc_result' => null]);

            return;
        }
        $accounts = HBLoader::LoadModel('Accounts');
        $account = $accounts->getAccount($accountId);
        $this->module->connect(HBLoader::LoadModel('Servers')->getServerDetails($account['server_id']));
        $this->module->setAccountConfig($accounts->getAccountModuleConfig($accountId));
        $this->module->setAccount($account);
        $language = (string) ($_SESSION['Language'] ?? ($_SESSION['language'] ?? 'english'));
        $this->template->assign('hc', $this->module->hcClientView(!empty($params['token_valid']), $language));
        $this->template->assign('hc_account', $account);
    }

    /**
     * @return int
     */
    protected function clientId()
    {
        if (isset($this->authorization) && is_object($this->authorization) && method_exists($this->authorization, 'get_id')) {
            $id = (int) $this->authorization->get_id();
            if ($id > 0) {
                return $id;
            }
        }

        return (int) ($_SESSION['clientid'] ?? 0);
    }
}
