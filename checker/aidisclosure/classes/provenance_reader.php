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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Reads declared media provenance using local metadata tools.
 *
 * @package    coursechecker_aidisclosure
 * @copyright  2026 Technische Hochschule Lübeck
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace coursechecker_aidisclosure;

/**
 * Extracts explicit origin declarations without guessing their authenticity.
 *
 * External programs are optional and run only on local temporary files. No remote
 * URL is fetched by this class. C2PA network fetching is disabled in its settings.
 */
class provenance_reader {
    /** Maximum size of an image used for metadata inspection. */
    private const MAX_IMAGE_SIZE = 20 * 1024 * 1024;

    /** Maximum size of a local video used for metadata inspection. */
    private const MAX_VIDEO_SIZE = 100 * 1024 * 1024;

    /** Maximum output accepted from either metadata utility. */
    private const MAX_OUTPUT = 2 * 1024 * 1024;

    /** Supported images, with extensions needed by C2PA's format detection. */
    private const IMAGE_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/tiff' => 'tiff',
        'image/heic' => 'heic',
        'image/heif' => 'heif',
        'image/avif' => 'avif',
    ];

    /** Supported local video types. */
    private const VIDEO_TYPES = [
        'video/mp4' => 'mp4',
        'video/quicktime' => 'mov',
        'video/x-m4v' => 'm4v',
        'video/webm' => 'webm',
        'video/ogg' => 'ogv',
    ];

    /** Explicit generative-AI origin codes in the IPTC vocabulary. */
    private const GENERATIVE_TYPES = [
        'trainedalgorithmicmedia',
        'compositewithtrainedalgorithmicmedia',
        'compositesynthetic',
    ];

    /**
     * Inspect a Moodle stored file, respecting file-size limits.
     *
     * @param \stored_file $file Moodle stored media.
     * @return array Metadata outcome.
     */
    public function inspect_file(\stored_file $file): array {
        $mimetype = strtolower((string)$file->get_mimetype());
        $extension = $this->extension($mimetype);

        if ($extension === null) {
            return $this->result('unsupported', 'Dateiformat für Herkunftsmetadaten nicht unterstützt.');
        }

        if ($file->get_filesize() > $this->max_size($mimetype)) {
            return $this->result('skipped', 'Datei überschreitet die Metadatengrößenbegrenzung.');
        }

        $temp = $this->temporary_path($extension);

        if ($temp === null) {
            return $this->result('error', 'Temporäre Mediendatei konnte nicht erstellt werden.');
        }

        try {
            if (!$file->copy_content_to($temp)) {
                return $this->result('error', 'Mediendatei konnte nicht kopiert werden.');
            }

            return $this->inspect_path($temp, $mimetype);
        } catch (\Throwable $exception) {
            return $this->result('error', 'Mediendatei konnte nicht geprüft werden.');
        } finally {
            @unlink($temp);
        }
    }

    /**
     * Inspect an H5P archive entry or in-memory media content.
     *
     * @param string $content Media bytes.
     * @param string $mimetype MIME type.
     * @return array Metadata outcome.
     */
    public function inspect_bytes(string $content, string $mimetype): array {
        $mimetype = strtolower($mimetype);
        $extension = $this->extension($mimetype);

        if ($extension === null) {
            return $this->result('unsupported', 'Dateiformat für Herkunftsmetadaten nicht unterstützt.');
        }

        if (strlen($content) > $this->max_size($mimetype)) {
            return $this->result('skipped', 'Mediendatei überschreitet die Größenbegrenzung.');
        }

        $temp = $this->temporary_path($extension);

        if ($temp === null) {
            return $this->result('error', 'Temporäre Mediendatei konnte nicht erstellt werden.');
        }

        try {
            if (file_put_contents($temp, $content) !== strlen($content)) {
                return $this->result('error', 'Mediendatei konnte nicht zwischengespeichert werden.');
            }

            return $this->inspect_path($temp, $mimetype);
        } finally {
            @unlink($temp);
        }
    }

    /**
     * Inspect a local file. ExifTool and the C2PA Python SDK are optional dependencies.
     *
     * @param string $path Absolute path to an existing local file.
     * @param string $mimetype MIME type of the file.
     * @return array Metadata outcome including a bounded evidence list.
     */
    public function inspect_path(string $path, string $mimetype): array {
        $mimetype = strtolower($mimetype);

        if ($this->extension($mimetype) === null) {
            return $this->result('unsupported', 'Dateiformat für Herkunftsmetadaten nicht unterstützt.');
        }

        if (!is_file($path) || !is_readable($path)) {
            return $this->result('error', 'Mediendatei ist nicht lesbar.');
        }

        $size = filesize($path);

        if ($size === false || $size > $this->max_size($mimetype)) {
            return $this->result('skipped', 'Mediendatei ist zu groß.');
        }

        $evidence = [];
        $declaredai = false;
        $declaredother = false;
        $inspected = false;
        $limitations = [];

        $exiftool = $this->binary('exiftool');

        if ($exiftool !== null) {
            $result = $this->run([$exiftool, '-j', '-G1', '-a', '-s', '-n', $path]);

            if ($result !== null && $result['exitcode'] === 0) {
                $records = json_decode($result['output'], true);

                if (is_array($records) && isset($records[0]) && is_array($records[0])) {
                    $interpretation = self::interpret_exif_tags($records[0]);
                    $evidence = array_merge($evidence, $interpretation['evidence']);
                    $declaredai = $declaredai || $interpretation['declared_ai'];
                    $declaredother = $declaredother || $interpretation['declared_other'];
                    $inspected = true;
                } else {
                    $limitations[] = 'ExifTool lieferte keine gültigen Metadaten.';
                }
            } else {
                $limitations[] = 'ExifTool konnte die Metadaten nicht lesen.';
            }
        } else {
            $limitations[] = 'ExifTool nicht installiert.';
        }

        // Use the installed C2PA Python SDK through a small offline JSON bridge.
        // The temporary media file remains local. Remote manifests and OCSP are disabled.
        $python = '/opt/aidisclosure-c2pa/bin/python';
        $bridge = __DIR__ . '/c2pa_bridge.py';

        if (is_file($python) && is_executable($python) && is_file($bridge) && is_readable($bridge)) {
            $result = $this->run([$python, '-I', $bridge, $path]);

            if ($result === null) {
                $limitations[] = 'C2PA-Python-Reader konnte nicht gestartet werden.';
            } else {
                $payload = json_decode($result['output'], true);

                if ($result['exitcode'] !== 0 || !is_array($payload)) {
                    $limitations[] = 'C2PA-Datei konnte nicht ausgewertet werden.';
                } else if (($payload['state'] ?? '') === 'present' && is_array($payload['report'] ?? null)) {
                    $c2pa = self::interpret_c2pa_manifest($payload['report']);
                    $declaredai = $declaredai || $c2pa['declared_ai'];
                    $declaredother = $declaredother || $c2pa['declared_other'];
                    $evidence = array_merge($evidence, $c2pa['evidence']);
                    $inspected = true;
                } else if (($payload['state'] ?? '') === 'absent') {
                    // A missing embedded manifest is a valid inspection result.
                    $inspected = true;
                } else {
                    $limitations[] = 'C2PA-Bericht konnte nicht gelesen werden.';
                }
            }
        } else {
            $limitations[] = 'C2PA-Python-Reader nicht verfügbar.';
        }

        // Keep the existing JPEG and FFprobe behaviour as an offline fallback.
        if (!$declaredai && !$declaredother) {
            $fallback = $this->fallback($path, $mimetype);

            if ($fallback !== null) {
                if ($fallback['status'] === 'declared_ai') {
                    $declaredai = true;
                    $evidence[] = 'Bisherige XMP-/FFprobe-Prüfung: KI-Hinweis';
                }
                if ($fallback['status'] === 'unknown') {
                    $inspected = true;
                }
            }
        }

        $evidence = array_slice(array_values(array_unique($evidence)), 0, 6);
        $limitations = array_slice(array_values(array_unique($limitations)), 0, 4);

        if ($declaredai) {
            return $this->result('declared_ai', 'KI-Herkunft deklariert (nicht verifiziert).', $evidence, $limitations);
        }

        if ($declaredother) {
            return $this->result(
                'declared_other',
                'Andere Herkunftsart deklariert (nicht verifiziert).',
                $evidence,
                $limitations
            );
        }

        if (!$inspected) {
            return $this->result(
                'unavailable',
                'Herkunftsmetadaten nicht vollständig prüfbar.',
                $evidence,
                $limitations
            );
        }

        return $this->result(
            'unknown',
            'Keine unterstützte KI-Herkunftsdeklaration gefunden.',
            $evidence,
            $limitations
        );
    }

    /**
     * Interpret selected ExifTool metadata fields without exposing full prompts.
     *
     * @param array $tags Tag name-value map returned by ExifTool.
     * @return array AI declaration, alternative declaration and evidence.
     */
    public static function interpret_exif_tags(array $tags): array {
        $evidence = [];
        $declaredai = false;
        $declaredother = false;

        foreach ($tags as $rawkey => $value) {
            if (!is_string($rawkey) || !is_scalar($value)) {
                continue;
            }

            $key = preg_replace('/^.*:/', '', $rawkey);
            $normalkey = strtolower(preg_replace('/[^a-z0-9]/i', '', $key));
            $text = trim((string)$value);

            if ($text === '') {
                continue;
            }

            if ($normalkey === 'digitalsourcetype') {
                $source = strtolower(preg_replace('~^.*/~', '', $text));
                $isgenerative = in_array($source, self::GENERATIVE_TYPES, true);
                $declaredai = $declaredai || $isgenerative;
                $declaredother = $declaredother || !$isgenerative;
                $evidence[] = 'IPTC DigitalSourceType=' . self::short($text);
                continue;
            }

            // These fields explicitly describe AI tooling, not arbitrary editor software.
            if (in_array($normalkey, ['aisystemused', 'aisystemversionused', 'aipromptinformation'], true)) {
                $declaredai = true;
                if ($normalkey === 'aipromptinformation') {
                    $evidence[] = 'IPTC AI-Prompt-Feld vorhanden (Inhalt ausgeblendet)';
                } else {
                    $evidence[] = $key . '=' . self::short($text);
                }
                continue;
            }

            // Other fields are weak hints: only recognize an explicit AI statement.
            if (
                in_array($normalkey, [
                'usercomment', 'description', 'imagedescription', 'comment',
                'captionabstract', 'creatortool', 'software', 'title',
                ], true) && preg_match(
                    '~created\s+with\s+AI|AI[\s-]*generated|generative\s+AI|'
                    . 'KI[\s-]*generiert|mit\s+KI\s+erstellt|erstellt\s+mit\s+KI~iu',
                    $text
                )
            ) {
                $declaredai = true;
                $evidence[] = $key . ': expliziter KI-Hinweis vorhanden';
            }
        }

        return [
            'declared_ai' => $declaredai,
            'declared_other' => $declaredother,
            'evidence' => array_slice(array_values(array_unique($evidence)), 0, 6),
        ];
    }

    /**
     * Extract active-manifest declarations and validation problems from C2PA JSON.
     *
     * @param array $report JSON representation of a C2PA Manifest Store.
     * @return array AI declaration, alternative declaration and evidence.
     */
    public static function interpret_c2pa_manifest(array $report): array {
        $active = $report['active_manifest'] ?? null;
        $manifests = $report['manifests'] ?? [];

        if (!is_string($active) || $active === '' || !isset($manifests[$active])) {
            return ['declared_ai' => false, 'declared_other' => false, 'evidence' => []];
        }

        $manifest = $manifests[$active];
        $evidence = ['C2PA-Manifest vorhanden'];
        $declaredai = false;
        $declaredother = false;

        // Only inspect the ACTIVE manifest. An ingredient's AI origin is not
        // automatically the origin of the resulting media asset.
        foreach ($manifest['assertions'] ?? [] as $assertion) {
            if (!is_array($assertion)) {
                continue;
            }

            $label = $assertion['label'] ?? '';
            $data = $assertion['data'] ?? [];

            if (!is_array($data)) {
                continue;
            }

            if (str_starts_with((string)$label, 'c2pa.actions')) {
                foreach ($data['actions'] ?? [] as $action) {
                    if (!is_array($action)) {
                        continue;
                    }

                    $source = $action['digitalSourceType']
                        ?? ($action['parameters']['digitalSourceType'] ?? '');

                    if (!is_string($source) || $source === '') {
                        continue;
                    }

                    $code = strtolower(preg_replace('~^.*/~', '', $source));

                    if (in_array($code, self::GENERATIVE_TYPES, true)) {
                        $declaredai = true;
                    } else if ($code === 'digitalcapture') {
                        $declaredother = true;
                    }

                    $evidence[] = 'C2PA digitalSourceType=' . self::short($source);
                }
            }

            // Some C2PA manifests carry an IPTC metadata assertion as well.
            if (str_contains(strtolower((string)$label), 'iptc')) {
                foreach (['digitalSourceType', 'DigitalSourceType'] as $field) {
                    $source = $data[$field] ?? null;

                    if (!is_string($source) || $source === '') {
                        continue;
                    }

                    $code = strtolower(preg_replace('~^.*/~', '', $source));
                    if (in_array($code, self::GENERATIVE_TYPES, true)) {
                        $declaredai = true;
                    }
                    $evidence[] = 'C2PA IPTC DigitalSourceType=' . self::short($source);
                }
            }
        }

        $validation = $report['validation_status'] ?? [];

        if (is_array($validation) && $validation !== []) {
            $evidence[] = 'C2PA: Validierungsprobleme gemeldet (nicht bestätigt)';
        } else {
            // No reported issues is NOT proof of trusted signer identity.
            $evidence[] = 'C2PA: keine Validierungsprobleme gemeldet; Vertrauen nicht bestätigt';
        }

        return [
            'declared_ai' => $declaredai,
            'declared_other' => $declaredother,
            'evidence' => array_slice(array_values(array_unique($evidence)), 0, 6),
        ];
    }

    /**
     * Fall back to the previously implemented JPEG XMP and FFprobe readers.
     *
     * @param string $path Local media file path.
     * @param string $mimetype MIME type.
     * @return array|null Previous inspection result if applicable.
     */
    private function fallback(string $path, string $mimetype): ?array {
        if ($mimetype === 'image/jpeg') {
            $bytes = file_get_contents($path);
            if ($bytes === false) {
                return null;
            }
            return (new metadata_reader())->inspect_jpeg($bytes);
        }

        if (str_starts_with($mimetype, 'video/')) {
            return (new video_metadata_reader())->inspect_ffprobe_path($path);
        }

        return null;
    }

    /**
     * Run an installed local binary, with hard execution and output limits.
     *
     * @param array $command Explicit argument vector, no shell interpolation.
     * @return array|null Exit status and bounded standard output.
     */
    private function run(array $command): ?array {
        if (!function_exists('proc_open') || !is_executable('/usr/bin/timeout')) {
            return null;
        }

        $command = array_merge(['/usr/bin/timeout', '-k', '2s', '10s'], $command);
        $descriptor = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['file', '/dev/null', 'w'],
        ];

        $process = @proc_open($command, $descriptor, $pipes);

        if (!is_resource($process)) {
            return null;
        }

        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1], self::MAX_OUTPUT + 1);
        fclose($pipes[1]);
        $exitcode = proc_close($process);

        if ($output === false || strlen($output) > self::MAX_OUTPUT) {
            return null;
        }

        return ['exitcode' => $exitcode, 'output' => $output];
    }

    /**
     * Resolve an executable from trusted, fixed local paths.
     *
     * @param string $name Executable base name.
     * @return string|null Absolute binary path.
     */
    private function binary(string $name): ?string {
        foreach (['/usr/bin/', '/usr/local/bin/'] as $directory) {
            $path = $directory . $name;
            if (is_file($path) && is_executable($path)) {
                return $path;
            }
        }
        return null;
    }

    /**
     * Create a temporary pathname with an extension for C2PA format detection.
     *
     * @param string $extension Safe extension selected by this class.
     * @return string|null Path or null on failure.
     */
    private function temporary_path(string $extension): ?string {
        $path = tempnam(sys_get_temp_dir(), 'aid_meta_');

        if ($path === false) {
            return null;
        }

        $extended = $path . '.' . $extension;
        if (!rename($path, $extended)) {
            @unlink($path);
            return null;
        }

        return $extended;
    }

    /**
     * Return a safe extension for the supported media MIME type.
     *
     * @param string $mimetype MIME type.
     * @return string|null Extension.
     */
    private function extension(string $mimetype): ?string {
        return self::IMAGE_TYPES[$mimetype] ?? self::VIDEO_TYPES[$mimetype] ?? null;
    }

    /**
     * Return the file-size limit for its media type.
     *
     * @param string $mimetype MIME type.
     * @return int Maximum bytes.
     */
    private function max_size(string $mimetype): int {
        return isset(self::VIDEO_TYPES[$mimetype]) ? self::MAX_VIDEO_SIZE : self::MAX_IMAGE_SIZE;
    }

    /**
     * Safely truncate untrusted metadata values for Moodle output.
     *
     * @param string $text Raw metadata value.
     * @return string Short printable value.
     */
    private static function short(string $text): string {
        $text = str_replace(["\r", "\n", "\t", "\0"], ' ', $text);
        return substr($text, 0, 110);
    }

    /**
     * Build a consistent result object with optional evidence.
     *
     * @param string $status Outcome status.
     * @param string $message Human-readable explanation.
     * @param array $evidence Supporting declarations only.
     * @param array $limitations Missing tools or incomplete checks.
     * @return array Result structure.
     */
    private function result(string $status, string $message, array $evidence = [], array $limitations = []): array {
        return [
            'status' => $status,
            'message' => $message,
            'evidence' => $evidence,
            'limitations' => $limitations,
        ];
    }
}
