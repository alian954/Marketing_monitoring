<?php

namespace App\Services\Visual;

interface PageScreenshotRenderer
{
    /**
     * Saves a PNG screenshot of the page to the given absolute path.
     *
     * @param  array{url: string, host: string, port: int, ips: list<string>}  $target  A target already checked by UrlSafetyPolicy.
     * @return array{status: int|null, selector_found: bool|null, form_count: int}
     *
     * @throws ScreenshotException
     */
    public function capture(array $target, string $outputPath, ?string $requiredSelector): array;
}
