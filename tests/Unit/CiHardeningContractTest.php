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

    public function testReleaseWorkflowHasContentsWriteAndActionsReadPermissions()
    {
        $release = $this->read('.github/workflows/release.yml');

        $this->assertMatchesRegularExpression(
            '/^permissions:\n  contents: write\n  actions: read$/m',
            $release
        );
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

        $gate = strpos($release, 'ci-gate:');
        $build = strpos($release, 'build-release:');
        $this->assertNotFalse($gate, 'release must define the CI gate job');
        $this->assertNotFalse($build, 'release must still build the transport');
        $this->assertLessThan($build, $gate);
    }

    public function testReleaseNotesExtractionDoesNotDependOnAwkRegexQuoting()
    {
        $release = $this->read('.github/workflows/release.yml');

        $this->assertStringContainsString('index($0, "## [")', $release);
        $this->assertStringContainsString('index($0, plain)', $release);
        $this->assertStringNotContainsString('$0 ~ "^## \\\\["', $release);
    }
}
