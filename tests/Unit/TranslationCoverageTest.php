<?php

declare(strict_types=1);

namespace Tests\Unit;

use Tests\TestCase;

/**
 * English is the source language: every user-facing string sits inline in
 * `__()` or `trans_choice()`, and `lang/de.json` is the German translation
 * of exactly those strings. The scripts hold no words of their own: what
 * they print reaches them through the page.
 *
 * This test keeps the two sides honest in both directions. A new string
 * without its German line would silently ship English text to a German
 * reader, and a line left behind after its string was reworded would rot
 * unnoticed, because Laravel falls back to the source string instead of
 * failing.
 */
class TranslationCoverageTest extends TestCase
{
    /** Where user-facing strings may live. */
    private const ROOTS = ['app', 'resources/views', 'routes', 'config', 'database'];

    /**
     * Every source string, mapped to the files it appears in.
     *
     * @return array<string, array<int, string>>
     */
    private function sourceStrings(): array
    {
        // __('…') / trans_choice('…') in PHP and Blade. The lookbehind
        // keeps `$this->__(` out of the match.
        $pattern = '/(?<![\w$>])(?:__|trans_choice)\(\s*'
            ."(?:'((?:[^'\\\\]|\\\\.)*)'|\"((?:[^\"\\\\]|\\\\.)*)\")/s";

        $found = [];

        foreach (self::ROOTS as $root) {
            $directory = new \RecursiveDirectoryIterator(base_path($root), \FilesystemIterator::SKIP_DOTS);

            foreach (new \RecursiveIteratorIterator($directory) as $file) {
                /** @var \SplFileInfo $file */
                if ($file->getExtension() !== 'php') {
                    continue;
                }

                preg_match_all($pattern, (string) file_get_contents($file->getPathname()), $matches, PREG_SET_ORDER);

                foreach ($matches as $match) {
                    $key = ($match[1] ?? '') !== ''
                        ? stripcslashes($match[1])
                        : stripcslashes($match[2] ?? '');

                    $found[$key][] = $root.'/'.$file->getBasename();
                }
            }
        }

        return $found;
    }

    /**
     * @return array<string, string>
     */
    private function german(): array
    {
        $json = json_decode((string) file_get_contents(base_path('lang/de.json')), true);

        $this->assertIsArray($json, 'lang/de.json must be a JSON object.');

        return $json;
    }

    public function test_every_source_string_has_a_german_line(): void
    {
        $german = $this->german();

        $missing = [];
        foreach ($this->sourceStrings() as $key => $files) {
            if (! array_key_exists($key, $german)) {
                $missing[] = $key.'   ('.implode(', ', array_unique($files)).')';
            }
        }

        $this->assertSame([], $missing, "Untranslated source strings:\n".implode("\n", $missing));
    }

    public function test_no_german_line_outlives_its_source_string(): void
    {
        $found = $this->sourceStrings();

        $stale = [];
        foreach (array_keys($this->german()) as $key) {
            if (! isset($found[$key])) {
                $stale[] = $key;
            }
        }

        $this->assertSame([], $stale, "German lines without a source string:\n".implode("\n", $stale));
    }

    public function test_no_german_line_is_empty(): void
    {
        foreach ($this->german() as $key => $value) {
            $this->assertIsString($value, "Translation of \"{$key}\" must be a string.");
            $this->assertNotSame('', trim($value), "Translation of \"{$key}\" is empty.");
        }
    }
}
