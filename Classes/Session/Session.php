<?php
namespace Vinou\ApiConnector\Session;

use \Vinou\ApiConnector\Session\TYPO3Session;
use \Vinou\ApiConnector\Tools\Converter;
use \Vinou\ApiConnector\Tools\Helper;

/**
* Session
*/

class Session {

    public function __construct() {
        self::checkTempFolder();
        self::start();
    }


    //this method should be called at the start of the program
    public static function start() {
        ob_start();
        session_start();

        // DETECT IF SESSION EXISTS
        if (!isset($_SESSION['id'])) {
            $_SESSION['id'] = Converter::generateRandomString();
            self::setValue('start',date('d.m.Y h:i:s'));
        }
    }

    public static function checkTempFolder($parent = null) {
        $docRoot = rtrim(Helper::getNormDocRoot(), '/');
        $legacyDir = $docRoot . '/tmp';

        // Session files contain the API token, so they must never be served by the webserver.
        // Order: explicit parent, VINOU_SESSION_DIR, one level above the document root.
        if (!is_null($parent))
            $candidates = [rtrim($parent, '/') . '/tmp'];
        elseif (defined('VINOU_SESSION_DIR'))
            $candidates = [rtrim(VINOU_SESSION_DIR, '/')];
        else
            $candidates = [dirname($docRoot) . '/tmp'];

        // Last resort for hosts where nothing above the document root is writable
        // (e.g. open_basedir): stay inside the document root, protected by .htaccess.
        $candidates[] = $legacyDir;

        $tmpDir = $legacyDir;
        foreach ($candidates as $candidate) {
            if (self::prepareSessionDir($candidate)) {
                $tmpDir = $candidate;
                break;
            }
        }

        // Session files of earlier versions may still be inside the document root.
        if ($tmpDir !== $legacyDir && @is_dir($legacyDir))
            self::protectDir($legacyDir);

        session_save_path($tmpDir);
        // !IMPORTANT ON IONOS ENVIRONMENT TO ENABLE AUTODELETE SESSION FILES
        ini_set('session.gc_probability', 1);
    }

    /**
     * Creates the session directory if needed and denies web access to it.
     *
     * @param string $dir absolute path
     * @return boolean true if the directory exists and is writable
     */
    private static function prepareSessionDir($dir) {
        if (!@is_dir($dir) && !@mkdir($dir, 0700, true))
            return false;

        if (!@is_writable($dir))
            return false;

        self::protectDir($dir);
        return true;
    }

    /**
     * Writes a .htaccess that denies all web access (Apache 2.2 and 2.4).
     *
     * @param string $dir absolute path
     */
    private static function protectDir($dir) {
        $file = rtrim($dir, '/') . '/.htaccess';
        if (@is_file($file))
            return;

        $rules = "<IfModule mod_authz_core.c>\n"
            . "  Require all denied\n"
            . "</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\n"
            . "  Order deny,allow\n"
            . "  Deny from all\n"
            . "</IfModule>\n";

        if (@file_put_contents($file, $rules) !== false)
            @chmod($file, 0644);
    }

    public static function setValue($key,$value) {

        switch (self::detectEnvironment()) {

            case 'TYPO3':
                return TYPO3Session::writeSessionData($key,$value);

            default:
                $_SESSION[$key] = $value;
        }
        return true;
    }

    public static function getValue($key) {
        switch (self::detectEnvironment()) {

            case 'TYPO3':
                return TYPO3Session::readSessionData($key);

            default:
                if (isset($_SESSION[$key]))
                    return $_SESSION[$key];
        }
        return false;
    }

    public static function deleteValue($key) {

        switch (self::detectEnvironment()) {

            case 'TYPO3':
                TYPO3Session::removeSessionData($key);
                break;

            default:
                if (isset($_SESSION[$key]))
                    unset($_SESSION[$key]);
        }
        return true;
    }

    public static function detectEnvironment() {
        if (defined('VINOU_MODE') && in_array(VINOU_MODE, ['Ajax', 'cli']))
            return 'PHP-Ajax';

        if (defined('TYPO3_MODE'))
            return 'TYPO3';

        return 'PHP';
    }

    public static function is_session_started() {
        if ( php_sapi_name() !== 'cli' ) {
            if ( version_compare(phpversion(), '5.4.0', '>=') ) {
                return session_status() === PHP_SESSION_ACTIVE ? TRUE : FALSE;
            } else {
                return session_id() === '' ? FALSE : TRUE;
            }
        }
        return FALSE;
    }

}