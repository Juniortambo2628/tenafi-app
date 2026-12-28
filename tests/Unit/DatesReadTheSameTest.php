<?php

/**
 * Pages write dates with resources/js/lib/dates.js. Left to the browser, the
 * same day reads 1/5/2027 on one computer and 5/1/2027 on the next.
 */
it('never leaves how a date reads to the browser', function () {
    $left = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../resources/js', FilesystemIterator::SKIP_DOTS)) as $file) {
        if (preg_match('/toLocale(Date|Time)String\((\)|undefined|\[\])|Date\([^()]*(\(\))?\)\.toLocaleString\((\)|undefined|\[\])/', file_get_contents($file->getPathname()))) {
            $left[] = $file->getFilename();
        }
    }

    expect($left)->toBe([]);
});
