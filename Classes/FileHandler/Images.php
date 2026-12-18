<?php
namespace Vinou\ApiConnector\FileHandler;

use \Vinou\ApiConnector\Tools\Helper;

/**
* Images
*/

class Images {

	CONST APIURL = 'https://api.vinou.de';

	public static function getExternalImage($url,$targetFile) {
	    $headers[] = 'Accept: image/gif, image/x-bitmap, image/jpeg, image/pjpeg, image/png, application/octet-stream';
	    $headers[] = 'Connection: Keep-Alive';
	    $headers[] = 'Content-type: application/x-www-form-urlencoded;charset=UTF-8';
	    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? 'php';
	    $process = curl_init($url);
	    curl_setopt($process, CURLOPT_HTTPHEADER, $headers);
	    curl_setopt($process, CURLOPT_HEADER, false);
	    curl_setopt($process, CURLOPT_USERAGENT, $user_agent); //check here
	    curl_setopt($process, CURLOPT_TIMEOUT, 30);
	    curl_setopt($process, CURLOPT_RETURNTRANSFER, true);
	    curl_setopt($process, CURLOPT_FOLLOWLOCATION, true);
	    $rawImage = curl_exec($process);
	    $httpStatus = curl_getinfo($process, CURLINFO_HTTP_CODE);
	    curl_close($process);

	    // Only a real image goes into the cache. An error answer (404 "not found", timeout, HTML page)
	    // must not be stored: it would be served as an image until somebody clears the cache.
	    // An image that is already cached stays in place when the download fails.
	    if ($httpStatus >= 200 && $httpStatus < 300 && self::isImageData($rawImage))
	        file_put_contents($targetFile, $rawImage, LOCK_EX);

	    return $httpStatus;
	}

	/**
	 * Checks whether downloaded data is an image the shop can serve.
	 *
	 * @param mixed $data Raw answer of the download.
	 * @return bool
	 */
	public static function isImageData($data): bool {
		if (!is_string($data) || $data === '')
			return false;

		return @getimagesizefromstring($data) !== false;
	}

	public static function storeApiImage($imagesrc, $chstamp = NULL, $localFolder = 'Cache/Images/') {
		$host = parse_url($imagesrc, PHP_URL_HOST);

		// $pureFileName = array_values(array_slice(explode('/',$imagesrc), -1))[0];
		$split = explode('?', basename($imagesrc));
		$pureFileName = $split[0];

		// PREFIX FILENAME IF ATTRIBUTE WAS GIVEN
		if (isset($split[1]) && (is_null($host) || strpos($host, 'instagram') == false))
			$pureFileName = explode('=', $split[1])[1] . '-' . $pureFileName;

		$fileName = self::createOptimalFilename($pureFileName);

		if (substr($localFolder, 0, 1)  === '/')
			$folder = $localFolder;
		else
			$folder = Helper::getNormDocRoot() . $localFolder;

		if (!is_dir($folder))
			mkdir($folder, 0777, true);

		$localFile = $folder . $fileName;
		$extension = pathinfo($pureFileName, PATHINFO_EXTENSION);

		if (is_null($chstamp))
			$chstamp = 'now';

		$changeStamp = strtotime($chstamp);

		$returnArr = [
			'fileName' => $fileName,
			'fileFetched' => FALSE,
			'requestStatus' => 'no request done',
			'absolute' => $localFile,
			'src' => str_replace(Helper::getNormDocRoot(), '/', $localFile),
			'localtime' => is_file($localFile) ? filemtime($localFile) : 0,
			'externaltime' => $changeStamp,
			'recreate' => is_file($localFile) ? $changeStamp > filemtime($localFile) && $chstamp != 'now' : true
		];

		$fileurl = filter_var($imagesrc, FILTER_VALIDATE_URL) ? $imagesrc : Helper::getApiUrl().$imagesrc;
		$fileurl = preg_replace('/\s+/', '%20', $fileurl);

		if (!$returnArr['recreate'])
			return $returnArr;

		if ($extension == 'svg') {
			$returnArr['src'] = $fileurl;
			return $returnArr;
		}

		$returnArr['requestStatus'] = self::getExternalImage($fileurl,$localFile);
		$returnArr['fileFetched'] = TRUE;

		return $returnArr;
	}

	/**
	 * Returns cache metadata for an image without downloading it.
	 *
	 * Computes the expected local file path using the same logic as storeApiImage
	 * and checks whether the file is present and still fresh — without performing
	 * any network request. Use the returned 'recreate' flag to decide whether a
	 * proxy download is needed.
	 *
	 * @param string      $imagesrc    Image path or full URL.
	 * @param string|null $chstamp     Change timestamp for staleness check; null/'now' skips it.
	 * @param string      $localFolder Cache directory (absolute or docroot-relative).
	 * @return array{fileName:string,fileFetched:bool,requestStatus:string,absolute:string,src:string,localtime:int,externaltime:int,recreate:bool}
	 */
	public static function checkCache(string $imagesrc, ?string $chstamp = null, string $localFolder = 'Cache/Images/'): array {
		$host = parse_url($imagesrc, PHP_URL_HOST);
		$split = explode('?', basename($imagesrc));
		$pureFileName = $split[0];
		if (isset($split[1]) && (is_null($host) || strpos($host, 'instagram') === false))
			$pureFileName = explode('=', $split[1])[1] . '-' . $pureFileName;

		$fileName = self::createOptimalFilename($pureFileName);
		$folder   = substr($localFolder, 0, 1) === '/'
			? $localFolder
			: Helper::getNormDocRoot() . $localFolder;

		$localFile   = $folder . $fileName;
		$chstamp     = $chstamp ?? 'now';
		$changeStamp = strtotime($chstamp);

		return [
			'fileName'      => $fileName,
			'fileFetched'   => false,
			'requestStatus' => 'cache check only',
			'absolute'      => $localFile,
			'src'           => str_replace(Helper::getNormDocRoot(), '/', $localFile),
			'localtime'     => is_file($localFile) ? filemtime($localFile) : 0,
			'externaltime'  => $changeStamp,
			'recreate'      => is_file($localFile)
				? ($changeStamp > filemtime($localFile) && $chstamp !== 'now')
				: true,
		];
	}

	public static function createOptimalFilename($fileName) {
		$fileSeg = explode('.',$fileName);
		$optimal = self::normalizeFileName($fileSeg[0]).'.'.$fileSeg[1];
		return $optimal;
	}

	public static function normalizeFileName($fileName) {
		$fileName = strtolower($fileName);
		$fileName = str_replace('ä', 'ae', $fileName);
		$fileName = str_replace('ö', 'oe', $fileName);
		$fileName = str_replace('ü', 'ue', $fileName);
		$fileName = preg_replace('/\s+/', '-', $fileName);
		$fileName = preg_replace('#[^a-z0-9-]#i', '', $fileName);
		$fileName = str_replace('--', '-', $fileName);
		return $fileName;
	}

}