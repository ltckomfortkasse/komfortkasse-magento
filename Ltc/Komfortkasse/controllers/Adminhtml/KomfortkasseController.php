<?php
/**
 * Komfortkasse
 * Magento Plugin - connecting the shop from the settings
 *
 * @version 1.10.0-Magento */
// Same permission as the settings (System > Configuration > Payment Methods).
// OpenMage reads it from the constant and does not accept the method without a return type, which PHP 5 does not know.
if (defined('Mage_Adminhtml_Controller_Action::ADMIN_RESOURCE')) {
    abstract class Ltc_Komfortkasse_Adminhtml_KomfortkasseControllerBase extends Mage_Adminhtml_Controller_Action
    {
        const ADMIN_RESOURCE = 'system/config/payment';
    }
} else {
    abstract class Ltc_Komfortkasse_Adminhtml_KomfortkasseControllerBase extends Mage_Adminhtml_Controller_Action
    {


        protected function _isAllowed()
        {
            return Mage::getSingleton('admin/session')->isAllowed('system/config/payment');

        }
    }
}


/**
 * Connects the shop to Komfortkasse.
 */
class Ltc_Komfortkasse_Adminhtml_KomfortkasseController extends Ltc_Komfortkasse_Adminhtml_KomfortkasseControllerBase
{


    /**
     * Create a one-time pairing token and send it to Komfortkasse with a form that submits itself.
     * The token proves that the connection was started in the shop admin.
     *
     * @return void
     */
    public function connectAction()
    {
        // Magento checks the form key of every POST in the admin. The secret key of a GET address can be switched off.
        if (!$this->getRequest()->isPost()) {
            $this->_redirect('adminhtml/system_config/edit', array ('section' => 'payment'
            ));
            return;
        }

        // loads the classes Komfortkasse and Komfortkasse_Config
        $helper = Mage::helper('Ltc_Komfortkasse');

        $store = Mage::app()->getDefaultStoreView();
        // with store code and index.php if the settings require them: Magento 1 answers with 404 otherwise
        $shopUrl = $store->getBaseUrl(Mage_Core_Model_Store::URL_TYPE_LINK, true);

        if (stripos($shopUrl, 'https://') !== 0) {
            $html = '<p>' . $helper->escapeHtml($helper->__('The shop cannot be connected because its secure base URL does not start with https:// (%s). Change it under System > Configuration > General > Web > Secure.', $shopUrl)) . '</p>';
        } else if (($token = Komfortkasse_Config::createPairingToken()) === false) {
            $html = '<p>' . $helper->escapeHtml($helper->__('The shop cannot be connected because PHP has no secure random numbers on this server. PHP 7 or later is required, or the OpenSSL extension with PHP 5.')) . '</p>';
        } else {
            $fields = array ('pairingtoken' => $token,'shopurl' => $shopUrl,'shopsystem' => 'magento','pluginversion' => Komfortkasse::PLUGIN_VER,'shopname' => $store->getFrontendName()
            );
            $html = '<form id="komfortkasse_connect" method="post" action="' . $helper->escapeHtml(Komfortkasse_Config::CONNECT_URL) . '" accept-charset="UTF-8">' . "\n";
            foreach ($fields as $name => $value) {
                $html .= '<input type="hidden" name="' . $name . '" value="' . $helper->escapeHtml($value) . '">' . "\n";
            }
            $html .= '<p>' . $helper->escapeHtml($helper->__('You will be redirected to Komfortkasse. Log in there and confirm the connection.')) . '</p>' . "\n";
            $html .= '<button type="submit">' . $helper->escapeHtml($helper->__('Continue to Komfortkasse')) . '</button>' . "\n" . '</form>' . "\n";
            $html .= '<script>document.getElementById(\'komfortkasse_connect\').submit();</script>';
        }

        // do not send the address of the shop admin to Komfortkasse, do not keep the token
        $this->getResponse()->setHeader('Content-Type', 'text/html; charset=utf-8', true)->setHeader('Referrer-Policy', 'no-referrer', true)->setHeader('Cache-Control', 'no-store', true);
        $this->getResponse()->setBody('<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<meta name="referrer" content="no-referrer">
<meta name="robots" content="noindex">
<title>' . $helper->escapeHtml($helper->__('Connect with Komfortkasse')) . '</title>
</head>
<body>
' . $html . '
</body>
</html>');

    }

 // end connectAction()
}//end class
