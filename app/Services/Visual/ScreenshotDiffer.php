<?php

namespace App\Services\Visual;

use GdImage;

/**
 * Compares two screenshots on a coarse grid, which ignores anti-aliasing and tiny shifts, and draws the
 * changed cells in red over the new screenshot.
 */
class ScreenshotDiffer
{
    private const GRID_WIDTH = 96;

    private const COLOR_TOLERANCE = 48;

    /**
     * @return array{difference_percent: float, diff_png: string}
     *
     * @throws ScreenshotException
     */
    public function compare(string $baselinePng, string $currentPng): array
    {
        $baseline = @imagecreatefromstring($baselinePng);
        $current = @imagecreatefromstring($currentPng);

        if (! $baseline instanceof GdImage || ! $current instanceof GdImage) {
            throw new ScreenshotException('截圖檔案無法讀取。');
        }

        $width = imagesx($current);
        $height = imagesy($current);
        $gridHeight = max(1, (int) round(self::GRID_WIDTH * $height / max(1, $width)));
        $baselineGrid = $this->grid($baseline, $gridHeight);
        $currentGrid = $this->grid($current, $gridHeight);
        $overlay = imagecreatetruecolor($width, $height);
        imagecopy($overlay, $current, 0, 0, 0, 0, $width, $height);
        $highlight = imagecolorallocatealpha($overlay, 220, 38, 38, 70);
        $cellWidth = $width / self::GRID_WIDTH;
        $cellHeight = $height / $gridHeight;
        $changedCells = 0;

        for ($y = 0; $y < $gridHeight; $y++) {
            for ($x = 0; $x < self::GRID_WIDTH; $x++) {
                if ($this->distance(imagecolorat($baselineGrid, $x, $y), imagecolorat($currentGrid, $x, $y)) > self::COLOR_TOLERANCE) {
                    $changedCells++;
                    imagefilledrectangle($overlay, (int) floor($x * $cellWidth), (int) floor($y * $cellHeight), (int) ceil(($x + 1) * $cellWidth) - 1, (int) ceil(($y + 1) * $cellHeight) - 1, $highlight);
                }
            }
        }

        ob_start();
        imagepng($overlay, null, 6);
        $diffPng = (string) ob_get_clean();

        return [
            'difference_percent' => round($changedCells / (self::GRID_WIDTH * $gridHeight) * 100, 2),
            'diff_png' => $diffPng,
        ];
    }

    private function grid(GdImage $image, int $gridHeight): GdImage
    {
        $grid = imagecreatetruecolor(self::GRID_WIDTH, $gridHeight);
        imagecopyresampled($grid, $image, 0, 0, 0, 0, self::GRID_WIDTH, $gridHeight, imagesx($image), imagesy($image));

        return $grid;
    }

    private function distance(int $first, int $second): int
    {
        return max(
            abs((($first >> 16) & 0xFF) - (($second >> 16) & 0xFF)),
            abs((($first >> 8) & 0xFF) - (($second >> 8) & 0xFF)),
            abs(($first & 0xFF) - ($second & 0xFF)),
        );
    }
}
