<?php
require_once 'Komfortkasse_Config.php';
require_once 'Komfortkasse_Order.php';

/**
 * Komfortkasse
 * Main Class, multi-shop
 */
class Komfortkasse
{
    const PLUGIN_VER = '1.10.0';
    const MAXLEN_SSL = 117;


    /**
     * Read orders.
     *
     * @return void
     */
    public static function readorders()
    {
        return Komfortkasse::read(false);

    }

 // end readorders()


    /**
     * Read refunds.
     *
     * @return void
     */
    public static function readrefunds()
    {
        return Komfortkasse::read(true);

    }

 // end readrefunds()


    /**
     * Read orders/refunds.
     *
     * @param bool $refunds if refunds should be read.
     *
     * @return void
     */
    public static function read($refunds)
    {

        if (!Komfortkasse_Config::getConfig(Komfortkasse_Config::activate_export)) {
            return;
        }

        if (Komfortkasse::check() === false) {
            return;
        }

        // Schritt 1: alle IDs ausgeben.
        $param = Komfortkasse_Config::getRequestParameter('o');
        $param = Komfortkasse::kkdecrypt($param);

        if ($param === 'all') {
            $o = '';
            if ($refunds === true) {
                $ids = Komfortkasse_Order::getRefundIDs();
            } else {
                $ids = Komfortkasse_Order::getOpenIDs();
            }

            foreach ($ids as $id) {
                $o = $o . Komfortkasse::kk_csv($id);
            }

            $cry = Komfortkasse::kkencrypt($o);
            if ($cry === false) {
                return Komfortkasse_Config::output(Komfortkasse::kkcrypterror());
            } else {
                return Komfortkasse_Config::output($cry);
            }
        } else {
            $o = '';
            $ex = explode(';', $param);
            foreach ($ex as $id) {
                $id = trim($id);
                // Schritt 2: details pro auftrag ausgeben.
                if ($refunds === true) {
                    $order = Komfortkasse_Order::getRefund($id);
                } else {
                    $order = Komfortkasse_Order::getOrder($id);
                    if ($order && !empty($order['payment_method']))
                        $order['type'] = self::getOrderType($order);
                }

                if (!$order) {
                    continue;
                }

                $o = $o . http_build_query($order);
                $o = $o . "\n";
            }

            $cry = Komfortkasse::kkencrypt($o);
            if ($cry === false) {
                return Komfortkasse_Config::output(Komfortkasse::kkcrypterror());
            } else {
                return Komfortkasse_Config::output($cry);
            }
        }
     // end if
    }

 // end read()


    /**
     * Test.
     *
     * @return void
     */
    public static function test()
    {
        if (Komfortkasse::check() === false) {
            return;
        }

        $dec = Komfortkasse::kkdecrypt(Komfortkasse_Config::getRequestParameter('test'));

        $enc = Komfortkasse::kkencrypt($dec);

        return Komfortkasse_Config::output($enc);

    }

 // end test()


