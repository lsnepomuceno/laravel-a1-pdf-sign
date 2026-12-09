<?php

declare(strict_types=1);

/**
 * This package never promises a PHP the engine does not.
 *
 * The signing engine is `lsnepomuceno/signet-pdf`
 * (docs/decisions/0039-the-core-lives-in-signet-pdf.md), so the PHP range this
 * package can honour is the range that package honours. Widening `require.php`
 * here without moving the lock achieves nothing: Composer intersects the
 * constraint of every locked package, so the lowest ceiling in the tree is the
 * real one.
 *
 * That is not obvious from either file. PHP 8.6 arrived here on 2026-12-09 and
 * the work started at the matrix and the constraint, which were both the wrong
 * end: the lock pinned signet-pdf 3.0.0, whose own `php` is `>=8.4.1 <8.6`, so
 * an install on 8.6 was refused by a dependency rather than by anything in
 * this repository. The engine had to release first, as signet-pdf 3.1.0, and
 * only then could the ceiling here follow.
 *
 * So the rule, and it is why this file exists: **this package raises its PHP
 * range only when the engine has raised its own.** A test rather than a
 * sentence in `CLAUDE.md`, because the sentence is read only by somebody who
 * already suspects the problem.
 *
 * The other two tests are the same defect pointed outward. A version this
 * package claims and never runs is a claim nobody checked, and a version it
 * runs and does not claim is a cell testing an install it forbids.
 */
const ENGINE_PACKAGE = 'lsnepomuceno/signet-pdf';

/**
 * A `>=x.y.z <a.b` constraint, split. Both ends, because both are claims.
 *
 * @return array{floor: string, ceiling: string}
 */
function engineRange(string $constraint): array
{
    $found = [];

    expect(preg_match('/^>=(?<floor>[\d.]+) <(?<ceiling>[\d.]+)$/', $constraint, $found))
        ->toBe(1, "Not a `>=floor <ceiling` constraint: {$constraint}");

    return ['floor' => $found['floor'] ?? '', 'ceiling' => $found['ceiling'] ?? ''];
}

/**
 * @return array<string, mixed>
 */
function engineJson(string $file): array
{
    $decoded = json_decode(
        (string) file_get_contents(packageRoot() . '/' . $file),
        true,
        flags: JSON_THROW_ON_ERROR,
    );

    expect($decoded)->toBeArray();

    /** @var array<string, mixed> $decoded */
    return $decoded;
}

/**
 * The `php` constraint of every locked package that declares one, by name.
 *
 * The lock rather than `vendor/`, because the lock is committed, and it is what
 * CI and a consumer's `composer install` both read.
 *
 * @return array<string, string>
 */
function engineLockedConstraints(): array
{
    $packages = engineJson('composer.lock')['packages'] ?? null;

    expect($packages)->toBeArray();

    /** @var list<array<string, mixed>> $packages */
    $constraints = [];

    foreach ($packages as $package) {
        $name = $package['name'] ?? null;
        $require = $package['require'] ?? [];

        if (! is_string($name) || ! is_array($require)) {
            continue;
        }

        $php = $require['php'] ?? null;

        if (is_string($php)) {
            $constraints[$name] = $php;
        }
    }

    return $constraints;
}

/**
 * @return array{floor: string, ceiling: string}
 */
function engineOwnRange(): array
{
    $require = engineJson('composer.json')['require'] ?? null;

    expect($require)->toBeArray();

    /** @var array<string, string> $require */
    return engineRange($require['php'] ?? '');
}

/**
 * The minor series the CI matrix runs, as the workflow writes them.
 *
 * @return list<string>
 */
function engineMatrixVersions(): array
{
    $workflow = (string) file_get_contents(packageRoot() . '/.github/workflows/main_action.yml');

    $found = [];

    expect(preg_match('/^\s*php: \[(?<cells>[^\]]+)\]/m', $workflow, $found))
        ->toBe(1, 'The workflow has no `php: [ ... ]` matrix to read.');

    $versions = [];

    foreach (explode(',', $found['cells'] ?? '') as $cell) {
        $versions[] = trim($cell, " '\"");
    }

    return $versions;
}

/**
 * `8.4.1` or `<8.7` reduced to the series a reader and setup-php both mean.
 */
function engineSeries(string $version, int $offset = 0): string
{
    [$major, $minor] = array_map(intval(...), array_slice(explode('.', $version), 0, 2));

    return $major . '.' . ($minor + $offset);
}

it('never promises a PHP the engine does not', function () {
    $locked = engineLockedConstraints();

    expect($locked)->toHaveKey(ENGINE_PACKAGE);

    $ours = engineOwnRange();
    $engine = engineRange($locked[ENGINE_PACKAGE]);

    // Both ends, because promising an older PHP than the engine accepts fails
    // an install exactly as surely as promising a newer one does.
    expect(version_compare($ours['floor'], $engine['floor'], '>='))
        ->toBeTrue("The floor here is {$ours['floor']} and the engine's is {$engine['floor']}.")
        ->and(version_compare($ours['ceiling'], $engine['ceiling'], '<='))
        ->toBeTrue(
            "The ceiling here is <{$ours['ceiling']} and the engine's is <{$engine['ceiling']}. "
            . 'Release the engine first, move the lock to it, then widen this.',
        );
});

it('runs every PHP it promises, and promises every PHP it runs', function () {
    $ours = engineOwnRange();
    $versions = engineMatrixVersions();

    expect($versions)->not->toBeEmpty();

    foreach ($versions as $version) {
        // A cell is a minor series and setup-php resolves it to the newest
        // patch in that series, so `8.4` honours a floor of `8.4.1` and the
        // comparison is between series rather than between versions.
        expect(version_compare($version, engineSeries($ours['floor']), '>='))
            ->toBeTrue("The matrix runs {$version} and the floor is {$ours['floor']}.")
            ->and(version_compare($version, $ours['ceiling'], '<'))
            ->toBeTrue("The matrix runs {$version} and the constraint stops below {$ours['ceiling']}.");
    }

    // And the top of the matrix is the top of the range: a ceiling raised
    // without a cell beside it is a version claimed and never run.
    expect(engineSeries((string) end($versions), offset: 1))->toBe(
        $ours['ceiling'],
        'The highest cell in the matrix is not the highest version the constraint allows.',
    );
});

it('names the same range on the front page', function () {
    $readme = (string) file_get_contents(packageRoot() . '/README.md');
    $ours = engineOwnRange();
    $highest = engineSeries($ours['ceiling'], offset: -1);

    // An en dash, which is what a range is written with
    // (docs/spec/conventions.md), and `%E2%80%93` is the same character inside
    // the badge's URL.
    expect($readme)
        ->toContain("| **^3** | ^13 | {$ours['floor']} – {$highest} |")
        ->and($readme)->toContain('php-' . engineSeries($ours['floor']) . '%20%E2%80%93%20' . $highest);
});
