<?php

namespace App\Services\Video;

/**
 * HLS playlists on disk point at relative files. Students must only ever
 * receive rewritten URIs that go through the authenticated routes and carry
 * the same session token.
 */
final class HlsPlaylistRewriter
{
    /**
     * @param  callable(string $rendition): string  $variantUrl
     */
    public function rewriteMaster(string $playlist, callable $variantUrl): string
    {
        $out = [];
        foreach ($this->lines($playlist) as $line) {
            $trim = trim($line);
            if ($trim !== '' && ! str_starts_with($trim, '#')) {
                $rendition = $this->renditionFromUri($trim);
                if ($rendition !== null) {
                    $out[] = $variantUrl($rendition);

                    continue;
                }
            }
            $out[] = $line;
        }

        return implode("\n", $out);
    }

    /**
     * @param  callable(string $segment): string  $segmentUrl
     */
    public function rewriteVariant(string $playlist, callable $segmentUrl, string $keyUrl): string
    {
        $out = [];
        foreach ($this->lines($playlist) as $line) {
            $trim = trim($line);
            if (str_starts_with($trim, '#EXT-X-KEY:')) {
                $out[] = preg_replace('/URI="[^"]*"/', 'URI="'.$this->escapeAttr($keyUrl).'"', $line) ?? $line;

                continue;
            }
            if ($trim !== '' && ! str_starts_with($trim, '#')) {
                $segment = $this->segmentFromUri($trim);
                if ($segment !== null) {
                    $out[] = $segmentUrl($segment);

                    continue;
                }
            }
            $out[] = $line;
        }

        return implode("\n", $out);
    }

    public function renditionFromUri(string $uri): ?string
    {
        $path = parse_url($uri, PHP_URL_PATH) ?: $uri;
        if (preg_match('#(?:^|/)(saver|low|high)(?:/index\.m3u8)?$#i', str_replace('\\', '/', $path), $m)) {
            return strtolower($m[1]);
        }

        return null;
    }

    public function segmentFromUri(string $uri): ?string
    {
        $path = parse_url($uri, PHP_URL_PATH) ?: $uri;
        $base = basename(str_replace('\\', '/', $path));
        if (preg_match('/^(seg_\d{4}\.ts)$/', $base, $m)) {
            return $m[1];
        }

        return null;
    }

    /** @return list<string> */
    private function lines(string $playlist): array
    {
        return preg_split("/\r\n|\n|\r/", $playlist) ?: [];
    }

    private function escapeAttr(string $url): string
    {
        return str_replace(['"', "\n", "\r"], ['%22', '', ''], $url);
    }
}
