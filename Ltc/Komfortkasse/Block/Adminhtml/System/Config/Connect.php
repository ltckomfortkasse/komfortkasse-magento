<?php
/**
 * Komfortkasse
 * Magento Plugin - connection status and "Connect with Komfortkasse" button in the settings
 *
 * @version 1.10.0-Magento */
class Ltc_Komfortkasse_Block_Adminhtml_System_Config_Connect extends Mage_Adminhtml_Block_System_Config_Form_Field
{


    /**
     * Status, button and hint.
     *
     * @param Varien_Data_Form_Element_Abstract $element Element
     *
     * @return string
     */
    protected function _getElementHtml(Varien_Data_Form_Element_Abstract $element)
    {
        // loads the class Komfortkasse_Config
        $helper = Mage::helper('Ltc_Komfortkasse');
        $connected = Komfortkasse_Config::hasAccessCode();

        // The button is inside the form of the settings page, so it sends a form of its own: a POST with the form key.
        $js = "var f=document.createElement('form'),i=document.createElement('input');" . "f.method='post';f.target='_blank';f.action=this.getAttribute('data-url');f.setAttribute('rel','noopener');" . "i.type='hidden';i.name='form_key';i.value=this.getAttribute('data-form-key');" . "f.appendChild(i);document.body.appendChild(f);f.submit();document.body.removeChild(f);";

        $html = '<p id="komfortkasse_connect_status">' . $helper->escapeHtml($connected ? $helper->__('Connected') : $helper->__('Not connected')) . '</p>';
        $html .= '<button type="button" id="komfortkasse_connect_button" class="scalable" data-url="' . $helper->escapeHtml($this->getUrl('adminhtml/komfortkasse/connect')) . '" data-form-key="' . $helper->escapeHtml($this->getFormKey()) . '" onclick="' . $js . '"><span><span><span>' . $helper->escapeHtml($connected ? $helper->__('Reconnect') : $helper->__('Connect with Komfortkasse')) . '</span></span></span></button>';
        if ($connected) {
            $html .= '<p class="note"><span>' . $helper->escapeHtml($helper->__('Reconnecting replaces the existing connection of this Magento installation, even if it belongs to another Komfortkasse shop or account.')) . '</span></p>';
        }
        return $html;

    }

 // end _getElementHtml()
}//end class
