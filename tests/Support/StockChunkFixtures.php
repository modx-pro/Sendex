<?php

/**
 * Shared reflection access to sxStockChunkUpgrade private fixtures.
 * The class must already be loaded by the caller.
 */
class StockChunkFixtures
{
    /**
     * @return array<string,array<int,string>>
     */
    public static function legacy()
    {
        return self::property('legacy');
    }

    /**
     * @return array<string,string>
     */
    public static function files()
    {
        return self::property('files');
    }

    /**
     * @param string $name
     * @return array<string,string>
     */
    private static function property($name)
    {
        $ref = new ReflectionClass('sxStockChunkUpgrade');
        $prop = $ref->getProperty($name);
        if (PHP_VERSION_ID < 80100) {
            $prop->setAccessible(true);
        }

        return $prop->getValue();
    }
}
