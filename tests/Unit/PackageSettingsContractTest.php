<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Support/PackageBuildRecord.php';
require_once __DIR__ . '/Support/PackageBuildModX.php';

/**
 * Every setting and snippet property the code reads is packaged and translated (#171).
 */
class PackageSettingsContractTest extends TestCase
{
    /** @var string */
    private $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
        if (!defined('PKG_NAME_LOWER')) {
            define('PKG_NAME_LOWER', 'sendex');
        }
    }

    public function testEverySystemSettingReadByCodeIsPackaged()
    {
        // Path overrides come from the component config and fall back to core_path/assets_url;
        // sendex_csrf is the hidden request field name, not a system setting.
        $dynamic = array(
            'sendex_core_path',
            'sendex_assets_url',
            'sendex_csrf',
        );

        $this->assertSame(
            array(),
            array_values(array_diff($this->systemSettingsReadByCode(), $this->packagedSettingKeys(), $dynamic)),
            'Code reads sendex_* settings that the transport does not package'
        );
    }

    public function testEverySnippetPropertyReadByCodeIsPackaged()
    {
        $this->assertSame(
            array(),
            array_values(array_diff(
                $this->snippetPropertyNames(),
                array_keys($this->packagedProperties())
            )),
            'The snippet reads properties that properties.sendex.php does not describe'
        );
    }

    public function testEveryPackagedSettingHasEnAndRuLexiconEntries()
    {
        $lexicons = array(
            'en' => $this->lexiconKeys('en/setting.inc.php'),
            'ru' => $this->lexiconKeys('ru/setting.inc.php'),
        );

        foreach ($this->packagedSettingKeys() as $key) {
            foreach ($lexicons as $language => $keys) {
                $this->assertArrayHasKey('setting_' . $key, $keys, $language . ' misses setting_' . $key);
                $this->assertArrayHasKey(
                    'setting_' . $key . '_desc',
                    $keys,
                    $language . ' misses setting_' . $key . '_desc'
                );
            }
        }

        foreach ($lexicons as $language => $keys) {
            $this->assertArrayHasKey('area_sendex_main', $keys, $language . ' misses area_sendex_main');
        }
    }

    public function testEverySnippetPropertyHasEnAndRuLexiconEntry()
    {
        $lexicons = array(
            'en' => $this->lexiconKeys('en/properties.inc.php'),
            'ru' => $this->lexiconKeys('ru/properties.inc.php'),
        );

        foreach ($this->packagedProperties() as $name => $property) {
            foreach ($lexicons as $language => $keys) {
                $this->assertArrayHasKey(
                    'sendex_prop_' . $name,
                    $keys,
                    $language . ' misses the lexicon entry for property ' . $name
                );
            }
            $this->assertSame(
                'sendex_prop_' . $name,
                $property['desc'],
                'Property ' . $name . ' must point at its sendex_prop_ lexicon key'
            );
        }
    }

    public function testEnglishAndRussianLexiconKeysMatch()
    {
        foreach (array('default', 'properties', 'setting') as $file) {
            $en = array_keys($this->lexiconKeys('en/' . $file . '.inc.php'));
            $ru = array_keys($this->lexiconKeys('ru/' . $file . '.inc.php'));
            sort($en);
            sort($ru);

            $this->assertSame($en, $ru, $file . '.inc.php: en/ru lexicon keys differ');
        }
    }

    /**
     * @return string[]
     */
    private function systemSettingsReadByCode()
    {
        $names = array();
        foreach ($this->phpFiles('core/components/sendex') as $file) {
            $source = (string) file_get_contents($file);
            if (preg_match_all('/getOption\(\s*\'(sendex_[A-Za-z0-9_]+)\'/', $source, $matches)) {
                $names = array_merge($names, $matches[1]);
            }
        }
        foreach ($this->phpFiles('assets/components/sendex') as $file) {
            $source = (string) file_get_contents($file);
            if (preg_match_all('/getOption\(\s*\'(sendex_[A-Za-z0-9_]+)\'/', $source, $matches)) {
                $names = array_merge($names, $matches[1]);
            }
        }
        sort($names);

        return array_values(array_unique($names));
    }

    /**
     * @return string[]
     */
    private function snippetPropertyNames()
    {
        $snippet = (string) file_get_contents(
            $this->root . '/core/components/sendex/elements/snippets/snippet.sendex.php'
        );
        preg_match_all(
            '/getOption\(\s*\'([A-Za-z0-9_]+)\'\s*,\s*\$scriptProperties/',
            $snippet,
            $matches
        );
        $names = $matches[1];

        foreach ($this->phpFiles('core/components/sendex/model/sendex') as $file) {
            $source = (string) file_get_contents($file);
            $found = preg_match_all(
                '/array_key_exists\(\s*\'([A-Za-z0-9_]+)\'\s*,\s*\$scriptProperties/',
                $source,
                $matches
            );
            if ($found) {
                $names = array_merge($names, $matches[1]);
            }
            $found = preg_match_all(
                '/isset\(\s*\$scriptProperties\[\'([A-Za-z0-9_]+)\'\]\s*\)/',
                $source,
                $matches
            );
            if ($found) {
                $names = array_merge($names, $matches[1]);
            }
        }

        // MODX extracts all properties into variables; these are read directly.
        $names = array_merge($names, array('id', 'showInactive', 'linkTTL'));

        // This one is a system setting override, packaged in transport.settings.php.
        $names = array_diff($names, array('sendex_unsubscribe_require_confirm'));
        sort($names);

        return array_values(array_unique($names));
    }

    /**
     * @return string[]
     */
    private function packagedSettingKeys()
    {
        $modx = new PackageBuildModX();
        include $this->root . '/_build/data/transport.settings.php';

        $keys = array();
        foreach ($modx->records as $record) {
            if (isset($record->data['key'])) {
                $keys[] = (string) $record->data['key'];
            }
        }
        sort($keys);

        return $keys;
    }

    /**
     * @return array<string,array>
     */
    private function packagedProperties()
    {
        $properties = include $this->root . '/_build/properties/properties.sendex.php';

        $byName = array();
        foreach ($properties as $property) {
            $byName[$property['name']] = $property;
        }

        return $byName;
    }

    /**
     * @param string $relativePath
     * @return array<string,bool>
     */
    private function lexiconKeys($relativePath)
    {
        $source = (string) file_get_contents(
            $this->root . '/core/components/sendex/lexicon/' . $relativePath
        );
        preg_match_all('/\$_lang\[\'([^\']+)\'\]/', $source, $matches);

        return array_fill_keys($matches[1], true);
    }

    /**
     * @param string $relativeDir
     * @return string[]
     */
    private function phpFiles($relativeDir)
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(
                $this->root . '/' . $relativeDir,
                FilesystemIterator::SKIP_DOTS
            )
        );

        $files = array();
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            if (strpos($file->getPathname(), '/vendor/') !== false) {
                continue;
            }
            $files[] = $file->getPathname();
        }

        return $files;
    }
}
