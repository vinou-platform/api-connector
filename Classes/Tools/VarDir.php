<?php
namespace Vinou\ApiConnector\Tools;

/**
 * Resolves the directories for runtime data (sessions, logs, orders, translations …).
 *
 * Runtime data must not be served by the webserver. It lives in a "var" directory next to
 * the document root:
 *
 *   <project>/var/<name>/        default, <project> is the parent of the document root
 *   VINOU_VAR_DIR/<name>/        if the constant is defined (absolute, or relative to the document root)
 *
 * Where nothing outside the document root is usable (open_basedir, nested hosting layouts)
 * the directory stays inside the document root and is protected by a .htaccess file. Every
 * consumer names that legacy location itself, so existing installations keep working.
 */
class VarDir {

    const LOCATION_VAR = 'var';
    const LOCATION_DOCROOT = 'docroot';

    /** @var array<string, array{path: string, location: string}> */
    private static $resolved = [];

    /**
     * Absolute path of a runtime directory, with trailing slash. The directory exists afterwards.
     *
     * @param string      $name   directory below var/, e.g. "logs"
     * @param string|null $legacy location inside the document root used as fallback, e.g. "logs" or "Orders"
     * @return string
     */
    public static function path($name, $legacy = null) {
        if (isset(self::$resolved[$name]))
            return self::$resolved[$name]['path'];

        $base = self::base();
        $location = self::LOCATION_VAR;
        $dir = $base === null ? null : $base . '/' . $name;

        if ($dir === null || !self::prepare($dir)) {
            $location = self::LOCATION_DOCROOT;
            $dir = self::legacyPath(is_null($legacy) ? $name : $legacy);
            self::prepare($dir);
        }

        // Defence in depth: harmless outside the document root, required if var/ was placed inside.
        if ($base !== null && $location === self::LOCATION_VAR)
            self::protect($base);

        self::$resolved[$name] = ['path' => $dir . '/', 'location' => $location];
        return $dir . '/';
    }

    /**
     * Whether a runtime directory lives in var/ or had to stay inside the document root.
     *
     * @param string $name
     * @return string|null LOCATION_VAR, LOCATION_DOCROOT or null if not resolved yet
     */
    public static function location($name) {
        return isset(self::$resolved[$name]) ? self::$resolved[$name]['location'] : null;
    }

    /**
     * Absolute path of a directory inside the document root, without trailing slash.
     *
     * @param string $relative
     * @return string
     */
    public static function legacyPath($relative) {
        return self::docRoot() . '/' . trim($relative, '/');
    }

    /**
     * The var directory itself, without trailing slash. Null if there is no safe place for it.
     *
     * @return string|null
     */
    public static function base() {
        $docRoot = self::docRoot();

        if (defined('VINOU_VAR_DIR')) {
            $dir = rtrim(VINOU_VAR_DIR, '/');
            return substr($dir, 0, 1) === '/' ? $dir : $docRoot . '/' . $dir;
        }

        // Only use the parent if it is the project directory. With nested layouts the parent
        // belongs to the hosting account and may be shared with other sites.
        $parent = dirname($docRoot);
        if ($parent === $docRoot || $parent === '/' || $parent === '.')
            return null;

        if (!@is_dir($parent . '/vendor') && !@is_dir($parent . '/config'))
            return null;

        return $parent . '/var';
    }

    /**
     * Moves the content of an old directory into its new place and removes the old one.
     * Does nothing unless the target lives in var/. Existing target files are kept.
     *
     * @param string      $legacyDir absolute path of the old directory
     * @param string      $name      runtime directory name as used for path()
     * @param string|null $pattern   regular expression a file name must match to be moved
     * @return int number of moved files
     */
    public static function migrate($legacyDir, $name, $pattern = null) {
        $legacyDir = rtrim($legacyDir, '/');
        if (self::location($name) !== self::LOCATION_VAR || !@is_dir($legacyDir))
            return 0;

        $target = rtrim(self::$resolved[$name]['path'], '/');
        if (realpath($legacyDir) === realpath($target))
            return 0;

        $moved = self::moveTree($legacyDir, $target, $pattern);
        self::removeIfEmpty($legacyDir);
        return $moved;
    }