    /**
     * Init.
     *
     * @return void
     */
    public static function init()
    {
        $ret = 'connection:connectionsuccess|accesskey:';

        $hashed = call_user_func('md5', Komfortkasse_Config::getRequestParameter('accesscode'));
        $apikey = Komfortkasse_Config::getRequestParameter('apikey');
        $token = Komfortkasse_Config::getRequestParameter('pairingtoken');

        // All checks come before anything is stored.
        if ($token !== '') {
            $error = Komfortkasse_Config::isPairingTokenValid($token) ? null : 'Pairing token invalid or expired!';
        } else {
            $error = self::checkInitWithoutToken($hashed);
        }
        if ($error === null && !Komfortkasse_Config::hashEquals($hashed, Komfortkasse_Config::getRequestParameter('accesscode_hash'))) {
            $error = 'MD5 Hashes do not match!';
        }
        if ($error === null && $token === '') {
            $current = Komfortkasse_Config::getConfig(Komfortkasse_Config::apikey);
            if (Komfortkasse_Config::hasValue($current) && !Komfortkasse_Config::hashEquals($current, $apikey)) {
                $error = 'accesskeysuccess|apikey:API Key already set!';
            }
        }
        if ($error !== null) {
            return Komfortkasse_Config::output($ret . $error);
        }

        $values = array (Komfortkasse_Config::accesscode => $hashed,Komfortkasse_Config::apikey => $apikey
        );
        $encryptionstring = null;
        // Look for openssl encryption.

        if (extension_loaded('openssl') === true) {

            // Look for public&privatekey encryption.
            $kpriv = Komfortkasse_Config::getRequestParameter('privateKey');
            $values [Komfortkasse_Config::privatekey] = $kpriv;
            $values [Komfortkasse_Config::publickey] = Komfortkasse_Config::getRequestParameter('publicKey');

            // Try with rsa.
            $crypttest = Komfortkasse_Config::getRequestParameter('testSSLEnc');
            $decrypt = Komfortkasse::kkdecrypt($crypttest, 'openssl', $kpriv);
            if ($decrypt === 'Can you hear me?') {
                $encryptionstring = 'openssl#' . OPENSSL_VERSION_TEXT . '#' . OPENSSL_VERSION_NUMBER . '|';
                $values [Komfortkasse_Config::encryption] = 'openssl';
            }
        }

        // Fallback: base64.
        if (!$encryptionstring) {
            // Try with base64 encoding.
            $crypttest = Komfortkasse_Config::getRequestParameter('testBase64Enc');
            $decrypt = Komfortkasse::kkdecrypt($crypttest, 'base64');
            if ($decrypt === 'Can you hear me?') {
                $encryptionstring = 'base64|';
                $values [Komfortkasse_Config::encryption] = 'base64';
            }
        }

        if (!$encryptionstring) {
            $encryptionstring = 'ERROR:no encryption possible|';
        }

        if (!Komfortkasse_Config::saveConnection($values, $token)) {
            // used by another request in the meantime
            return Komfortkasse_Config::output($ret . 'Pairing token invalid or expired!');
        }

        $ret .= 'accesskeysuccess|';
        if ($token !== '') {
            // proves to Komfortkasse that the token has been checked (older versions ignore it)
            $ret .= 'pairingtoken:pairingtokensuccess|';
        }
        $ret .= 'apikey:apikeysuccess|';
        $ret .= 'encryption:' . $encryptionstring;

        $ret .= ('decryptiontest:');
        $decrypt = Komfortkasse::kkdecrypt($crypttest, Komfortkasse_Config::getConfig(Komfortkasse_Config::encryption));
        if ($decrypt === 'Can you hear me?') {
            $ret .= ('ok');
        } else {
            $ret .= (Komfortkasse::kkcrypterror());
        }

        $ret .= ('|encryptiontest:');
        $encrypt = Komfortkasse::kkencrypt('Yes, I see you!', Komfortkasse_Config::getConfig(Komfortkasse_Config::encryption));
        if ($encrypt !== false) {
            $ret .= ($encrypt);
        } else {
            $ret .= (Komfortkasse::kkcrypterror());
        }

        return Komfortkasse_Config::output($ret);
    }

 // end init()


    /**
     * Check a call of init without a pairing token: only the stored access code is accepted.
     *
     * @param string $hashed Hashed access code
     *
     * @return string|null error message, null if the call is allowed
     */
    private static function checkInitWithoutToken($hashed)
    {
        if (!Komfortkasse_Config::hasAccessCode()) {
            return 'Pairing token missing!';
        }

        // The code of a single store view must not replace a different one in the default scope.
        $current = Komfortkasse_Config::getConfig(Komfortkasse_Config::accesscode);
        if (!Komfortkasse_Config::hasValue($current) || !Komfortkasse_Config::hashEquals($current, $hashed) || Komfortkasse_Config::hasOtherDefaultAccessCode($hashed)) {
            return 'Access Code already set!';
        }

        return null;

    }

 // end checkInitWithoutToken()


    /**
     * Update orders.
     *
     * @return void
     */
    public static function updateorders()
    {
        return Komfortkasse::update(false);

    }

 // end updateorders()


    /**
     * Update refunds.
     *
     * @return void
     */
    public static function updaterefunds()
    {
        return Komfortkasse::update(true);

    }

 // end updaterefunds()


