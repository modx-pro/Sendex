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

    /**
     * Named steps of a GitHub Actions workflow, in file order.
     *
     * @param string $workflow
     * @return array<int, array{name: string, body: string}>
     */
    private function namedSteps($workflow)
    {
        preg_match_all(
            '/^ {6}- name: (?P<name>.+)\n(?P<body>(?:(?!^ {6}- name: ).*\n?)*)/m',
            $workflow,
            $matches,
            PREG_SET_ORDER
        );

        $steps = array();
        foreach ($matches as $match) {
            $steps[] = array('name' => trim($match['name']), 'body' => $match['body']);
        }

        return $steps;
    }

    /**
     * @param array<int, array{name: string, body: string}> $steps
     * @param string $name
     * @return int
     */
    private function singleStepIndex(array $steps, $name)
    {
        $indexes = array();
        foreach ($steps as $index => $step) {
            if ($step['name'] === $name) {
                $indexes[] = $index;
            }
        }

        $this->assertCount(1, $indexes, 'expected exactly one "' . $name . '" step');

        return (int) reset($indexes);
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

    public function testPhpcsRunsPhpCompatibilityForTheSupportedFloor()
    {
        $ruleset = $this->read('phpcs.xml');

        $this->assertStringContainsString('PHPCompatibility', $ruleset);
        $this->assertStringContainsString('name="testVersion" value="7.4-"', $ruleset);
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
        $steps = $this->namedSteps($this->read('.github/workflows/release.yml'));

        $deps = $this->singleStepIndex($steps, 'Install root dependencies');
        $phpcs = $this->singleStepIndex($steps, 'PHPCS');
        $modx = $this->singleStepIndex($steps, 'Install MODX 2.8.8');

        $this->assertStringContainsString(
            'run: composer install --no-interaction --prefer-dist',
            $steps[$deps]['body'],
            'the root dependency step must install the Composer dependencies'
        );
        $this->assertStringContainsString(
            'run: composer phpcs',
            $steps[$phpcs]['body'],
            'the PHPCS step must run composer phpcs'
        );

        $this->assertLessThan($phpcs, $deps, 'PHPCS needs the root Composer dependencies');
        $this->assertLessThan(
            $modx,
            $phpcs,
            'PHPCS must run before MODX is unpacked into the workspace, or it lints the MODX core (#243)'
        );
    }

    public function testReleaseWorkflowHasContentsWritePermission()
    {
        $release = $this->read('.github/workflows/release.yml');

        $this->assertMatchesRegularExpression('/^permissions:\n  contents: write$/m', $release);
    }

    public function testReleaseNotesExtractionDoesNotDependOnAwkRegexQuoting()
    {
        $release = $this->read('.github/workflows/release.yml');

        $this->assertStringContainsString('index($0, "## [")', $release);
        $this->assertStringContainsString('index($0, plain)', $release);
        $this->assertStringNotContainsString('$0 ~ "^## \\\\["', $release);
    }
}
