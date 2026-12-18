# Vinou API Connector

The Vinou API Connector is a PHP library that provides the stable functions and utilities that are enabled within the Vinou-Service-API and the Vinou-Public-API. 

### Table of contents

- [Installation](#installation)
- [Usage Example](#usage-example)
	1. [Basic Instantiation](#1-basic-instantiation)
	2. [Instantiation with settings (recommended)](#2-instantiation-with-settings-recommended)
	3. [Improve session handling](#3-improve-session-handling)
	4. [Example function call](#4-example-function-call)
	5. [Prepare Ajax connection](#5-prepare-ajax-connection-content-of-ajaxphp-eg-called-via-httpsyourdomaincomajaxphp)
- [Constants](#constants)
- [Classlist](#classlist)
- [Provider](#provider)


## Installation

```bash
composer install vinou/api-connector
```

## Usage Example

### 1. Basic instantiation

```php
$api = new \Vinou\ApiConnector\Api (
        TOKEN_FOR_INSTANCE,
        AUTHID_FOR_VINOU_CUSTOMER	
      );
```
### 2. Instantiation with settings (recommended)

At first use constants to define path to config.yml
```php
define(VINOU_CONFIG_DIR, '/Path/to/settings.yml');
```

The settings.yml looks like (Be careful keys are case sensitive)
```yaml
vinou:
    token: TOKEN_FOR_INSTANCE
    authid: AUTHID_FOR_VINOU_CUSTOMER
```
than you can instantiate without piping the variables to the API-Object

```php
$api = new \Vinou\ApiConnector\Api();
```

### 3. Improve session handling

By default the generated login token is stored to session. If you want to configure some additional api parameters or if you have some login issues it is better to instantiate a specific Vinou-Session before.
```php
$session = new \Vinou\ApiConnector\Session\Session ();
$session::setValue('language','de');
```
___This session handling is able to detect a TYPO3 session___

Session files contain the API login token and must not be reachable via HTTP. Since 3.6.0 all runtime data lives in a `var` directory **next to** the document root, see [Runtime data](#runtime-data). Sessions that are not used for 7 days are deleted. Crawlers and monitoring requests get a session for the single request only, nothing is stored for them.


### 4. Example function call
```php	
// returns all public wines of your Vinou-Office Account as php array
$api->getWinesAll()
```

### 5. Prepare Ajax connection (content of ajax.php e.g. called via https://your.domain.com/ajax.php)
```php
<?php
        require_once __DIR__ . '/../vendor/autoload.php';

        define('VINOU_ROOT', realpath('./'));
        define('VINOU_MODE', 'Ajax');
        define('VINOU_CONFIG_DIR', '../config/');

        header('Cache-Control: no-cache, must-revalidate');
        header('Content-type: application/json');

        // INIT SESSION BEFORE ALL THE OTHER STUFF STARTS
        $session = new \Vinou\ApiConnector\Session\Session ();
        $session::setValue('language','de');

        $ajax = new \Vinou\ApiConnector\Ajax ();
        $ajax->run();
?>
```


## Constants

Main options are set by constants. The following constants are avaiable.

|Constant             |Default              |Options              |Description          |
|:--------------------|:--------------------|:--------------------|:--------------------|
|`VINOU_ROOT`        |[DOCROOT]|`/Path/to/application/dir`|Improvement settings for some older environments if document root is not correctly set via server variable|
|`VINOU_CONFIG_DIR`  |not set|`/Path/to/settings.yml`|If set use configuration via settings.yml]
|`VINOU_VAR_DIR`     |[VINOU_ROOT]/../var|`/Path/to/var/dir`|Directory for runtime data (sessions, logs, orders, translations). Absolute, or relative to `VINOU_ROOT`|
|`VINOU_SESSION_DIR` |[VINOU_VAR_DIR]/sessions|`/Path/to/session/dir`|Absolute path for session files, must be outside the document root|
|`VINOU_LOG_DIR`     |not set|`logs/`|Only if set: log directory relative to `VINOU_ROOT` (behaviour before 3.6.0). Without it logs are written to `[VINOU_VAR_DIR]/logs`|
|`VINOU_LOG_LEVEL`   |ERROR|[Loglevel from monolog](https://github.com/Seldaek/monolog/blob/master/doc/01-usage.md#log-levels)||
|`VINOU_DEBUG`       |false|_Boolean_|If set special breakpoints in sdk are written to logfiles|
|`VINOU_MODE`        |not set|`Shop`|load only objects marked with shop flag in Vinou-Office|
|                    ||`Winelist`|load only objects marked as public in Vinou-Office|
|`VINOU_SOURCE`      |Live|`Live`|Use production API https://api.vinou.de|
|                    ||`Staging`|Use staging API https://api.staging.vinou.de (Ready to use features)|
|                    ||`Dev`|Use development API https://api.developmentvinou.de (All new features up from alpha status)| 

## Runtime data

Since 3.6.0 everything the connector writes at runtime is stored outside the document root:

```
<project>/
├── config/
├── vendor/
├── var/
│   ├── sessions/       session files
│   ├── logs/           api-connector.log, crawler.log (and the logs of vinou/site-builder)
│   └── translations/   local copy of translate.vinou.de
└── public/             document root (VINOU_ROOT)
```

- `<project>` is the parent of the document root. It is only used if it contains `vendor/` or `config/`; set `VINOU_VAR_DIR` for other layouts.
- Files of earlier versions (`VINOU_ROOT/tmp`, `VINOU_ROOT/../tmp`, `VINOU_ROOT/logs`) are moved on the first request and the old directories are removed.
- If no directory outside the document root is usable (e.g. `open_basedir`), the old locations inside the document root are kept and protected by `.htaccess`. On webservers that ignore `.htaccess` (e.g. nginx) block them in the server configuration.
- Exclude `var/` from deployments that delete files on the target.

Retention and the translation service can be changed in the `system` block of `settings.yml`:

```yaml
system:
  logDays: 30          # delete log files after 30 days, 0 keeps them
  sessionDays: 7       # delete sessions not used for 7 days, 0 keeps them
  translationSources: ['https://translate.vinou.de', 'https://api.vinou.de/localization']   # asked in this order
  translationTtl: 3600 # seconds between two checks for changed texts
```

Texts are read from a local copy in `var/translations`; `vinou/translations` itself contains no texts. When the copy is due the connector asks [translate.vinou.de](https://translate.vinou.de) and, if that fails, the Vinou API. If neither answers the last copy is used. To fetch the texts in a deployment before the page cache is cleared, run `php vendor/bin/translations-pull` in the project root (as composer command: `"scripts": { "translations:fetch": "translations-pull" }`).

Tests (no dependencies): `php tests/run.php` and `php tests/cache.php`.

## Classlist

|Class                |Description          |
|:--------------------|:--------------------|
|\Vinou\ApiConnector\Api|Main API SDK class|
|\Vinou\ApiConnector\PublicApi|API SDK for small public API|
|\Vinou\ApiConnector\Ajax|Class to handle local json ajax requests to API|
|\Vinou\ApiConnector\FileHandler\Images|File handling to store and cache api images in local application|
|\Vinou\ApiConnector\FileHandler\Pdf|File handling to store and cache api PDFs in local application|
|\Vinou\ApiConnector\Session\Session|Main session class to instantiate, get, set and delete session variables|
|\Vinou\ApiConnector\Session\TYPO3Session|Class that is used to use TYPO3 sesions|
|\Vinou\ApiConnector\Tools\Helper|Some static helper functions e.g. get api urls depending on environment|
|\Vinou\ApiConnector\Tools\Redirect|Helper class to do internal and external redirects|

## Provider

This Library is developed by the Vinou GmbH.

![](http://static.vinou.io/brand/logo/red.svg)

Vinou GmbH<br> 
Justus-von-Liebig-Straße 9e<br>
55232 Alzey<br>
E-Mail: [kontakt@vinou.de](mailto:kontakt@vinou.de)<br>
Phone: [+49 6131 6245390](tel:+4961316245390)
