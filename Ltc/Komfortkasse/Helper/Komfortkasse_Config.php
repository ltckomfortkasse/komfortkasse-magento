<?php

/**
 * Komfortkasse
 * Config Class
 * @version 1.8.0-Magento */
class Komfortkasse_Config
{
    const activate_export = 'payment/komfortkasse/activate_export';
    const activate_update = 'payment/komfortkasse/activate_update';
    const payment_methods = 'payment/komfortkasse/payment_methods';
    const status_open = 'payment/komfortkasse/status_open';
    const status_paid = 'payment/komfortkasse/status_paid';
    const status_cancelled = 'payment/komfortkasse/status_cancelled';
    const payment_methods_invoice = 'payment/komfortkasse/payment_methods_invoice';
    const status_open_invoice = 'payment/komfortkasse/status_open_invoice';
    const status_paid_invoice = 'payment/komfortkasse/status_paid_invoice';
    const status_cancelled_invoice = 'payment/komfortkasse/status_cancelled_invoice';
    const payment_methods_cod = 'payment/komfortkasse/payment_methods_cod';
    const status_open_cod = 'payment/komfortkasse/status_open_cod';
    const status_paid_cod = 'payment/komfortkasse/status_paid_cod';
    const status_cancelled_cod = 'payment/komfortkasse/status_cancelled_cod';
    const encryption = 'payment/komfortkasse/encryption';
    const accesscode = 'payment/komfortkasse/accesscode';
    const apikey = 'payment/komfortkasse/apikey';
    const publickey = 'payment/komfortkasse/publickey';
    const privatekey = 'payment/komfortkasse/privatekey';
    const use_invoice_total = 'payment/komfortkasse/use_invoice_total';
    const consider_creditnotes = 'payment/komfortkasse/consider_creditnotes';
    const creditnotes_as_invoices = 'payment/komfortkasse/creditnotes_as_invoices';
    const last_receipt_only = 'payment/komfortkasse/last_receipt_only';
    const set_invoices_paid = 'payment/komfortkasse/set_invoices_paid';

    // One-time pairing token, stored in the default scope as "SHA-256 hash:expiry time" (not in system.xml, not in readconfig).
    const pairingtoken = 'payment/komfortkasse/pairingtoken';
    const PAIRINGTOKEN_LIFETIME = 3600;

    const CONNECT_URL = 'https://ssl.komfortkasse.eu/public/shop-connect';

    /**
     * Create a new one-time pairing token. It replaces an older one.
     *
     * @return string|bool the token (only its hash is stored), false if the server has no secure random numbers
     */
    public static function createPairingToken()
    {
        $token = self::randomHex(32);
        if ($token === false) {
            return false;
        }
        self::getConnection()->insertOnDuplicate(self::getConfigTable(), array ('scope' => 'default','scope_id' => 0,'path' => self::pairingtoken,'value' => hash('sha256', $token) . ':' . (time() + self::PAIRINGTOKEN_LIFETIME)
        ), array ('value'
        ));
        return $token;

    }

 // end createPairingToken()


    /**
     * Check a pairing token without using it up.
     *
     * @param string $token Token
     *
     * @return bool
     */
    public static function isPairingTokenValid($token)
    {
        return self::getPairingEntry($token) !== null;

    }

 // end isPairingTokenValid()


    /**
     * Get the stored entry of a pairing token.
     *
     * @param string $token Token
     *
     * @return string|null null if the token is wrong, expired or already used
     */
    private static function getPairingEntry($token)
    {
        $stored = self::getStoredValues(self::pairingtoken, true);
        if (!$stored || !preg_match('/^([0-9a-f]{64}):([0-9]+)$/D', $stored [0], $m) || (int) $m [2] <= time()) {
            return null;
        }
        return self::hashEquals($m [1], hash('sha256', $token)) ? $stored [0] : null;

    }

 // end getPairingEntry()


    /**
     * Store the connection data in the default scope.
     *
     * With a pairing token: use it up and remove the connection data of the current store view and its website, so that
     * the default scope applies. Other websites and store views keep their own values. Everything happens in one database
     * transaction, so only one request can use the token, even if several arrive at the same time.
     *
     * @param array $values config path => value
     * @param string $token Pairing token, empty for none
     *
     * @return bool false if the token is no longer valid; nothing has been stored then
     */
    public static function saveConnection($values, $token)
    {
        $config = Mage::getConfig();
        $connection = self::getConnection();
        $connection->beginTransaction();
        try {
            if ($token !== '') {
                $entry = self::getPairingEntry($token);
                if ($entry === null || $connection->delete(self::getConfigTable(), array ('path = ?' => self::pairingtoken,'value = ?' => $entry
                )) < 1) {
                    $connection->rollBack();
                    return false;
                }
                $store = Mage::app()->getStore();
                foreach (array (self::encryption,self::accesscode,self::apikey,self::publickey,self::privatekey
                ) as $path) {
                    $config->deleteConfig($path, 'stores', (int) $store->getId());
                    $config->deleteConfig($path, 'websites', (int) $store->getWebsiteId());
                }
            }
            foreach ($values as $path => $value) {
                $config->saveConfig($path, $value);
            }
            $connection->commit();
        } catch (Exception $e) {
            $connection->rollBack();
            throw $e;
        }
        $config->reinit();
        Mage::app()->reinitStores();
        return true;

    }

