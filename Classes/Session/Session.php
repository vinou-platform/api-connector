<?php
namespace Vinou\ApiConnector\Session;

use \Vinou\ApiConnector\Session\TYPO3Session;
use \Vinou\ApiConnector\Tools\Converter;
use \Vinou\ApiConnector\Tools\Helper;
use \Vinou\ApiConnector\Tools\VarDir;
use \Jaybizzle\CrawlerDetect\CrawlerDetect;

/**
* Session
*/

class Session {

    /** Days a session is kept without being used. */
    const DEFAULT_DAYS = 7;

    /** @var bool true if this request runs without a stored session (crawlers, monitoring) */
    private static $volatile = false;

    public function __construct() {
        self::checkTempFolder();
        self::start();
    }


    //this method should be called at the start of the program
    public static function start() {
        ob_start();

        // Crawlers and monitoring never come back with a cookie. Give them a session for this
        // request only, so every hit does not leave a file behind.
        if (self::isAnonymousClient()) {
            self::$volatile = true;
            $_SESSION = [];
        }
        else
            session_start();

        // DETECT IF SESSION EXISTS
        if (!isset($_SESSION['id'])) {
            $_SESSION['id'] = Converter::generateRandomString();
            self::setValue('start',date('d.m.Y h:i:s'));
        }
    }

    public static function checkTempFolder($parent = null) {
        $legacyDir = VarDir::legacyPath('tmp');
        $previousDir = dirname(rtrim(Helper::getNormDocRoot(), '/')) . '/tmp';

        // Session files contain the API token, so they must never be served by the webserver.
        // Order: explicit parent, VINOU_SESSION_DIR, var/sessions next to the document root.
        // Last resort where nothing outside the document root is writable: <docroot>/tmp,
        // protected by .htaccess.
        $tmpDir = null;
        if (!is_null($parent))
            $tmpDir = self::prepareSessionDir(rtrim($parent, '/') . '/tmp');
        elseif (defined('VINOU_SESSION_DIR'))
            $tmpDir = self::prepareSessionDir(rtrim(VINOU_SESSION_DIR, '/'));

        // Nested layouts have no project directory above the document root, so there is no
        // var/. Keep the location of 3.5.4 there (<parent>/tmp) before falling back further.
        if (is_null($tmpDir) && is_null(VarDir::base()))
            $tmpDir = self::prepareSessionDir($previousDir);

        if (is_null($tmpDir)) {
            $tmpDir = rtrim(VarDir::path('sessions', 'tmp'), '/');

            // Take over the sessions of earlier versions (<docroot>/tmp, <project>/tmp).
            foreach ([$legacyDir, $previousDir] as $oldDir)
                VarDir::migrate($oldDir, 'sessions', '/^sess_[A-Za-z0-9,-]+$/');
        }

        if ($tmpDir !== $legacyDir && @is_dir($legacyDir))
            VarDir::protect($legacyDir);

        session_save_path($tmpDir);

        // Sessions are removed by age in cleanup(), independent of the server's PHP defaults.
        ini_set('session.gc_probability', 0);
        ini_set('session.gc_maxlifetime', (string)(self::DEFAULT_DAYS * 86400));
    }

    /**
     * Deletes session files that have not been used for the given number of days.
     * Runs at most once per hour.
     *
     * @param int|null $days null uses the default, 0 disables the cleanup
     */
    public static function cleanup($days = null) {
        if (self::detectEnvironment() === 'TYPO3')
            return;

        $days = is_null($days) ? self::DEFAULT_DAYS : (int)$days;
        $dir = session_save_path();
        if ($days <= 0 || !$dir || !VarDir::due('sessions', 3600))
            return;

        VarDir::purge($dir, $days);
    }

    /**
     * Creates the session directory if needed and denies web access to it.
     *
     * @param string $dir absolute path
     * @return string|null the directory, null if it is not usable
     */
    private static function prepareSessionDir($dir) {
        if (!@is_dir($dir) && !@mkdir($dir, 0700, true))
            return null;

        if (!@is_writable($dir))
            return null;

        VarDir::protect($dir);
        return $dir;
    }

    /**
     * @return bool true if this request has no stored session
     */
    public static function isVolatile() {
        return self::$volatile;
    }

    /**
     * Crawler or monitoring request without a session cookie.
     */
    private static function isAnonymousClient() {
        if (php_sapi_name() === 'cli' || isset($_COOKIE[session_name()]))
            return false;

        $userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? $_SERVER['HTTP_USER_AGENT'] : '';
        if ($userAgent === '' || stripos($userAgent, 'VinouStatus/') === 0)
            return true;

        return (new CrawlerDetect)->isCrawler($userAgent);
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