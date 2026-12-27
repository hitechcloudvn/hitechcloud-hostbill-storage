<?php

/**
 * HiTechCloud Cloud storage (S3, vStorage, NAS) — HostBill Hosting module (hitechcloud_storage).
 *
 * Resells HiTechCloud Cloud storage (S3, vStorage, NAS) through the User API. Requires the core plugin
 * includes/modules/Other/hitechcloud_reseller (repository hitechcloud-hostbill-core): it holds
 * the API client, the encrypted token, the API log, product import and the sync.
 *
 * App (Settings → Apps): hostname = api.hitechcloud.vn (production) or ote.hitechcloud.vn
 * (sandbox: orders and changes are simulated), password = personal access token hbuat_…
 * (empty = use the token stored in the core plugin).
 */

if (!defined('MAINDIR')) {
    die('Access denied');
}

$hitechcloudCore = (defined('APPDIR_MODULES') ? rtrim(APPDIR_MODULES, '/\\') : dirname(__DIR__, 2)) . '/Other/hitechcloud_reseller/bootstrap.php';
if (is_file($hitechcloudCore)) {
    require_once $hitechcloudCore;
    require_once __DIR__ . '/lib/StorageGroup.php';
}
unset($hitechcloudCore);

#[\AllowDynamicProperties]
class hitechcloud_storage extends HostingModule
{
    public const CORE_MISSING = 'HiTechCloud core plugin is not installed: install hitechcloud-hostbill-core into includes/modules/Other/hitechcloud_reseller first.';

    protected $version = '0.1.0';

    protected $modname = 'HiTechCloud Cloud storage (S3, vStorage, NAS)';

    protected $description = 'Resell HiTechCloud Cloud storage (S3, vStorage, NAS) through the HiTechCloud User API (production or OTE sandbox). Needs the HiTechCloud Reseller plugin.';

    protected $info = [
        self::INFO_HAVEADMIN => false,
        self::INFO_HAVEUSER => true,
        self::INFO_HAVETPL => true,
    ];

    protected $serverFields = [
        self::CONNECTION_FIELD_USERNAME => false,
        self::CONNECTION_FIELD_PASSWORD => true,
        self::CONNECTION_FIELD_INPUT1 => false,
        self::CONNECTION_FIELD_INPUT2 => false,
        self::CONNECTION_FIELD_CHECKBOX => false,
        self::CONNECTION_FIELD_HOSTNAME => true,
        self::CONNECTION_FIELD_IPADDRESS => false,
        self::CONNECTION_FIELD_MAXACCOUNTS => false,
        self::CONNECTION_FIELD_STATUSURL => false,
        self::CONNECTION_FIELD_TEXTAREA => false,
    ];

    protected $serverFieldsDescription = [
        self::CONNECTION_FIELD_HOSTNAME => 'api.hitechcloud.vn (production) or ote.hitechcloud.vn (OTE sandbox, writes simulated)',
        self::CONNECTION_FIELD_PASSWORD => 'Personal access token hbuat_… from my.hitechcloud.vn → API & MCP (empty = token of the HiTechCloud Reseller plugin)',
    ];

    protected $options = [
        'product_id' => ['name' => 'Upstream product ID', 'value' => '', 'type' => 'input', 'default' => '', 'variable' => 'product_id', 'description' => 'HiTechCloud product ID (Extras → HiTechCloud Reseller → Import lists them)'],
        'cycle' => ['name' => 'Upstream billing cycle', 'value' => 'auto', 'type' => 'select', 'default' => ['auto', 'h', 'd', 'w', 'm', 'q', 's', 'a', 'b', 't', 'p4', 'p5'], 'variable' => 'cycle', 'description' => 'auto = the HostBill account cycle'],
        'on_suspend' => ['name' => 'On suspend', 'value' => 'local', 'type' => 'select', 'default' => ['local', 'poweroff'], 'variable' => 'on_suspend', 'description' => 'The User API has no suspend for this service: suspend is local only (upstream keeps running and billing)'],
        'on_terminate' => ['name' => 'On terminate', 'value' => 'end', 'type' => 'select', 'default' => ['end', 'immediate'], 'variable' => 'on_terminate', 'description' => 'Upstream cancellation request: end of the upstream billing period, or immediate'],
        'auto_pay' => ['name' => 'Pay upstream invoices from credit', 'value' => '1', 'type' => 'check', 'default' => '1', 'variable' => 'auto_pay', 'description' => 'Pay order and renewal invoices from your HiTechCloud account credit'],
        'client_actions' => ['name' => 'Client actions', 'value' => '1', 'type' => 'check', 'default' => '1', 'variable' => 'client_actions', 'description' => 'Let clients run the service actions listed by the API from the client area'],
        'option_map' => ['name' => 'Configurable option map', 'value' => '', 'type' => 'input', 'default' => '', 'variable' => 'option_map', 'description' => 'Optional: "option variable=upstream custom field ID" pairs separated by ;'],
    ];

    protected $details = [
        'option1' => ['name' => 'HiTechCloud service ID', 'value' => false, 'type' => 'input', 'default' => false],
    ];

    /** @var array<string, mixed> */
    protected $hcServer = [];

    /** @var \HiTechCloud\Reseller\HostBill\ServerModule|null */
    private $hcBridge = null;

    /**
     * @param array<string, mixed>|mixed $server
     * @return bool
     */
    public function connect($server)
    {
        $this->hcServer = is_array($server) ? $server : [];
        $this->connected = true;

        return true;
    }