 // end saveConnection()


    /**
     * Is an access code stored in any scope (default, website, store view)?
     *
     * @return bool
     */
    public static function hasAccessCode()
    {
        return self::hasValue(self::getConfig(self::accesscode)) || count(self::getStoredValues(self::accesscode)) > 0;

    }

 // end hasAccessCode()


    /**
     * Is a different access code stored in the default scope, which init writes to?
     *
     * @param string $hashed Hashed access code
     *
     * @return bool
     */
    public static function hasOtherDefaultAccessCode($hashed)
    {
        $stored = self::getStoredValues(self::accesscode, true);
        return $stored && !self::hashEquals($stored [0], $hashed);

    }

 // end hasOtherDefaultAccessCode()


    /**
     * Is this a real value? Old versions stored 'undefined'.
     *
     * @param mixed $value Value
     *
     * @return bool
     */
    public static function hasValue($value)
    {
        return $value !== null && $value !== '' && $value !== 'undefined';

    }

 // end hasValue()


    /**
     * Read values directly from the database, past the config cache.
     *
     * @param string $path Config path
     * @param bool $defaultOnly only the default scope
     *
     * @return string[]
     */
    private static function getStoredValues($path, $defaultOnly = false)
    {
        $connection = self::getConnection();
        $select = $connection->select()->from(self::getConfigTable(), array ('value'
        ))->where('path = ?', $path);
        if ($defaultOnly) {
            $select->where('scope = ?', 'default')->where('scope_id = ?', 0);
        }
        return array_values(array_filter($connection->fetchCol($select), array ('Komfortkasse_Config','hasValue'
        )));

    }

 // end getStoredValues()


    // the write connection also for reading: a replica may still have an old value
    private static function getConnection()
    {
        return Mage::getSingleton('core/resource')->getConnection('core_write');

    }

 // end getConnection()
    private static function getConfigTable()
    {
        return Mage::getSingleton('core/resource')->getTableName('core/config_data');

    }

 // end getConfigTable()


    /**
     * Compare two strings in constant time.
     *
     * @param string $known stored value
     * @param string $given given value
     *
     * @return bool
     */
    public static function hashEquals($known, $given)
    {
        $known = (string) $known;
        $given = (string) $given;
        if (function_exists('hash_equals')) {
            return hash_equals($known, $given);
        }
        // PHP before 5.6
        $length = strlen($known);
        if ($length !== strlen($given)) {
            return false;
        }
        $diff = 0;
        for ($i = 0; $i < $length; $i++) {
            $diff |= ord($known [$i]) ^ ord($given [$i]);
        }
        return $diff === 0;

    }

 // end hashEquals()


    /**
     * Random bytes from a cryptographically secure source.
     *
     * @param int $length number of bytes
     *
     * @return string|bool hex string, false if the server has no secure source
     */
    private static function randomHex($length)
    {
        $bytes = false;
        if (function_exists('random_bytes')) {
            try {
                $bytes = random_bytes($length);
            } catch (Exception $e) {
                $bytes = false;
            }
        }
        // PHP before 7.0
        if ($bytes === false && function_exists('openssl_random_pseudo_bytes')) {
            $strong = false;
            $bytes = openssl_random_pseudo_bytes($length, $strong);
            if (!$strong) {
                $bytes = false;
            }
        }
        if ($bytes === false && function_exists('mcrypt_create_iv')) {
            $bytes = @mcrypt_create_iv($length, MCRYPT_DEV_URANDOM);
        }
        return is_string($bytes) && strlen($bytes) === $length ? bin2hex($bytes) : false;

    }

 // end randomHex()


    /**
     * Get Config.
     *
     *
     * @param string $constantKey Constant Key
     *
     * @return mixed
     */
    public static function getConfig($constantKey, $order=null)
    {
        $store_id = null;
        if ($order != null && isset($order['store_id'])) {
            $store_id = $order['store_id'];
        } else {
            // export und update werden in den getId Methoden nochmals extra ber�cksichtigt.
            if ($constantKey == self::activate_export)
                return true;
            if ($constantKey == self::activate_update)
                return true;
        }

        $value = Mage::getStoreConfig($constantKey, $store_id);

        return $value;

    }

 // end getConfig()


    /**
     * Get Request Parameter.
     *
     *
     * @param string $key Key
     *
     * @return string
     */
    public static function getRequestParameter($key)
    {
        $value = Mage::app()->getRequest()->getParam($key);
        return is_string($value) ? urldecode($value) : '';

    }

 // end getRequestParameter()


    /**
     * Get Magento Version.
     *
     *
     * @return string
     */
    public static function getVersion()
    {
        return Mage::getVersion();

    } // end getVersion()

    public static function output($s)
    {
        return $s;
    }

    public static function log($s) {
        Mage::log($s, null, 'komfortkasse.log');
    }

}//end class