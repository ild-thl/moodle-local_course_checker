<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace coursechecker_aidisclosure;

/**
 * Safely fetch bounded HTML source content.
 *
 * @package   coursechecker_aidisclosure
 * @copyright 2026 Technische Hochschule Lübeck
 * @license   https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class source_fetcher {
    /**
     * Maximum downloaded content size in bytes.
     */
    private const MAX_BYTES = 262144;
    /**
     * Connection timeout in seconds.
     */
    private const CONNECT_TIMEOUT = 5;
    /**
     * Total request timeout in seconds.
     */
    private const TOTAL_TIMEOUT = 12;
    /**
     * Maximum number of redirects.
     */
    private const MAX_REDIRECTS = 3;

    /**
     * Fetch an external HTML page through Moodle's secure cURL.
     *
     * @param string $url External source URL.
     * @return array Status and retrieved HTML when successful.
     */
    public function fetch(string $url): array {
        global $CFG;

        $url = trim($url);

        $parts = parse_url($url);

        if (
            !is_array($parts) ||
                !isset($parts['scheme'], $parts['host']) ||
                !in_array(
                    strtolower($parts['scheme']),
                    ['http', 'https'],
                    true
                )
        ) {
            return ['status' => 'invalid_url'];
        }

        require_once($CFG->libdir . '/filelib.php');

        // Reject URLs blocked by Moodle's security policy.
        $helper = new \core\files\curl_security_helper();

        if ($helper->url_is_blocked($url)) {
            return ['status' => 'blocked'];
        }

        $body = '';
        $received = 0;
        $toolarge = false;

        // Count all received response bytes, including redirects.
        // Abort the transfer as soon as the limit is exceeded.
        $writer = static function ($handle, string $chunk)
 use (&$body, &$received, &$toolarge): int {
            $length = strlen($chunk);

            if ($length > self::MAX_BYTES - $received) {
                $toolarge = true;
                return 0;
            }

            $received += $length;
            $body .= $chunk;

            return $length;
        };

        $curl = new \curl();

        try {
            $curl->get($url, [], [
                'CURLOPT_CONNECTTIMEOUT' => self::CONNECT_TIMEOUT,
                'CURLOPT_TIMEOUT' => self::TOTAL_TIMEOUT,
                'CURLOPT_FOLLOWLOCATION' => 1,
                'CURLOPT_MAXREDIRS' => self::MAX_REDIRECTS,
                'CURLOPT_SSL_VERIFYHOST' => 2,
                'CURLOPT_SSL_VERIFYPEER' => 1,
                'CURLOPT_WRITEFUNCTION' => $writer,
                'CURLOPT_HTTPHEADER' => [
                    'Accept: text/html',
                ],
            ]);

            $info = $curl->get_info();
            $errno = $curl->get_errno();
        } catch (\Throwable $exception) {
            return ['status' => 'unavailable'];
        }

        if ($toolarge) {
            return ['status' => 'too_large'];
        }

        if ($errno !== 0 || !is_array($info)) {
            return ['status' => 'unavailable'];
        }

        $httpcode = (int)($info['http_code'] ?? 0);

        if ($httpcode !== 200) {
            return [
                'status' => 'http_error',
                'http_code' => $httpcode,
            ];
        }

        $contenttype = strtolower(
            (string)($info['content_type'] ?? '')
        );

        if (
            !preg_match(
                '~^(text/html|application/xhtml\+xml)(?:\s*;|$)~',
                $contenttype
            )
        ) {
            return ['status' => 'unsupported_content_type'];
        }

        if (trim($body) === '') {
            return ['status' => 'empty'];
        }

        return [
            'status' => 'ok',
            'html' => $body,
            'http_code' => $httpcode,
            'content_type' => $contenttype,
        ];
    }

    /**
     * Fetch an external JPEG or PNG with strict download limits.
     *
     * @param string $url External image URL.
     * @return array Download status and bytes on success.
     */
    public function fetch_image(string $url): array {
        global $CFG;

        $url = trim($url);
        $parts = parse_url($url);

        if (
            !is_array($parts) ||
                !isset($parts['scheme'], $parts['host']) ||
                !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
        ) {
            return ['status' => 'invalid_url'];
        }

        require_once($CFG->libdir . '/filelib.php');

        $helper = new \core\files\curl_security_helper();

        if ($helper->url_is_blocked($url)) {
            return ['status' => 'blocked'];
        }

        $maxbytes = 2 * 1024 * 1024;
        $body = '';
        $received = 0;
        $toolarge = false;

        $writer = static function ($handle, string $chunk)
 use (&$body, &$received, &$toolarge, $maxbytes): int {
            $length = strlen($chunk);

            if ($length > $maxbytes - $received) {
                $toolarge = true;
                return 0;
            }

            $body .= $chunk;
            $received += $length;

            return $length;
        };

        $curl = new \curl();

        try {
            $curl->get($url, [], [
                'CURLOPT_CONNECTTIMEOUT' => 5,
                'CURLOPT_TIMEOUT' => 15,
                'CURLOPT_FOLLOWLOCATION' => 1,
                'CURLOPT_MAXREDIRS' => 3,
                'CURLOPT_SSL_VERIFYHOST' => 2,
                'CURLOPT_SSL_VERIFYPEER' => 1,
                'CURLOPT_WRITEFUNCTION' => $writer,
                'CURLOPT_HTTPHEADER' => [
                    'Accept: image/jpeg, image/png',
                ],
            ]);

            $info = $curl->get_info();
            $errno = $curl->get_errno();
        } catch (\Throwable $exception) {
            return ['status' => 'unavailable'];
        }

        if ($toolarge) {
            return ['status' => 'too_large'];
        }

        if ($errno !== 0 || !is_array($info)) {
            return ['status' => 'unavailable'];
        }

        $httpcode = (int)($info['http_code'] ?? 0);

        if ($httpcode !== 200) {
            return [
                'status' => 'http_error',
                'http_code' => $httpcode,
            ];
        }

        if ($body === '') {
            return ['status' => 'empty'];
        }

        $imageinfo = @getimagesizefromstring($body);

        if (
            $imageinfo === false ||
                !in_array($imageinfo[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)
        ) {
            return ['status' => 'unsupported_content_type'];
        }

        return [
            'status' => 'ok',
            'bytes' => $body,
            'http_code' => $httpcode,
            'mime_type' => $imageinfo['mime'],
            'width' => $imageinfo[0],
            'height' => $imageinfo[1],
        ];
    }
}
