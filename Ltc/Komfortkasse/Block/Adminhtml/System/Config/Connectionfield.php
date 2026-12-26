<?php
/**
 * Komfortkasse
 * Magento Plugin - connection field in the settings, shown read-only: Komfortkasse sets it when connecting
 *
 * @version 1.10.0-Magento */
class Ltc_Komfortkasse_Block_Adminhtml_System_Config_Connectionfield extends Mage_Adminhtml_Block_System_Config_Form_Field
{


    /**
     * Without the checkbox "Use Default", which would make the field editable.
     *
     * @param Varien_Data_Form_Element_Abstract $element Element
     *
     * @return string
     */
    public function render(Varien_Data_Form_Element_Abstract $element)
    {
        $element->setReadonly(true);
        $element->unsCanUseWebsiteValue();
        $element->unsCanUseDefaultValue();
        return parent::render($element);

    }

 // end render()
}//end class
