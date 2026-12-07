<?php

use Illuminate\Support\Facades\File;

it('verifies package release script enforces safety exclusions and checksums', function () {
    $tempDir = storage_path('framework/testing/package_release_test');
    File::ensureDirectoryExists($tempDir);

    try {
        $root = realpath(base_path('..'));
        $cdPrefix = PHP_OS_FAMILY === 'Windows' ? 'cd /d ' : 'cd ';
        $distReady = false;
        if (File::exists($root.'/frontend/dist/index.html')) {
            exec($cdPrefix.escapeshellarg($root).' && node scripts/check-dist.mjs 2>&1', $unused, $checkCode);
            $distReady = ($checkCode === 0);
        }
        $skipFlag = $distReady ? ' --skip-build' : '';
        $cmd = $cdPrefix.escapeshellarg($root).' && node scripts/package-release.mjs --version 1.0.0-test --out '.escapeshellarg($tempDir).' --allow-dirty'.$skipFlag.' --copy-vendor';
        $output = shell_exec($cmd.' 2>&1');

        $tarball = $tempDir.DIRECTORY_SEPARATOR.'shop-1.0.0-test.tar.gz';
        $shaFile = $tempDir.DIRECTORY_SEPARATOR.'shop-1.0.0-test.tar.gz.sha256';

        expect(File::exists($tarball))->toBeTrue()
            ->and(File::exists($shaFile))->toBeTrue();

        // Verify SHA256 matches tarball
        $computedSha = hash_file('sha256', $tarball);
        $shaContent = File::get($shaFile);
        expect($shaContent)->toContain($computedSha);

        // Inspect tarball listing using tar -tzf
        $listOutput = shell_exec('tar -tzf '.escapeshellarg($tarball));

        // Strict assertions on exclusions
        expect($listOutput)->not->toContain('.env.local')
            ->and($listOutput)->not->toContain('.env.testing')
            ->and($listOutput)->not->toContain('backend/tests/')
            ->and($listOutput)->not->toContain('frontend/src/')
            ->and($listOutput)->not->toContain('node_modules/')
            ->and($listOutput)->not->toContain('.map')
            // Assert essential files ARE included
            ->and($listOutput)->toContain('release.json')
            ->and($listOutput)->toContain('frontend/dist/index.html')
            ->and($listOutput)->toContain('backend/vendor/');
    } finally {
        File::deleteDirectory($tempDir);
    }
});
