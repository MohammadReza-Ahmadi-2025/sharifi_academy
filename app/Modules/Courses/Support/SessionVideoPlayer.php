<?php

namespace App\Modules\Courses\Support;

use App\Modules\Courses\Models\ClassSession;

final class SessionVideoPlayer
{
    /**
     * Resolve a safe, structured video player payload for a session.
     *
     * @return array{type: 'iframe'|'video'|'link', src: string}|null
     */
    public static function resolve(ClassSession $session): ?array
    {
        $embed = trim((string) ($session->video_embed ?? ''));
        if ($embed !== '') {
            $parsed = self::parseEmbedCode($embed);
            if ($parsed !== null) {
                return $parsed;
            }
        }

        $url = trim((string) ($session->video_url ?? ''));
        if ($url === '') {
            return null;
        }

        return self::resolveFromUrl($url);
    }

    /**
     * Parse pasted <iframe> or <video> embed markup into a safe {type, src}.
     *
     * @return array{type: 'iframe'|'video', src: string}|null
     */
    public static function parseEmbedCode(string $embed): ?array
    {
        $embed = trim($embed);
        if ($embed === '') {
            return null;
        }

        // Match <iframe ... src="...">
        if (preg_match('/<iframe\b[^>]*\bsrc\s*=\s*(["\'])(.*?)\1/is', $embed, $matches) === 1) {
            $src = self::sanitizeHttpUrl(html_entity_decode($matches[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($src !== null) {
                return ['type' => 'iframe', 'src' => $src];
            }
        }

        // Match <video ... src="..."> or <video>...<source ... src="...">
        if (preg_match('/<video\b[^>]*\bsrc\s*=\s*(["\'])(.*?)\1/is', $embed, $matches) === 1) {
            $src = self::sanitizeHttpUrl(html_entity_decode($matches[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($src !== null) {
                return ['type' => 'video', 'src' => $src];
            }
        }

        if (preg_match('/<video\b.*?<source\b[^>]*\bsrc\s*=\s*(["\'])(.*?)\1/is', $embed, $matches) === 1) {
            $src = self::sanitizeHttpUrl(html_entity_decode($matches[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            if ($src !== null) {
                return ['type' => 'video', 'src' => $src];
            }
        }

        return null;
    }

    /**
     * @return array{type: 'iframe'|'video'|'link', src: string}|null
     */
    public static function resolveFromUrl(string $url): ?array
    {
        $safeUrl = self::sanitizeHttpUrl($url);
        if ($safeUrl === null) {
            return null;
        }

        $path = strtolower((string) parse_url($safeUrl, PHP_URL_PATH));
        if (preg_match('/\.(mp4|webm|ogg|ogv|m4v|mov)$/', $path) === 1) {
            return ['type' => 'video', 'src' => $safeUrl];
        }

        $aparatEmbed = self::aparatEmbedUrl($safeUrl);
        if ($aparatEmbed !== null) {
            return ['type' => 'iframe', 'src' => $aparatEmbed];
        }

        $youtubeEmbed = self::youtubeEmbedUrl($safeUrl);
        if ($youtubeEmbed !== null) {
            return ['type' => 'iframe', 'src' => $youtubeEmbed];
        }

        return ['type' => 'link', 'src' => $safeUrl];
    }

    public static function isValidEmbedCode(string $embed): bool
    {
        return self::parseEmbedCode($embed) !== null;
    }

    private static function sanitizeHttpUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return null;
        }

        if (str_starts_with($url, '//')) {
            $url = 'https:'.$url;
        }

        if (! filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        return $url;
    }

    private static function aparatEmbedUrl(string $url): ?string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host !== 'aparat.com' && ! str_ends_with($host, '.aparat.com')) {
            return null;
        }

        $path = (string) parse_url($url, PHP_URL_PATH);

        if (preg_match('#^/video/video/embed/videohash/([A-Za-z0-9_-]+)#', $path, $m) === 1) {
            return "https://www.aparat.com/video/video/embed/videohash/{$m[1]}/vt/frame";
        }

        if (preg_match('#^/v/([A-Za-z0-9_-]+)#', $path, $m) === 1) {
            return "https://www.aparat.com/video/video/embed/videohash/{$m[1]}/vt/frame";
        }

        return null;
    }

    private static function youtubeEmbedUrl(string $url): ?string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) parse_url($url, PHP_URL_PATH);

        if ($host === 'youtu.be' && preg_match('#^/([A-Za-z0-9_-]{6,})#', $path, $m) === 1) {
            return "https://www.youtube.com/embed/{$m[1]}";
        }

        if ($host === 'youtube.com' || str_ends_with($host, '.youtube.com')) {
            if (preg_match('#^/embed/([A-Za-z0-9_-]{6,})#', $path, $m) === 1) {
                return "https://www.youtube.com/embed/{$m[1]}";
            }

            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $id = (string) ($query['v'] ?? '');
            if ($id !== '' && preg_match('/^[A-Za-z0-9_-]{6,}$/', $id) === 1) {
                return "https://www.youtube.com/embed/{$id}";
            }
        }

        return null;
    }
}
