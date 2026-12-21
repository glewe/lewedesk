<?php

declare(strict_types=1);

namespace App\Services;

//---------------------------------------------------------------------------
/**
 * The list of Tor exit nodes (see docs/AUTH_HARDENING.md).
 *
 * The Tor Project publishes its exit addresses as plain text at LIST_URL. The list is downloaded by the housekeeping
 * at most once a day and cached in a file; isBlocked() reads only that file and never talks to the network, so an API
 * request is not delayed or failed by a slow or unreachable Tor Project server. When the download fails, the old list
 * is kept; without any list nothing is blocked (fail open) and the failure goes to the error log.
 *
 * The transport is injectable for the tests: fn(string $url): ?string, null when the download failed.
 */
class TorBlocklist
{
  /** The official bulk exit list: one IP address per line */
  public const LIST_URL = 'https://check.torproject.org/torbulkexitlist';

  /** Seconds between two downloads */
  public const REFRESH_SECONDS = 86400;

  /** Seconds to wait for the Tor Project */
  private const TIMEOUT = 5;

  /** The largest list that is accepted (the real one is far smaller) */
  private const MAX_BODY_BYTES = 2000000;

  private string $cacheFile;

  /** @var callable */
  private $transport;

  /** @var array<string, bool>|null Canonical address => true, loaded from the cache file */
  private ?array $ips = null;

  //---------------------------------------------------------------------------
  /**
   * Constructor.
   *
   * @param string        $cacheFile The path of the cache file
   * @param callable|null $transport Replaces the real download (tests)
   */
  public function __construct(string $cacheFile, ?callable $transport = null)
  {
    $this->cacheFile = $cacheFile;
    $this->transport = $transport ?? [$this, 'download'];
  }

  //---------------------------------------------------------------------------
  /**
   * Tells whether an address is on the cached list of Tor exit nodes.
   *
   * @param string $ip The client address (REMOTE_ADDR)
   *
   * @return bool False when the address is not an IP, the cache does not exist or the address is not on the list
   */
  public function isBlocked(string $ip): bool
  {
    $canonical = self::normalizeIp($ip);
    if ($canonical === null) {
      return false;
    }
    if ($this->ips === null) {
      $body = @file_get_contents($this->cacheFile);
      $this->ips = is_string($body) ? self::parseList($body) : [];
    }

    return isset($this->ips[$canonical]);
  }

  //---------------------------------------------------------------------------
  /**
   * Downloads the list when there is none yet or the cached one is older than a day.
   *
   * @return bool True when a new list was stored
   */
  public function refreshIfStale(): bool
  {
    clearstatcache(true, $this->cacheFile);
    if (is_file($this->cacheFile) && time() - (int)filemtime($this->cacheFile) < self::REFRESH_SECONDS) {
      return false;
    }

    return $this->refresh();
  }

  //---------------------------------------------------------------------------
  /**
   * Downloads the list now and stores it. A failed or empty download never replaces a working cache.
   *
   * @return bool True when a new list was stored
   */
  public function refresh(): bool
  {
    $body = ($this->transport)(self::LIST_URL);
    if (!is_string($body) || $body === '') {
      error_log('Tor exit list: download failed; ' . (is_file($this->cacheFile) ? 'the cached list stays in use' : 'no list yet, nothing is blocked'));
      return false;
    }
    if (strlen($body) > self::MAX_BODY_BYTES) {
      error_log('Tor exit list: the downloaded list is larger than ' . self::MAX_BODY_BYTES . ' bytes; keeping the cached list');
      return false;
    }

    $ips = self::parseList($body);
    if ($ips === []) {
      error_log('Tor exit list: the downloaded list held no valid addresses; keeping the cached list');
      return false;
    }

    $tmp = $this->cacheFile . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, implode("\n", array_keys($ips)) . "\n", LOCK_EX) === false) {
      error_log('Tor exit list: cannot write ' . $tmp);
      return false;
    }
    if (!@rename($tmp, $this->cacheFile)) {
      // Windows does not let rename() replace an existing file
      @unlink($this->cacheFile);
      if (!@rename($tmp, $this->cacheFile)) {
        @unlink($tmp);
        error_log('Tor exit list: cannot write ' . $this->cacheFile);
        return false;
      }
    }
    $this->ips = $ips;

    return true;
  }

  //---------------------------------------------------------------------------
  /**
   * Parses a bulk exit list (one address per line) into a lookup table of canonical addresses.
   *
   * @param string $body The text
   *
   * @return array<string, bool> Canonical address => true
   */
  public static function parseList(string $body): array
  {
    $ips = [];
    foreach (preg_split('/\R/', $body) ?: [] as $line) {
      $ip = self::normalizeIp($line);
      if ($ip !== null) {
        $ips[$ip] = true;
      }
    }

    return $ips;
  }

  //---------------------------------------------------------------------------
  /**
   * Brings an address into its canonical text form so that 192.0.2.1, ::ffff:192.0.2.1 and different spellings of the
   * same IPv6 address compare equal. An IPv4 address in IPv6 notation becomes the IPv4 address.
   *
   * @param string $ip The address
   *
   * @return string|null Null when the text is not an IP address
   */
  public static function normalizeIp(string $ip): ?string
  {
    $ip = trim($ip);
    if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
      return null;
    }
    $packed = inet_pton($ip);
    if ($packed === false) {
      return null;
    }
    if (strlen($packed) === 16 && str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
      $packed = substr($packed, 12);
    }

    return inet_ntop($packed) ?: null;
  }

  //---------------------------------------------------------------------------
  /**
   * Downloads the list: with cURL when it is loaded; when that is missing or fails, with PHP streams. HTTPS only, no
   * redirects, certificates verified.
   *
   * @param string $url The URL (always LIST_URL)
   *
   * @return string|null The response body, null when the download failed
   */
  private function download(string $url): ?string
  {
    if (function_exists('curl_init')) {
      $curl = curl_init($url);
      curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => self::TIMEOUT,
        CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_USERAGENT => 'LeweDesk',
      ]);
      $body = curl_exec($curl);
      $status = (int)curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
      curl_close($curl);
      if ($body !== false && $status === 200) {
        return (string)$body;
      }
      // Often a missing CA bundle in php.ini (typical on Windows): the streams below use the OpenSSL defaults
    }

    if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
      return null;
    }

    $context = stream_context_create([
      'http' => [
        'method' => 'GET',
        'header' => "User-Agent: LeweDesk\r\n",
        'timeout' => self::TIMEOUT,
        'ignore_errors' => true,
        'follow_location' => 0,
      ],
      'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);
    $body = @file_get_contents($url, false, $context, 0, self::MAX_BODY_BYTES + 1);
    $status = 0;
    foreach ($http_response_header ?? [] as $line) {
      if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
        $status = (int)$m[1];
      }
    }

    return $body === false || $status !== 200 || strlen($body) > self::MAX_BODY_BYTES ? null : $body;
  }
}