    /**
     * @param mixed $log
     * @return bool
     */
    public function testConnection($log = null)
    {
        if (!$this->hcReady()) {
            return false;
        }
        $r = $this->hcBridge()->testConnection($this->hcParams());
        if (!$r['success']) {
            $this->addError('HiTechCloud: ' . ($r['error'] ?? 'connection failed'));

            return false;
        }
        $this->addInfo('HiTechCloud: connected');

        return true;
    }

    /**
     * @return bool
     */
    public function Create()
    {
        if (!$this->hcReady()) {
            return false;
        }
        $params = $this->hcParams();
        $ok = $this->hcResult($this->hcBridge()->create($params));
        $link = $this->hcBridge()->linkInfo($params);
        if (!empty($link['remote_id'])) {
            $this->details['option1']['value'] = (string) $link['remote_id'];
        }

        return $ok;
    }

    /**
     * @return bool
     */
    public function Suspend()
    {
        return $this->hcReady() && $this->hcResult($this->hcBridge()->suspend($this->hcParams()));
    }

    /**
     * @return bool
     */
    public function Unsuspend()
    {
        return $this->hcReady() && $this->hcResult($this->hcBridge()->unsuspend($this->hcParams()));
    }

    /**
     * @return bool
     */
    public function Terminate()
    {
        return $this->hcReady() && $this->hcResult($this->hcBridge()->terminate($this->hcParams()));
    }

    /**
     * @return bool
     */
    public function ChangePackage()
    {
        return $this->hcReady() && $this->hcResult($this->hcBridge()->changePackage($this->hcParams()));
    }

    /**
     * Called by HostBill when a renewal invoice of this account is paid.
     *
     * @return bool
     */
    public function Renewal()
    {
        return $this->hcReady() && $this->hcResult($this->hcBridge()->renew($this->hcParams()));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getDetails()
    {
        return $this->details;
    }

    /**
     * Client area view data (used by the user controller).
     *
     * @return array<string, mixed>
     */
    public function hcClientView(bool $tokenValid, string $language)
    {
        if (!$this->hcReady()) {
            return ['hc_error' => self::CORE_MISSING, 'hc_actions' => [], 'hc_sections' => [], 'hc_result' => null];
        }
        \HiTechCloud\Reseller\HostBill\ServerModule::setLang($language);

        return $this->hcBridge()->clientArea($this->hcParams() + ['hc_token_valid' => $tokenValid])['vars'];
    }

    /** @return array<string, mixed> */
    public function hcParams()
    {
        $a = is_array($this->account_details) ? $this->account_details : [];
        $opt = function (string $k) {
            $v = $this->options[$k]['value'] ?? ($this->options[$k]['default'] ?? '');

            return is_array($v) ? (string) reset($v) : (string) $v;
        };
        $config = [];
        foreach (is_array($this->account_config) ? $this->account_config : [] as $k => $v) {
            if (is_array($v)) {
                $v = array_key_exists('value', $v) ? $v['value'] : reset($v);
            }
            if (is_scalar($v)) {
                $config[(string) $k] = (string) $v;
                $config[str_replace('_', ' ', (string) $k)] = (string) $v;
            }
        }
        $params = [
            'serviceid' => (int) ($a['id'] ?? 0),
            'userid' => (int) ($a['client_id'] ?? 0),
            'serverpassword' => (string) ($this->hcServer['password'] ?? ''),
            'serverhostname' => (string) ($this->hcServer['host'] ?? ($this->hcServer['hostname'] ?? ($this->hcServer['ip'] ?? ''))),
            'configoption1' => $opt('product_id'),
            'configoption2' => $opt('cycle'),
            'configoption3' => $opt('on_suspend'),
            'configoption4' => $opt('on_terminate'),
            'configoption5' => in_array($opt('auto_pay'), ['1', 'on', 'true', 'yes'], true) ? 'on' : 'off',
            'configoption6' => str_replace(';', "\n", $opt('option_map')),
            'configoption7' => in_array($opt('client_actions'), ['1', 'on', 'true', 'yes'], true) ? 'on' : 'off',
            'billingcycle' => (string) ($a['billingcycle'] ?? 'Monthly'),
            'domain' => (string) ($a['domain'] ?? ''),
            'status' => (string) ($a['status'] ?? 'Active'),
            'configoptions' => $config,
            'customfields' => $config,
        ];
        // An admin who typed an upstream ID into "HiTechCloud service ID" links the account.
        $typed = (string) ($this->details['option1']['value'] ?? '');
        if ($typed !== '' && ctype_digit($typed) && $params['serviceid'] > 0) {
            $link = $this->hcBridge()->linkInfo($params);
            if ((string) ($link['remote_id'] ?? '') !== $typed) {
                $this->hcBridge()->linkTo($params, (int) $typed);
            }
        }

        return $params;
    }

    public function hcBridge(): \HiTechCloud\Reseller\HostBill\ServerModule
    {
        return $this->hcBridge ??= new \HiTechCloud\Reseller\HostBill\ServerModule(new \HiTechCloud\Reseller\Group\StorageGroup());
    }

    private function hcReady(): bool
    {
        if (!class_exists(\HiTechCloud\Reseller\HostBill\ServerModule::class)) {
            $this->addError(self::CORE_MISSING);

            return false;
        }

        return true;
    }

    private function hcResult(string $result): bool
    {
        if ($result === 'success') {
            return true;
        }
        $this->addError($result);

        return false;
    }
}