    /**
     * Update refunds or order.
     *
     * @param bool $refunds if refunds should be updated.
     *
     * @return void
     */
    public static function update($refunds)
    {
        if (!Komfortkasse_Config::getConfig(Komfortkasse_Config::activate_update)) {
            return;
        }

        if (Komfortkasse::check() === false) {
            return;
        }

        $param = Komfortkasse_Config::getRequestParameter('o');
        $param = Komfortkasse::kkdecrypt($param);

        if ($refunds === false) {
            $openids = Komfortkasse_Order::getOpenIDs();
        }

        $o = '';
        $lines = explode("\n", $param);

        foreach ($lines as $line) {
            $col = explode(';', $line);

            $count = Komfortkasse::mycount($col);
            $id = trim($col [0]);
            if ($count > 1) {
                $status = trim($col [1]);
            } else {
                $status = null;
            }

            if ($count > 2) {
                $callbackid = trim($col [2]);
            } else {
                $callbackid = null;
            }

            if (empty($id) === true || empty($status) === true) {
                continue;
            }

            if ($refunds === true) {
                Komfortkasse_Order::updateRefund($id, $status, $callbackid);
            } else {

                $order = Komfortkasse_Order::getOrder($id);
                if (!$order || $id != $order ['number']) {
                    continue;
                }

                $newstatus = Komfortkasse::getNewStatus($status, $order);
                if (empty($newstatus) === true) {
                    if ($status == 'PAID' && method_exists('Komfortkasse_Order', 'setPaid')) {
                        Komfortkasse_Order::setPaid($order, $callbackid);
                        $o = $o . Komfortkasse::kk_csv($id);
                    }
                    continue;
                }

                // only update if order status update is necessary (dont update if order has been updated manually)
                if ($order['status'] == $newstatus) {
                    $o = $o . Komfortkasse::kk_csv($id);
                    continue;
                }

                // dont update if order is no longer relevant (will be marked as DISAPPEARED later on)
                $updateOk = in_array($order ['number'], $openids);
                if ($updateOk === false) {
                    // setting from CANCELLED to PAID is allowed if not open
                    if ($status == 'PAID' && $order['status'] == Komfortkasse::getNewStatus('CANCELLED', $order))
                        $updateOk = true;
                }
                if ($updateOk === false)
                    continue;

                Komfortkasse_Order::updateOrder($order, $newstatus, $callbackid);
            }

            $o = $o . Komfortkasse::kk_csv($id);
        } // end foreach

        $cry = Komfortkasse::kkencrypt($o);
        if ($cry === false) {
            return Komfortkasse_Config::output(Komfortkasse::kkcrypterror());
        } else {
            return Komfortkasse_Config::output($cry);
        }

    }

 // end update()

    private static function isOpen($order)
    {
        $status = '';
        switch ($order ['type']) {
            case 'PREPAYMENT' :
                $status = Komfortkasse_Config::getConfig(Komfortkasse_Config::status_open, $order);
                break;
            case 'INVOICE' :
                $status = Komfortkasse_Config::getConfig(Komfortkasse_Config::status_open_invoice, $order);
                break;
            case 'COD' :
                $status = Komfortkasse_Config::getConfig(Komfortkasse_Config::status_open_cod, $order);
                break;
            default:
                return false;
        }

        return in_array($order['status'], explode(',', trim(str_replace('"', '', $status))));
    }

