<?php
/**
 * XenForo 2.2 / 2.3 Add-on Setup for OxLabs/OxPay
 *
 * Registers and removes the `oxpay` row in `xf_payment_provider`.
 *
 * @package   OxLabs\OxPay
 * @author    OxWallet / OxLabs <https://oxwallet.app/oxpay>
 * @license   MIT
 * @version   1.0.0
 * @link      https://github.com/Oxchanger/oxpay-xenforo
 */

namespace OxLabs\OxPay;

use XF\AddOn\AbstractSetup;
use XF\AddOn\StepRunnerInstallTrait;
use XF\AddOn\StepRunnerUninstallTrait;
use XF\AddOn\StepRunnerUpgradeTrait;

class Setup extends AbstractSetup
{
    use StepRunnerInstallTrait;
    use StepRunnerUpgradeTrait;
    use StepRunnerUninstallTrait;

    /**
     * Insert the OxPay payment provider row during installation.
     */
    public function installStep1(): void
    {
        $this->db()->insert(
            'xf_payment_provider',
            [
                'provider_id'    => 'oxpay',
                'provider_class' => 'OxLabs\\OxPay:OxPay',
                'addon_id'       => 'OxLabs/OxPay',
            ],
            false,
            'provider_class = VALUES(provider_class), addon_id = VALUES(addon_id)'
        );
    }

    /**
     * Remove the OxPay payment provider row during uninstallation.
     */
    public function uninstallStep1(): void
    {
        $this->db()->delete('xf_payment_provider', "provider_id = 'oxpay'");
    }
}
