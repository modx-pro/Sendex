<?php
// phpcs:ignoreFile -- test stubs for Phinx/Symfony Console classes across namespaces

namespace Phinx\Config;

if (!class_exists('Phinx\\Config\\Config')) {
    class Config
    {
        /** @var array */
        private $config;

        public function __construct(array $config)
        {
            $this->config = $config;
        }

        public function getConfig()
        {
            return $this->config;
        }
    }
}

namespace Symfony\Component\Console\Input;

if (!class_exists('Symfony\\Component\\Console\\Input\\StringInput')) {
    class StringInput
    {
        public function __construct($input = '')
        {
        }
    }
}

namespace Symfony\Component\Console\Output;

if (!class_exists('Symfony\\Component\\Console\\Output\\BufferedOutput')) {
    class BufferedOutput
    {
        public function fetch()
        {
            return '';
        }
    }
}

namespace Phinx\Migration;

if (!class_exists('Phinx\\Migration\\Manager')) {
    class Manager
    {
        /** @var bool */
        public static $failMigration = true;

        public function __construct($config, $input, $output)
        {
        }

        public function migrate($environment)
        {
            if (static::$failMigration) {
                throw new \RuntimeException('Simulated migration failure');
            }
        }
    }
}