    /**
     * Notify order.
     *
     * @param unknown $id Order ID
     *
     * @return void
     */
    public static function notifyorder($id)
    {
        Komfortkasse_Config::log('notifyorder BEGIN');
        if (!Komfortkasse_Config::getConfig(Komfortkasse_Config::activate_export)) {
            Komfortkasse_Config::log('notifyorder END: global config not active');
            return;
        }

        $order = Komfortkasse_Order::getOrder($id);
        if (!$order) {
            return;
        }
        $order['type'] = self::getOrderType($order);
        if (!$order['type'])
            return;
        if (!Komfortkasse_Config::getConfig(Komfortkasse_Config::activate_export, $order)) {
            Komfortkasse_Config::log('notifyorder END: order config not active');
            return;
        }
        $hash = Komfortkasse_Config::getConfig(Komfortkasse_Config::accesscode, $order);
        $apikey = Komfortkasse_Config::getConfig(Komfortkasse_Config::apikey, $order);
        if (!Komfortkasse_Config::hasValue($hash) || !Komfortkasse_Config::hasValue($apikey)) {
            Komfortkasse_Config::log('notifyorder END: shop not connected');
            return;
        }
        // See if order is relevant.
        if (!self::isOpen($order)) {
            Komfortkasse_Config::log('notifyorder END: order not open (1)');
            return;
        }
        if (method_exists ('Komfortkasse_Order', 'isOpen') && !Komfortkasse_Order::isOpen($order)) {
            Komfortkasse_Config::log('notifyorder END: order not open (2)');
            return;
        }

        // Without the https stream wrapper (no openssl extension) skip the notification
        // instead of falling back to plain HTTP; Komfortkasse still picks the order up
        // on its regular sync.
        if (!in_array('https', stream_get_wrappers())) {
            Komfortkasse_Config::log('notifyorder END: no https stream wrapper');
            return;
        }

        $queryRaw = http_build_query($order);

        $queryEnc = Komfortkasse::kkencrypt($queryRaw);
        if (!is_string($queryEnc) || $queryEnc === '') {
            // never send the API key and the access code hash without data
            Komfortkasse_Config::log('notifyorder END: encryption failed');
            return;
        }

        $query = http_build_query(array ('q' => $queryEnc,'hash' => $hash,'key' => $apikey
        ));

        // no redirects: a 307/308 would resend the POST body (incl. API key) elsewhere
        $contextData = array ('method' => 'POST','timeout' => 2,'follow_location' => 0,'header' => "Connection: close\r\nContent-Type: application/x-www-form-urlencoded\r\n" . 'Content-Length: ' . strlen($query) . "\r\n",'content' => $query
        );

        $sslData = array ('verify_peer' => true,'verify_peer_name' => true,'peer_name' => 'ssl.komfortkasse.eu'
        );

        $context = stream_context_create(array ('http' => $contextData,'ssl' => $sslData
        ));

        $result = @file_get_contents('https://ssl.komfortkasse.eu/api/shop/neworder.jsf', false, $context);
        Komfortkasse_Config::log('notifyorder END: ' . ($result === false ? 'request failed' : 'sent'));
    }

 // end notifyorder()


    /**
     * Info.
     *
     * @return void
     */
    public static function info()
    {
        if (Komfortkasse::check() === false) {
            return;
        }

        $version = Komfortkasse_Config::getVersion();

        $o = '';
        $o = $o . Komfortkasse::kk_csv($version);
        $o = $o . Komfortkasse::kk_csv(Komfortkasse::PLUGIN_VER);

        $cry = Komfortkasse::kkencrypt($o);
        if ($cry === false) {
            return Komfortkasse_Config::output(Komfortkasse::kkcrypterror());
        } else {
            return Komfortkasse_Config::output($cry);
        }

    }

 // end info()


    /**
     * Retrieve new status.
     *
     * @param unknown $status Status
     *
     * @return mixed
     */
    protected static function getNewStatus($status, $order)
    {

        $orderType = self::getOrderType($order);

        switch ($orderType) {
            case 'PREPAYMENT' :
                switch ($status) {
                    case 'PAID' :
                        return Komfortkasse_Config::getConfig(Komfortkasse_Config::status_paid, $order);
                    case 'CANCELLED' :
                        return Komfortkasse_Config::getConfig(Komfortkasse_Config::status_cancelled, $order);
                }
                return null;
            case 'INVOICE' :
                switch ($status) {
                    case 'PAID' :
                        return Komfortkasse_Config::getConfig(Komfortkasse_Config::status_paid_invoice, $order);
                    case 'CANCELLED' :
                        return Komfortkasse_Config::getConfig(Komfortkasse_Config::status_cancelled_invoice, $order);
                }
                return null;
            case 'COD' :
                switch ($status) {
                    case 'PAID' :
                        return Komfortkasse_Config::getConfig(Komfortkasse_Config::status_paid_cod, $order);
                    case 'CANCELLED' :
                        return Komfortkasse_Config::getConfig(Komfortkasse_Config::status_cancelled_cod, $order);
                }
                return null;
        }

    }

 // end getNewStatus()


    /**
     * Check.
     *
     * @return boolean
     */
    public static function check()
    {
        $ac = Komfortkasse_Config::getRequestParameter('accesscode');
        $stored = (string) Komfortkasse_Config::getConfig(Komfortkasse_Config::accesscode);

        if (!$ac || $stored === '') {
            return false;
        }
        return Komfortkasse_Config::hashEquals($stored, call_user_func('md5', $ac));

    }

 // end check()


