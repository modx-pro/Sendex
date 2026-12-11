<?php

use PHPUnit\Framework\TestCase;

/**
 * Guard the CI and release hardening from #174 and #173.
 */
class CiHardeningContractTest extends TestCase
{
    /**
     * @param string $path
     * @return string
     */
    private function read($path)
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $path);
    }

    public function testPhpMatrixRunsSyntaxChecksOn74Through85()
    {
        $workflow = $this->read('.github/workflows/php.yml');

        foreach (array('7.4', '8.0', '8.1', '8.2', '8.3', '8.4', '8.5') as $version) {
            $this->assertStringContainsString("php: '" . $version . "'", $workflow);
        }

        $this->assertMatchesRegularExpression(
            '/phpunit:.*?name: Syntax check \(php -l\).*?php -l "\$file".*?phpcs:/s',
            $workflow,
            'php -l must run inside the PHPUnit matrix job, not only on one PHP version'
        );
    }

    public function testComposerConstraintsAllowPhp85()
    {
        foreach (array('composer.json', 'core/components/sendex/composer.json') as $file) {
            $json = json_decode($this->read($file), true);
            $this->assertIsArray($json, $file . ' must be valid JSON');
            $this->assertSame('>=7.4 <8.6', $json['require']['php'], $file);
        }
    }

    public function testPhpcsChecksThePhp74FloorAndThePhp8Ceiling()
    {
        $floor = $this->read('phpcs.xml');
        $ceiling = $this->read('phpcs-php8.xml');

        $this->assertStringContainsString('PHPCompatibility', $floor);
        $this->assertStringContainsString('name="testVersion" value="7.4"', $floor);

        $this->assertStringContainsString('PHPCompatibility', $ceiling);
        $this->assertStringContainsString('name="testVersion" value="8.0-8.5"', $ceiling);

        $workflow = $this->read('.github/workflows/php.yml');
        $this->assertStringContainsString('run: composer phpcs', $workflow);
        $this->assertStringContainsString('run: composer phpcs:php8', $workflow);
    }

    public function testPhpCompatibilityDependencyHasPhp8Data()
    {
        $json = json_decode($this->read('composer.json'), true);

        $this->assertIsArray($json);
        $this->assertMatchesRegularExpression(
            '/^10\./',
            $json['require-dev']['phpcompatibility/php-compatibility'],
            'PHPCompatibility 9.x data stops at PHP 7.4 (#250)'
        );
        $this->assertArrayHasKey('phpcs:php8', $json['scripts']);
    }

    public function testCoverageIncludesModelAndProcessors()
    {
        $config = $this->read('phpunit.xml');

        $this->assertStringContainsString(
            '<directory>core/components/sendex/model/sendex</directory>',
            $config
        );
        $this->assertStringContainsString(
            '<directory>core/components/sendex/processors</directory>',
            $config
        );
    }

    public function testStaticAnalysisAndJsLintAreWiredIntoCi()
    {
        $workflow = $this->read('.github/workflows/php.yml');
        $root = dirname(__DIR__, 2);

        $this->assertStringContainsString('vendor/bin/phpstan analyse', $workflow);
        $this->assertStringContainsString('npm run lint:js', $workflow);
        $this->assertFileExists($root . '/phpstan.neon');
        $this->assertFileExists($root . '/eslint.config.js');
    }

    public function testStaticAnalysisCoversProcessorsAndGateStepsCannotBeSilenced()
    {
        $phpstan = file_get_contents(dirname(__DIR__, 2) . '/phpstan.neon');
        $workflow = $this->read('.github/workflows/php.yml');
        $release = $this->read('.github/workflows/release.yml');

        // The "PHPStan" job must actually analyze the processors, not only
        // the model layer (#285). Elements/snippets and _build stay out of
        // scope on purpose (procedural MODX-context code, package-build
        // transport scripts) — documented in phpstan.neon.
        $this->assertStringContainsString('- core/components/sendex/processors', $phpstan);
        $this->assertStringContainsString('- core/components/sendex/model/sendex', $phpstan);

        // A silenced gate step would pass substring contract checks while
        // never failing CI (#285): forbid continue-on-error in workflows
        // that gate merges and releases.
        $this->assertStringNotContainsString('continue-on-error', $workflow);
        $this->assertStringNotContainsString('continue-on-error', $release);
    }

    public function testReleaseWorkflowChecksTagAgainstPackageVersion()
    {
        $release = $this->read('.github/workflows/release.yml');

        $this->assertStringContainsString('TAG_VERSION="${GITHUB_REF_NAME#v}"', $release);
        $this->assertStringContainsString('PKG_VERSION=', $release);
        $this->assertStringContainsString('does not match PKG_VERSION', $release);
    }

    public function testReleaseWorkflowGatesTheBuildOnTests()
    {
        $release = $this->read('.github/workflows/release.yml');

        $tests = strpos($release, 'run: composer test');
        $phpcs = strpos($release, 'run: composer phpcs');
        $build = strpos($release, 'Build transport package');

        $this->assertNotFalse($tests, 'release must run composer test');
        $this->assertNotFalse($phpcs, 'release must run composer phpcs');
        $this->assertNotFalse($build, 'release must still build the transport');
        $this->assertLessThan($build, $tests);
        $this->assertLessThan($build, $phpcs);
    }

    public function testReleaseWorkflowLintsPackageBeforeUnpackingModx()
    {
        $release = $this->read('.github/workflows/release.yml');

        $deps = strpos($release, 'run: composer install --no-interaction --prefer-dist');
        $phpcs = strpos($release, 'run: composer phpcs');
        $modx = strpos($release, 'name: Install MODX');

        $this->assertNotFalse($deps, 'release must install the root Composer dependencies');
        $this->assertNotFalse($phpcs, 'release must run composer phpcs');
        $this->assertNotFalse($modx, 'release must still install MODX for the transport build');
        $this->assertLessThan($phpcs, $deps, 'PHPCS needs the root Composer dependencies');
        $this->assertLessThan(
            $modx,
            $phpcs,
            'PHPCS must run before MODX is unpacked into the workspace, or it lints the MODX core (#243)'
        );
    }

    public function testReleaseWorkflowGrantsPermissionsPerJob()
    {
        $release = $this->read('.github/workflows/release.yml');

        // No workflow-level write token anymore: the gate must not carry a
        // persisted write credential, only the publishing job may write (#286).
        $this->assertStringNotContainsString(
            "permissions:\n  contents: write\n  actions: read",
            $release
        );

        $gatePos = strpos($release, 'ci-gate:');
        $buildPos = strpos($release, 'build-release:');
        $this->assertNotFalse($gatePos, 'release must define the CI gate job');
        $this->assertNotFalse($buildPos, 'release must still build the transport');
        $this->assertLessThan($buildPos, $gatePos);

        $gate = substr($release, $gatePos, $buildPos - $gatePos);
        $build = substr($release, $buildPos);
        $this->assertMatchesRegularExpression('/permissions:\s*\n\s+contents: read\s*\n\s+actions: read/', $gate);
        $this->assertMatchesRegularExpression('/permissions:\s*\n\s+contents: write\s*\n/', $build);
        $this->assertStringNotContainsString('contents: write', $gate);
        $this->assertStringNotContainsString('actions:', $build);
    }

    public function testReleaseWorkflowRequiresGreenCiForTheTagCommit()
    {
        $release = $this->read('.github/workflows/release.yml');

        $this->assertStringContainsString('actions/runs?head_sha=', $release);
        $this->assertStringContainsString(
            'select(.path == ".github/workflows/php.yml")',
            $release
        );
        $this->assertStringContainsString('refusing to release', $release);
        $this->assertStringContainsString('needs: ci-gate', $release);
        // The gate polls until a run for this commit completed successfully
        // instead of racing the latest run (#269): a tag pushed right after
        // the triggering push finds CI in_progress, and an in-progress
        // re-run must not shadow an earlier success for the same SHA.
        $this->assertStringContainsString('seq 1 30', $release);
        $this->assertStringContainsString('sleep 60', $release);
        // Pin the exact success selection: counting anything but completed
        // runs with conclusion "success" must break this test (#269).
        $this->assertStringContainsString('.conclusion == "success"', $release);
        $this->assertStringContainsString('[ "$successes" -eq 0 ]', $release);
        $this->assertStringContainsString('has no successful php.yml run', $release);
        // The diagnostic carries status, not just conclusion, so an
        // unfinished run is distinguishable from a failed one.
        $this->assertStringContainsString('status=${status}', $release);

        $gate = strpos($release, 'ci-gate:');
        $build = strpos($release, 'build-release:');
        $this->assertNotFalse($gate, 'release must define the CI gate job');
        $this->assertNotFalse($build, 'release must still build the transport');
        $this->assertLessThan($build, $gate);
    }

    public function testReleaseWorkflowRechecksAnalysisBeforeBuilding()
    {
        $release = $this->read('.github/workflows/release.yml');

        // Defense in depth (#286): the publishing job re-runs the ceiling
        // check, PHPStan and ESLint itself, so weakening ci-gate cannot
        // drop the release back to floor-only checks.
        $modx = strpos($release, 'name: Install MODX');
        $this->assertNotFalse($modx);
        foreach (
            array(
            'run: composer phpcs:php8',
            'vendor/bin/phpstan analyse',
            'npm run lint:js',
            ) as $step
        ) {
            $pos = strpos($release, $step);
            $this->assertNotFalse($pos, "release must run {$step}");
            $this->assertLessThan($modx, $pos, "{$step} must run before MODX is unpacked");
        }
    }

    public function testReleaseNotesExtractionDoesNotDependOnAwkRegexQuoting()
    {
        $release = $this->read('.github/workflows/release.yml');

        $this->assertStringContainsString('index($0, "## [")', $release);
        $this->assertStringContainsString('index($0, plain)', $release);
        $this->assertStringNotContainsString('$0 ~ "^## \\\\["', $release);
    }
}