    /**
     * Deletes files that have not been modified for the given number of days.
     *
     * @param string $dir       absolute path
     * @param int    $days      0 or less disables the cleanup
     * @param bool   $recursive also clean subdirectories and remove the ones left empty
     * @return int number of deleted files
     */
    public static function purge($dir, $days, $recursive = false) {
        $dir = rtrim($dir, '/');
        $days = (int)$days;
        if ($days <= 0 || !@is_dir($dir))
            return 0;

        return self::purgeDir($dir, time() - $days * 86400, $recursive, true);
    }

    /**
     * True at most once per interval, for cleanups that should not run on every request.
     *
     * @param string $task     name of the task
     * @param int    $interval seconds
     * @return bool
     */
    public static function due($task, $interval = 86400) {
        $base = self::base();
        if ($base === null || !@is_dir($base) || !@is_writable($base))
            return mt_rand(1, 100) === 1;

        $marker = $base . '/.' . preg_replace('/[^a-z0-9_-]/i', '', $task) . '.due';
        $last = @filemtime($marker);
        if ($last !== false && time() - $last < $interval)
            return false;

        return @touch($marker);
    }

    /**
     * Location of every runtime directory resolved in this request, for status pages.
     *
     * @return array<string, string>
     */
    public static function status() {
        $status = [];
        foreach (self::$resolved as $name => $entry)
            $status[$name] = $entry['location'];
        return $status;
    }

    /**
     * Writes a .htaccess that denies all web access (Apache 2.2 and 2.4).
     *
     * @param string $dir absolute path
     */
    public static function protect($dir) {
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

    /**
     * Forgets resolved paths, for tests.
     */
    public static function reset() {
        self::$resolved = [];
    }

    private static function docRoot() {
        return rtrim(Helper::getNormDocRoot(), '/');
    }

    private static function prepare($dir) {
        if (!@is_dir($dir) && !@mkdir($dir, 0755, true) && !@is_dir($dir))
            return false;

        if (!@is_writable($dir))
            return false;

        self::protect($dir);
        return true;
    }

    private static function moveTree($from, $to, $pattern) {
        $moved = 0;
        $entries = @scandir($from);
        if ($entries === false)
            return 0;

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === '.htaccess')
                continue;

            $source = $from . '/' . $entry;
            $target = $to . '/' . $entry;

            if (@is_dir($source) && !@is_link($source)) {
                if (!@is_dir($target) && !@mkdir($target, 0755, true) && !@is_dir($target))
                    continue;
                $moved += self::moveTree($source, $target, $pattern);
                self::removeIfEmpty($source);
                continue;
            }

            if (!is_null($pattern) && !preg_match($pattern, $entry))
                continue;

            if (@file_exists($target)) {
                @unlink($source);
                continue;
            }

            if (@rename($source, $target) || (@copy($source, $target) && @unlink($source)))
                $moved++;
        }
        return $moved;
    }

    /**
     * Removes a directory that only holds its .htaccess anymore.
     */
    private static function removeIfEmpty($dir) {
        $entries = @scandir($dir);
        if ($entries === false)
            return;

        if (count(array_diff($entries, ['.', '..', '.htaccess'])) > 0)
            return;

        @unlink($dir . '/.htaccess');
        @rmdir($dir);
    }

    private static function purgeDir($dir, $before, $recursive, $isRoot) {
        $deleted = 0;
        $entries = @scandir($dir);
        if ($entries === false)
            return 0;

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === '.htaccess')
                continue;

            $file = $dir . '/' . $entry;
            if (@is_dir($file) && !@is_link($file)) {
                if ($recursive)
                    $deleted += self::purgeDir($file, $before, true, false);
                continue;
            }

            // Marker files of due() start with a dot and are not runtime data.
            if (substr($entry, 0, 1) === '.')
                continue;

            $modified = @filemtime($file);
            if ($modified !== false && $modified < $before && @unlink($file))
                $deleted++;
        }

        if (!$isRoot)
            self::removeIfEmpty($dir);

        return $deleted;
    }
}