    /**
     * Encrypt.
     *
     * @param string $s String to encrypt
     * @param string $encryption encryption method
     * @param string $keystring key string
     *
     * @return mixed
     *
     */
    protected static function kkencrypt($s, $encryption = null, $keystring = null)
    {
        if (!$encryption) {
            $encryption = Komfortkasse_Config::getConfig(Komfortkasse_Config::encryption);
        }
        if (!$keystring) {
            $keystring = Komfortkasse_Config::getConfig(Komfortkasse_Config::publickey);
        }
        if ($s === '') {
            return '';
        }

        switch ($encryption) {
            case 'openssl' :
                return Komfortkasse::kkencrypt_openssl($s, $keystring);
            case 'base64' :
                return Komfortkasse::kkencrypt_base64($s);
        }

    }

 // end kkencrypt()


    /**
     * Decrypt.
     *
     *
     * @param string $s String to decrypt
     * @param string $encryption encryption method
     * @param string $keystring key string
     *
     * @return Ambigous <boolean, string>|string
     */
    public static function kkdecrypt($s, $encryption = null, $keystring = null)
    {
        if (!$encryption) {
            $encryption = Komfortkasse_Config::getConfig(Komfortkasse_Config::encryption);
        }
        if (!$keystring) {
            $keystring = Komfortkasse_Config::getConfig(Komfortkasse_Config::privatekey);
        }
        if ($s === '') {
            return '';
        }

        switch ($encryption) {
            case 'openssl' :
                return Komfortkasse::kkdecrypt_openssl($s, $keystring);
            case 'base64' :
                return Komfortkasse::kkdecrypt_base64($s);
        }

    }

 // end kkdecrypt()


    /**
     * Show encryption/decryption error.
     *
     * @param string $encryption encryption method
     *
     * @return mixed
     */
    protected static function kkcrypterror($encryption = null)
    {
        if (!$encryption) {
            $encryption = Komfortkasse_Config::getConfig(Komfortkasse_Config::encryption);
        }

        switch ($encryption) {
            case 'openssl' :
                return str_replace(':', ';', openssl_error_string());
        }

    }

 // end kkcrypterror()


    /**
     * Encrypt with base 64.
     *
     * @param string $s String to encrypt
     *
     * @return string decrypted string
     */
    protected static function kkencrypt_base64($s)
    {
        return Komfortkasse::mybase64_encode($s);

    }

 // end kkencrypt_base64()


    /**
     * Decrypt with base 64.
     *
     * @param string $s String to decrypt
     *
     * @return string decrypted string
     */
    protected static function kkdecrypt_base64($s)
    {
        return Komfortkasse::mybase64_decode($s);

    }

 // end kkdecrypt_base64()


    /**
     * Encrypt with open ssl.
     *
     * @param string $s String to encrypt
     * @param string $keystring Key string
     *
     * @return string decrypted string
     */
    protected static function kkencrypt_openssl($s, $keystring)
    {
        $ret = '';

        $pubkey = "-----BEGIN PUBLIC KEY-----\n" . chunk_split($keystring, 64, "\n") . "-----END PUBLIC KEY-----\n";
        $key = openssl_get_publickey($pubkey);
        if ($key === false) {
            return false;
        }

        do {
            $current = substr($s, 0, Komfortkasse::MAXLEN_SSL);
            $s = substr($s, Komfortkasse::MAXLEN_SSL);
            if (openssl_public_encrypt($current, $encrypted, $key) === false) {
                return false;
            }

            $ret = $ret . "\n" . Komfortkasse::mybase64_encode($encrypted);
        } while ($s);

        // PHP 8 frees the key itself, the function is deprecated there
        if (PHP_VERSION_ID < 80000) {
            openssl_free_key($key);
        }
        return $ret;

    }

 // end kkencrypt_openssl()


    /**
     * Decrypt with open ssl.
     *
     * @param string $s String to decrypt
     * @param string $keystring Key string
     *
     * @return string decrypted string
     */
    protected static function kkdecrypt_openssl($s, $keystring)
    {
        $ret = '';

        $privkey = "-----BEGIN RSA PRIVATE KEY-----\n" . chunk_split($keystring, 64, "\n") . "-----END RSA PRIVATE KEY-----\n";
        $key = openssl_get_privatekey($privkey);
        if ($key === false) {
            return false;
        }

        $parts = explode("\n", $s);
        foreach ($parts as $part) {
            if ($part) {
                if (openssl_private_decrypt(Komfortkasse::mybase64_decode($part), $decrypted, $key) === false) {
                    return false;
                }
                $ret = $ret . $decrypted;
            }
        }

        // PHP 8 frees the key itself, the function is deprecated there
        if (PHP_VERSION_ID < 80000) {
            openssl_free_key($key);
        }
        return $ret;

    }

