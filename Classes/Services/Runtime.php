<?php
namespace Vinou\ApiConnector\Services;

use \Vinou\ApiConnector\Session\Session;
use \Vinou\ApiConnector\Tools\VarDir;

/**
 * Housekeeping for the runtime data of an installation: where logs live, how long logs and
 * sessions are kept, and where the translations come from.
 *
 * Defaults can be changed in the "system" block of settings.yml:
 *
 *   system:
 *     logDays: 30                  # 0 keeps log files forever
 *     sessionDays: 7               # 0 keeps session files forever
 *     translationSources: ['https://translate.vinou.de', 'https://api.vinou.de/localization']
 *                                  # asked in this order when the local copy is due
 *     translationTtl: 3600         # seconds between two checks for changed texts
 */
class Runtime {

    const DEFAULTS = [
        'logDays' => 30,
        'sessionDays' => 7,
        'translationSources' => ['https://translate.vinou.de', 'https://api.vinou.de/localization'],
        'translationTtl' => 3600,
    ];

    /** @var string|null */
    private static $logDir = null;

    /** @var bool */
    private static $booted = false;

    /**
     * Absolute log directory with trailing slash.
     *
     * A VINOU_LOG_DIR defined by the project keeps its meaning (relative to the document
     * root). Without it logs are written to var/logs, and the files of earlier versions
     * are moved there from <docroot>/logs.
     *
     * @return string
     */
    public static function logDir() {
        if (!is_null(self::$logDir))
            return self::$logDir;

        if (defined('VINOU_LOG_DIR')) {
            $dir = VarDir::legacyPath(VINOU_LOG_DIR);
            if (!@is_dir($dir))
                @mkdir($dir, 0755, true);
            VarDir::protect($dir);
            return self::$logDir = $dir . '/';
        }

        // Kept for code that reads the constant; it no longer decides where logs are written.
        define('VINOU_LOG_DIR', 'logs/');

        self::$logDir = VarDir::path('logs', 'logs');
        VarDir::migrate(VarDir::legacyPath('logs'), 'logs');
        return self::$logDir;
    }

    /**
     * Runs once per request: cleans up old logs and sessions and connects the translations
     * to the translation service.
     *
     * @param array<string, mixed> $system "system" block of settings.yml
     */
    public static function boot(array $system = []) {
        if (self::$booted)
            return;
        self::$booted = true;

        $settings = self::settings($system);

        if (VarDir::due('logs', 86400))
            VarDir::purge(self::logDir(), $settings['logDays']);

        Session::cleanup($settings['sessionDays']);

        self::bootTranslations($settings);
    }

    /**
     * Effective settings: defaults overlaid by the "system" block.
     *
     * @param array<string, mixed> $system
     * @return array<string, mixed>
     */
    public static function settings(array $system = []) {
        return array_merge(self::DEFAULTS, array_intersect_key($system, self::DEFAULTS));
    }

    /**
     * State of the runtime directories and the translation copy, for status pages.
     *
     * @param string[] $languages
     * @return array<string, mixed>
     */
    public static function status(array $languages = ['de']) {
        $translator = '\Vinou\Translations\Utilities\Translation';
        $service = method_exists($translator, 'getService') ? $translator::getService() : null;

        return [
            'directories' => VarDir::status(),
            'translations' => $service ? $service->status($languages) : null,
        ];
    }

    /**
     * @param array<string, mixed> $settings
     */
    private static function bootTranslations(array $settings) {
        $translator = '\Vinou\Translations\Utilities\Translation';
        if (empty($settings['translationSources']) || !method_exists($translator, 'useService'))
            return;

        $translator::useService([
            'sources' => (array)$settings['translationSources'],
            'cacheDir' => rtrim(VarDir::path('translations', 'Cache/Translations'), '/'),
            'ttl' => (int)$settings['translationTtl'],
            'client' => isset($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : 'api-connector',
        ]);
    }
}
