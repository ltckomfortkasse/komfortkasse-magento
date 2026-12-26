<?php
/**
 * Komfortkasse
 * Magento Plugin - connection field (encryption, access code, API key, keys)
 *
 * Komfortkasse sets these fields when connecting (init writes them directly to the database). The settings form never
 * saves or deletes them: a page opened before connecting would otherwise write the old values back and end the new
 * connection.
 *
 * @version 1.10.0-Magento */
class Ltc_Komfortkasse_Model_Config_Connection extends Mage_Core_Model_Config_Data
{


    public function save()
    {
        return $this;

    }

 // end save()


    public function delete()
    {
        return $this;

    }

 // end delete()
}//end class