 // end kkdecrypt_openssl()


    /**
     * Output CSV.
     *
     * @param string $s String to output
     *
     * @return string CSV
     */
    protected static function kk_csv($s)
    {
        return '"' . str_replace('"', '', str_replace(';', ',', Komfortkasse::myutf8_encode($s))) . '";';

    }

 // end kk_csv()


    /**
     * Convert to UTF-8 (utf8_encode() is deprecated as of PHP 8.2). Strings that already are
     * valid UTF-8 stay as they are; anything else is treated as ISO-8859-1.
     *
     * @param string $s string
     *
     * @return string
     */
    public static function myutf8_encode($s)
    {
        if ($s === null || $s === '') {
            return $s;
        }
        $s = (string) $s;
        if (function_exists('mb_check_encoding') && mb_check_encoding($s, 'UTF-8')) {
            return $s;
        }
        if (function_exists('mb_convert_encoding')) {
            return mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1');
        }
        return utf8_encode($s);
    }

 // end myutf8_encode()


    /**
     * Count
     *
     * @param array $array Arrays
     *
     * @return int count
     */
    protected static function mycount($array)
    {
        return count($array);

    }

 // end mycount()
    protected static function mybase64_decode($s)
    {
        return base64_decode($s);

    }

 // end mybase64_decode()
    protected static function mybase64_encode($s)
    {
        return base64_encode($s);

    }

 // end mybase64_encode()

    public static function getOrderType($order) {
        $payment_method = $order['payment_method'];
        $paycodes = preg_split('/,/', trim(str_replace('"','',Komfortkasse_Config::getConfig(Komfortkasse_Config::payment_methods, $order))));
        if (in_array($payment_method, $paycodes))
            return 'PREPAYMENT';
        $paycodes = preg_split('/,/', trim(str_replace('"','',Komfortkasse_Config::getConfig(Komfortkasse_Config::payment_methods_invoice, $order))));
        if (in_array($payment_method, $paycodes))
            return 'INVOICE';
        $paycodes = preg_split('/,/', trim(str_replace('"','',Komfortkasse_Config::getConfig(Komfortkasse_Config::payment_methods_cod, $order))));
        if (in_array($payment_method, $paycodes))
            return 'COD';
        return '';
    }

    public static function readinvoicepdf() {
        Komfortkasse_Order::getInvoicePdfPrepare();

        if (!Komfortkasse_Config::getConfig(Komfortkasse_Config::activate_export)) {
            return;
        }

        if (Komfortkasse::check() === false) {
            return;
        }

        $invoiceNumber = Komfortkasse_Config::getRequestParameter('o');
        $invoiceNumber = Komfortkasse::kkdecrypt($invoiceNumber);
        $orderNumber = Komfortkasse_Config::getRequestParameter('order_id');
        $orderNumber = Komfortkasse::kkdecrypt($orderNumber);

        return Komfortkasse_Order::getInvoicePdf($invoiceNumber, $orderNumber);

    }

    public static function readconfig()
    {
        // no access code needed: only the non-confidential Komfortkasse settings can be read
        $allowed = array (Komfortkasse_Config::activate_export,Komfortkasse_Config::activate_update,Komfortkasse_Config::payment_methods,Komfortkasse_Config::status_open,Komfortkasse_Config::status_paid,Komfortkasse_Config::status_cancelled,Komfortkasse_Config::payment_methods_invoice,Komfortkasse_Config::status_open_invoice,Komfortkasse_Config::status_paid_invoice,Komfortkasse_Config::status_cancelled_invoice,Komfortkasse_Config::payment_methods_cod,Komfortkasse_Config::status_open_cod,Komfortkasse_Config::status_paid_cod,Komfortkasse_Config::status_cancelled_cod,Komfortkasse_Config::encryption
        );
        $key = Komfortkasse_Config::getRequestParameter('confkey');
        if (!in_array($key, $allowed, true)) {
            return null;
        }

        $storeid = Komfortkasse_Config::getRequestParameter('storeid');

        $order = null;
        if ($storeid)
            $order ['store_id'] = (int) $storeid;

        return Komfortkasse_Config::output(Komfortkasse_Config::getConfig($key, $order));
    }

}
