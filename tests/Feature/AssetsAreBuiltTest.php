<?php

namespace Tests\Feature;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

class AssetsAreBuiltTest extends TestCase
{
    /** @var list<string> */
    private const COMPILED_FROM = ['sass', 'js'];

    public function test_the_compiled_assets_are_present_and_no_older_than_their_source(): void
    {
        if (file_exists(public_path('hot'))) {
            $this->markTestSkipped('The Vite dev server is running; assets are served from memory.');
        }

        $manifest = public_path('build/manifest.json');

        $this->assertFileExists($manifest, implode("\n", [
            'The front-end assets have never been built on this machine.',
            'public/build is gitignored, so a fresh clone has no compiled CSS or JS.',
            '',
            '    npm install && npm run build',
        ]));

        [$newest, $newestFile] = $this->newestSourceFile();

        $this->assertGreaterThanOrEqual($newest, filemtime($manifest), implode("\n", [
            'The compiled assets are older than their source, so the browser is',
            'showing a previous build. Styling changes on this branch will not',
            'appear until you rebuild:',
            '',
            '    npm run build',
            '',
            "Newest source file: {$newestFile}",
        ]));
    }

    /** @return array{0: int, 1: string} */
    private function newestSourceFile(): array
    {
        $newest = 0;
        $newestFile = '(none)';

        foreach (self::COMPILED_FROM as $directory) {
            $path = resource_path($directory);

            if (! is_dir($path)) {
                continue;
            }

            /** @var SplFileInfo $file */
            foreach (new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)
            ) as $file) {
                if ($file->isFile() && $file->getMTime() > $newest) {
                    $newest = $file->getMTime();
                    $newestFile = str_replace(base_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
                }
            }
        }

        return [$newest, $newestFile];
    }
}
