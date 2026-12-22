<?php

namespace App\Services;

use setasign\Fpdi\PdfParser\PdfParser;
use setasign\Fpdi\PdfParser\StreamReader;
use setasign\Fpdi\PdfReader\PdfReader;
use Throwable;

class PdfPageCounter
{
    public static function count(string $path): ?int
    {
        try {
            $reader = new PdfReader(new PdfParser(StreamReader::createByFile($path)));
            $count = $reader->getPageCount();
            if ($count > 0) {
                return $count;
            }
        } catch (Throwable) {
            // نكمل بالطريقة التقريبية
        }

        $content = @file_get_contents($path);
        if ($content === false) {
            return null;
        }

        $pages = preg_match_all('/\/Type\s*\/Page(?!s)\b/', $content);
        if ($pages > 0) {
            return $pages;
        }

        if (preg_match_all('/\/Count\s+(\d+)/', $content, $m)) {
            return max(array_map('intval', $m[1])) ?: null;
        }

        return null;
    }
}
